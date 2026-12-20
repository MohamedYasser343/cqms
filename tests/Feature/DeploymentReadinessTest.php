<?php

namespace Tests\Feature;

use App\Domain\Administration;
use App\Domain\DeploymentReadiness;
use App\Domain\Recovery;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Feature tests: the read-only readiness command reports missing safeguards, stale or failed backups and unverified restores without exposing secrets or changing data.
 */
class DeploymentReadinessTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sys_get_temp_dir().'/cqms-readiness-'.bin2hex(random_bytes(6));
        mkdir($this->directory, 0700);
        touch($this->directory.'/live.sqlite');
        config(['database.connections.sqlite.database' => $this->directory.'/live.sqlite', 'cqms.backup_directory' => $this->directory.'/backups']);
        DB::purge();
        Artisan::call('migrate', ['--force' => true, '--no-interaction' => true]);
    }

    protected function tearDown(): void
    {
        DB::disconnect();
        foreach (glob($this->directory.'/backups/*') ?: [] as $file) {
            unlink($file);
        }
        if (is_dir($this->directory.'/backups')) {
            rmdir($this->directory.'/backups');
        }
        foreach (glob($this->directory.'/*') as $file) {
            unlink($file);
        }
        rmdir($this->directory);
        parent::tearDown();
    }

    public function test_readiness_reports_missing_safeguards_without_exposing_secrets_or_changing_data(): void
    {
        config(['app.debug' => true, 'app.key' => 'private-test-value']);
        $before = DB::table('backup_runs')->count();
        $result = DeploymentReadiness::check();
        $this->assertFalse($result['technical_ready']);
        $this->assertFalse($result['checks']['production_configuration']);
        $this->assertFalse($result['checks']['recent_backup']);
        $this->assertFalse($result['checks']['verified_restore']);
        $this->assertTrue($result['checks']['database_integrity']);
        $this->assertTrue($result['checks']['stock_reconciled']);
        $this->assertCount(3, $result['manual_acceptance']);
        $this->assertSame($before, DB::table('backup_runs')->count());
        $this->assertStringNotContainsString('private-test-value', json_encode($result));
        $this->artisan('cqms:check --json')->assertExitCode(1);
    }

    public function test_recent_backup_and_verified_restore_must_still_exist_and_match_checksum(): void
    {
        $snapshot = Recovery::backup();
        Recovery::restore($snapshot, $this->directory.'/verified.sqlite');
        $checks = DeploymentReadiness::check()['checks'];
        $this->assertTrue($checks['recent_backup']);
        $this->assertTrue($checks['verified_restore']);
        file_put_contents($snapshot, 'damaged backup');
        $checks = DeploymentReadiness::check()['checks'];
        $this->assertFalse($checks['recent_backup']);
        $this->assertFalse($checks['verified_restore']);
    }

    public function test_failed_or_stale_backups_are_flagged_even_with_an_older_verified_copy(): void
    {
        $snapshot = Recovery::backup();
        Recovery::restore($snapshot, $this->directory.'/verified.sqlite');
        DB::table('backup_runs')->update(['finished_at' => now('UTC')->subDays(2)->format('Y-m-d H:i:s')]);
        $this->assertFalse(DeploymentReadiness::check()['checks']['recent_backup']);
        $this->assertTrue(DeploymentReadiness::check()['checks']['verified_restore']);
        DB::table('backup_runs')->insert(['started_at' => now('UTC')->format('Y-m-d H:i:s'), 'status' => 'failed']);
        $this->assertFalse(DeploymentReadiness::check()['checks']['recent_backup']);
    }

    public function test_technical_readiness_requires_completed_installation_and_never_claims_manual_acceptance(): void
    {
        app()->instance('env', 'production');
        config(['app.debug' => false, 'app.key' => 'base64:'.base64_encode(random_bytes(32)), 'app.url' => 'https://cqms.test', 'session.secure' => true]);
        $snapshot = Recovery::backup();
        Recovery::restore($snapshot, $this->directory.'/verified.sqlite');
        $this->assertFalse(DeploymentReadiness::check()['technical_ready']);
        $admin = User::factory()->create(['roles' => ['admin'], 'active' => true]);
        (new Administration($admin))->settings(['organization' => 'Test', 'currency' => 'EGP', 'precision' => 2, 'timezone' => 'Africa/Cairo', 'receipt_width' => 80]);
        $result = DeploymentReadiness::check();
        $this->assertTrue($result['technical_ready']);
        $this->assertCount(3, $result['manual_acceptance']);
        $this->artisan('cqms:check --json')->assertExitCode(0);
        config(['app.key' => 'invalid-key']);
        $this->assertFalse(DeploymentReadiness::check()['checks']['production_configuration']);
        $this->artisan('cqms:check --json')->assertExitCode(1);
    }
}

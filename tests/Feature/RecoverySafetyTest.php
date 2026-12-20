<?php

namespace Tests\Feature;

use App\Domain\Recovery;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use SQLite3;
use Tests\TestCase;

/**
 * Feature tests: backup restore rejects tampered snapshots and foreign-key damage and never follows symlinks or overwrites existing data.
 */
class RecoverySafetyTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sys_get_temp_dir().'/cqms-recovery-'.bin2hex(random_bytes(6));
        mkdir($this->directory, 0700);
        touch($this->directory.'/live.sqlite');
        config(['database.connections.sqlite.database' => $this->directory.'/live.sqlite']);
        DB::purge();
        Artisan::call('migrate', ['--force' => true, '--no-interaction' => true]);
    }

    protected function tearDown(): void
    {
        DB::disconnect();
        foreach (glob($this->directory.'/*') as $file) {
            unlink($file);
        }
        rmdir($this->directory);
        parent::tearDown();
    }

    public function test_restore_command_works_without_the_live_database(): void
    {
        $snapshot = Recovery::backup($this->directory);
        DB::purge();
        config(['database.connections.sqlite.database' => $this->directory.'/missing.sqlite']);
        $target = $this->directory.'/restored.sqlite';

        $this->artisan('cqms:restore', ['snapshot' => $snapshot, 'target' => $target])
            ->expectsOutput('Verified isolated restore: '.$target)
            ->assertSuccessful();
        $this->assertSame(hash_file('sha256', $snapshot), hash_file('sha256', $target));
        $this->assertFileDoesNotExist($this->directory.'/missing.sqlite');
    }

    public function test_restore_rejects_a_modified_known_snapshot_without_marking_it_verified(): void
    {
        $snapshot = Recovery::backup($this->directory);
        $copy = new SQLite3($snapshot);
        $copy->exec("INSERT INTO settings(key,value) VALUES ('tampered','yes')");
        $copy->close();
        try {
            Recovery::restore($snapshot, $this->directory.'/restored.sqlite');
            $this->fail('Modified snapshot must be rejected');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('checksum', $exception->getMessage());
        }
        $this->assertNull(DB::table('backup_runs')->value('verified_at'));
        $this->assertFileDoesNotExist($this->directory.'/restored.sqlite');
    }

    public function test_restore_rejects_foreign_key_damage_even_when_sqlite_integrity_is_ok(): void
    {
        $snapshot = $this->directory.'/foreign-key.sqlite';
        $copy = new SQLite3($snapshot);
        $copy->exec('CREATE TABLE orders(id INTEGER PRIMARY KEY); CREATE TABLE children(order_id INTEGER REFERENCES orders(id)); INSERT INTO children VALUES (99)');
        $copy->close();
        try {
            Recovery::restore($snapshot, $this->directory.'/restored.sqlite');
            $this->fail('Foreign key damage must be rejected');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('foreign key', $exception->getMessage());
        }
        $this->assertFileDoesNotExist($this->directory.'/restored.sqlite');
    }

    public function test_restore_never_follows_a_dangling_target_symlink_or_overwrites_existing_data(): void
    {
        $snapshot = Recovery::backup($this->directory);
        $victim = $this->directory.'/victim.sqlite';
        $target = $this->directory.'/target.sqlite';
        symlink($victim, $target);
        try {
            Recovery::restore($snapshot, $target);
            $this->fail('Symlink target must be rejected');
        } catch (RuntimeException) {
            $this->assertFileDoesNotExist($victim);
        }
        unlink($target);
        file_put_contents($target, 'existing data');
        try {
            Recovery::restore($snapshot, $target);
            $this->fail('Existing target must be rejected');
        } catch (RuntimeException) {
            $this->assertSame('existing data', file_get_contents($target));
        }
    }
}

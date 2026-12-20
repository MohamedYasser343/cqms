<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Feature tests: the installer creates only explicitly supplied credentials and refuses to run over existing accounts.
 */
class InstallationTest extends TestCase
{
    public function test_installer_creates_only_explicit_credentials_and_refuses_existing_accounts(): void
    {
        $database = tempnam(sys_get_temp_dir(), 'cqms-install-');
        config(['database.connections.sqlite.database' => $database]);
        DB::purge();
        try {
            Artisan::call('migrate', ['--force' => true]);
            $this->artisan('cqms:install')
                ->expectsQuestion('Administrator name', 'Owner')
                ->expectsQuestion('Administrator email', 'owner@installation.test')
                ->expectsQuestion('Administrator password (minimum 12 characters)', 'a-unique-setup-password!')
                ->expectsQuestion('Currency code (e.g. EGP)', 'EUR')
                ->expectsQuestion('Currency decimal places', '2')
                ->assertExitCode(0);
            $this->assertSame(1, User::count());
            $user = User::first();
            $this->assertSame(['admin'], $user->roles);
            $this->assertTrue(Hash::check('a-unique-setup-password!', $user->password));
            $this->assertSame('EUR', DB::table('settings')->where('key', 'currency')->value('value'));
            $this->artisan('cqms:install')->assertExitCode(1);
            $this->assertSame(1, User::count());
        } finally {
            DB::disconnect();
            foreach (['', '-wal', '-shm'] as $suffix) {
                @unlink($database.$suffix);
            }
        }
    }
}

<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DemoSeederTest extends TestCase
{
    use DatabaseMigrations;

    public function test_default_seeder_creates_named_accounts_that_can_log_in_with_correct_permissions(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(7, User::count());
        foreach ([
            ['nour.hassan', 'نور حسن', 'admin'],
            ['mariam.ahmed', 'مريم أحمد', 'manager'],
            ['salma.ali', 'سلمى علي', 'cashier'],
            ['omar.khaled', 'عمر خالد', 'cashier'],
            ['yasmine.mahmoud', 'ياسمين محمود', 'employee'],
            ['hana.mostafa', 'هنا مصطفى', 'employee'],
            ['ahmed.samir', 'أحمد سمير', 'reviewer'],
        ] as [$email, $name, $role]) {
            $this->assertTrue(Auth::attempt(['email' => $email.'@cqms.test', 'password' => 'CQMS-demo-2026!']));
            $user = Auth::user();
            $this->assertSame($name, $user->name);
            $this->assertSame([$role], $user->roles);
            $this->assertTrue($user->active);
            $this->actingAs($user)->get('/admin/dashboard')->assertOk();
            Auth::logout();
        }
        $this->assertDatabaseCount('employees', 6);
        $reviewer = User::where('email', 'ahmed.samir@cqms.test')->firstOrFail();
        $this->assertFalse($reviewer->canDo('cash'));
        $employee = User::where('email', 'hana.mostafa@cqms.test')->firstOrFail();
        $this->assertFalse($employee->canDo('purchasing'));
    }

    public function test_demo_seed_is_repeatable_and_preserves_edited_accounts_catalog_and_stock(): void
    {
        $this->seed(DemoDataSeeder::class);
        $user = User::where('email', 'salma.ali@cqms.test')->firstOrFail();
        $user->update(['name' => 'سلمى محمد', 'password' => 'changed-password-2026!', 'active' => false, 'roles' => ['reviewer']]);
        DB::table('services')->where('code', 'DEMO-HAIR-CUT')->update(['price' => 12345, 'active' => 0]);
        $before = [];
        foreach (['users', 'employees', 'settings', 'drawers', 'payment_methods', 'services', 'customers', 'suppliers', 'stock_items', 'stock_movements', 'shift_templates', 'audit_events', 'commerce_requests'] as $table) {
            $before[$table] = DB::table($table)->get()->toJson();
        }

        $this->seed(DemoDataSeeder::class);

        foreach ($before as $table => $rows) {
            $this->assertSame($rows, DB::table($table)->get()->toJson(), $table.' changed on a repeat seed');
        }
        $this->assertTrue(Auth::validate(['email' => $user->email, 'password' => 'changed-password-2026!']));
        $this->assertDatabaseCount('services', 6);
        $this->assertDatabaseCount('customers', 6);
        $this->assertDatabaseCount('suppliers', 3);
        $this->assertDatabaseCount('stock_items', 6);
        $this->assertDatabaseCount('shift_templates', 0);
        $this->assertGreaterThan(0, DB::table('stock_items')->sum('quantity'));
        $this->assertSame((int) DB::table('stock_items')->sum('quantity'), (int) DB::table('stock_movements')->sum('quantity'));
        $this->assertSame((int) DB::table('stock_items')->sum('stock_value'), (int) DB::table('stock_movements')->sum('value'));
        foreach (['orders', 'payments', 'cash_sessions', 'purchases', 'product_sales'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
    }

    public function test_existing_owner_and_settings_are_preserved(): void
    {
        $owner = User::factory()->create(['roles' => ['admin']])->fresh();
        DB::table('settings')->insert([['key' => 'organization', 'value' => 'Existing business'], ['key' => 'currency', 'value' => 'KWD'], ['key' => 'precision', 'value' => '3']]);

        $this->seed(DemoDataSeeder::class);

        $this->assertSame($owner->getAttributes(), $owner->fresh()->getAttributes());
        $this->assertDatabaseHas('settings', ['key' => 'organization', 'value' => 'Existing business']);
        $this->assertDatabaseHas('settings', ['key' => 'currency', 'value' => 'KWD']);
        $this->assertDatabaseHas('services', ['code' => 'DEMO-HAIR-CUT', 'price' => 150000]);
    }

    public function test_default_seeding_does_not_create_demo_data_in_production(): void
    {
        $this->app->instance('env', 'production');

        try {
            $this->app->make(DatabaseSeeder::class)->run();
        } finally {
            $this->app->instance('env', 'testing');
        }

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('services', 0);
    }

    public function test_explicit_demo_seed_refuses_production(): void
    {
        $this->app->instance('env', 'production');
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Demo data is only available in local and testing environments.');

        try {
            $this->app->make(DemoDataSeeder::class)->run();
        } finally {
            $this->app->instance('env', 'testing');
        }
    }
}

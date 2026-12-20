<?php

namespace Tests\Feature;

use App\Domain\Inventory;
use App\Domain\Operations;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Feature tests: the demo seeder creates working role accounts and catalog, is repeatable, and never overwrites edited data or an existing owner.
 */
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
        DB::table('services')->where('code', 'DEMO-PRINT-BW')->update(['price' => 12345, 'active' => 0]);
        DB::table('stock_items')->where('code', 'DEMO-PEN')->update(['name' => 'قلم مخصص', 'price' => 1777, 'active' => 0]);
        $before = [];
        foreach (['users', 'employees', 'settings', 'drawers', 'payment_methods', 'services', 'customers', 'suppliers', 'stock_items', 'stock_movements', 'shift_templates', 'audit_events', 'commerce_requests'] as $table) {
            $before[$table] = DB::table($table)->get()->toJson();
        }

        $this->seed(DemoDataSeeder::class);

        foreach ($before as $table => $rows) {
            $this->assertSame($rows, DB::table($table)->get()->toJson(), $table.' changed on a repeat seed');
        }
        $this->assertTrue(Auth::validate(['email' => $user->email, 'password' => 'changed-password-2026!']));
        $this->assertDatabaseCount('services', 7);
        $this->assertDatabaseCount('customers', 6);
        $this->assertDatabaseCount('suppliers', 3);
        $this->assertDatabaseCount('stock_items', 10);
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
        $this->assertDatabaseHas('services', ['code' => 'DEMO-PRINT-BW', 'price' => 2000]);
    }

    public function test_demo_catalog_contains_stationery_and_printing_services_with_reusable_materials(): void
    {
        $this->seed(DemoDataSeeder::class);

        foreach (['DEMO-PRINT-BW', 'DEMO-PRINT-COLOR', 'DEMO-COPY', 'DEMO-CV', 'DEMO-TYPING', 'DEMO-LAMINATION', 'DEMO-BINDING'] as $code) {
            $this->assertDatabaseHas('services', ['code' => $code, 'active' => 1]);
        }
        foreach (['DEMO-PEN', 'DEMO-PENCIL', 'DEMO-NOTEBOOK', 'DEMO-ERASER', 'DEMO-RULER', 'DEMO-FOLDER'] as $code) {
            $this->assertDatabaseHas('stock_items', ['code' => $code, 'kind' => 'retail', 'active' => 1]);
        }
        foreach (['DEMO-PAPER-A4', 'DEMO-SPIRAL', 'DEMO-LAMINATION-POUCH'] as $code) {
            $this->assertDatabaseHas('stock_items', ['code' => $code, 'kind' => 'both', 'active' => 1]);
        }
        $this->assertDatabaseHas('stock_items', ['code' => 'DEMO-TONER', 'kind' => 'material', 'price' => 0]);
        $this->assertDatabaseHas('suppliers', ['name' => 'النور لتوريدات الورق']);
        $this->assertDatabaseMissing('services', ['code' => 'DEMO-HAIR-CUT']);
    }

    public function test_demo_prices_support_existing_zero_decimal_currency(): void
    {
        $this->assertDemoPricesSupportPrecision(0, 1, 5000, 2);
    }

    public function test_demo_prices_support_existing_one_decimal_currency(): void
    {
        $this->assertDemoPricesSupportPrecision(1, 5, 15000, 15);
    }

    private function assertDemoPricesSupportPrecision(int $precision, int $paperPrice, int $paperValue, int $copyPrice): void
    {
        DB::table('settings')->insert([['key' => 'currency', 'value' => 'JPY'], ['key' => 'precision', 'value' => (string) $precision]]);

        $this->seed(DemoDataSeeder::class);

        $this->assertDatabaseHas('settings', ['key' => 'currency', 'value' => 'JPY']);
        $this->assertDatabaseHas('settings', ['key' => 'precision', 'value' => (string) $precision]);
        $this->assertDatabaseCount('services', 7);
        $this->assertDatabaseCount('stock_items', 10);
        $this->assertDatabaseHas('stock_items', ['code' => 'DEMO-PAPER-A4', 'price' => $paperPrice, 'stock_value' => $paperValue]);
        $this->assertDatabaseHas('services', ['code' => 'DEMO-COPY', 'price' => $copyPrice]);
        $this->assertDatabaseHas('stock_items', ['code' => 'DEMO-TONER', 'price' => 0]);
    }

    public function test_legacy_defaults_are_retired_with_audit_without_changing_history_or_stock(): void
    {
        $this->seed(DemoDataSeeder::class);
        $actor = User::where('email', 'nour.hassan@cqms.test')->firstOrFail();
        $operations = new Operations($actor);
        $service = $operations->service(['code' => 'DEMO-HAIR-CUT', 'name' => 'قص وتصفيف الشعر', 'category' => 'الشعر', 'price' => 15000, 'duration' => 45, 'policy' => 'after', 'active' => 1]);
        $order = $operations->draft(['customer_id' => DB::table('customers')->value('id'), 'lines' => [['service_id' => $service]]]);
        $inventory = new Inventory($actor);
        $item = $inventory->item(['code' => 'DEMO-SHAMPOO', 'name' => 'شامبو للعناية بالشعر', 'kind' => 'retail', 'unit' => 'عبوة', 'price' => 18000, 'active' => 1, 'request_key' => (string) Str::uuid()]);
        $inventory->adjust($item, ['direction' => 'in', 'quantity' => '3', 'unit_cost' => 9000, 'reason' => 'رصيد سابق', 'request_key' => (string) Str::uuid()]);
        $history = DB::table('order_lines')->where('order_id', $order)->get()->toJson();
        $movements = DB::table('stock_movements')->get()->toJson();
        $balance = DB::table('stock_items')->find($item);
        $auditCount = DB::table('audit_events')->count();

        $this->seed(DemoDataSeeder::class);

        $this->assertDatabaseHas('services', ['id' => $service, 'active' => 0, 'price' => 15000]);
        $this->assertDatabaseHas('stock_items', ['id' => $item, 'active' => 0, 'quantity' => $balance->quantity, 'stock_value' => $balance->stock_value]);
        $this->assertSame($history, DB::table('order_lines')->where('order_id', $order)->get()->toJson());
        $this->assertSame($movements, DB::table('stock_movements')->get()->toJson());
        $this->assertSame($auditCount + 2, DB::table('audit_events')->count());
        $auditCount = DB::table('audit_events')->count();
        $this->seed(DemoDataSeeder::class);
        $this->assertSame($auditCount, DB::table('audit_events')->count());
    }

    public function test_legacy_records_with_edited_metadata_remain_active(): void
    {
        $this->seed(DemoDataSeeder::class);
        DB::table('services')->insert(['code' => 'DEMO-HAIR-CUT', 'name' => 'قص وتصفيف الشعر', 'category' => 'الشعر', 'price' => 15000, 'duration' => 45, 'policy' => 'before', 'active' => 1]);
        DB::table('services')->insert(['code' => 'DEMO-HAIR-COLOR', 'name' => 'صبغة الشعر', 'category' => 'الشعر', 'price' => 60000, 'duration' => 120, 'policy' => 'after', 'deposit_kind' => 'percent', 'deposit_value' => 1000, 'active' => 1]);
        DB::table('stock_items')->insert(['code' => 'DEMO-SHAMPOO', 'name' => 'شامبو للعناية بالشعر', 'kind' => 'both', 'unit' => 'عبوة', 'price' => 18000, 'active' => 1]);
        DB::table('stock_items')->insert(['code' => 'DEMO-CONDITIONER', 'name' => 'بلسم مخصص', 'kind' => 'retail', 'unit' => 'عبوة', 'price' => 16000, 'active' => 1]);
        $services = DB::table('services')->get()->toJson();
        $items = DB::table('stock_items')->get()->toJson();

        $this->seed(DemoDataSeeder::class);

        $this->assertSame($services, DB::table('services')->get()->toJson());
        $this->assertSame($items, DB::table('stock_items')->get()->toJson());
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

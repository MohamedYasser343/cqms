<?php

namespace Tests\Feature;

use App\Domain\Administration;
use App\Domain\Inventory;
use App\Domain\Ledger;
use App\Domain\LocalTime;
use App\Domain\Money;
use App\Domain\Operations;
use App\Domain\ProductSales;
use App\Domain\Recovery;
use App\Domain\Reporting;
use App\Domain\Staffing;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class DomainIntegrityTest extends TestCase
{
    private string $databasePath;

    private User $administrator;

    private Operations $operations;

    protected function setUp(): void
    {
        parent::setUp();
        $this->databasePath = tempnam(sys_get_temp_dir(), 'cqms-domain-');
        config(['database.connections.sqlite.database' => $this->databasePath]);
        DB::purge();
        Artisan::call('migrate', ['--force' => true]);
        $this->administrator = User::factory()->create(['roles' => ['admin'], 'active' => true]);
        (new Administration($this->administrator))->settings(['organization' => 'Test', 'currency' => 'EGP', 'precision' => 2, 'timezone' => 'Africa/Cairo', 'receipt_width' => 80]);
        DB::table('payment_methods')->insert(['code' => 'BANK', 'name' => 'Bank', 'kind' => 'noncash', 'reference_required' => 1]);
        $this->operations = new Operations($this->administrator);
    }

    protected function tearDown(): void
    {
        DB::disconnect();
        foreach (['', '-wal', '-shm'] as $suffix) {
            @unlink($this->databasePath.$suffix);
        }parent::tearDown();
    }

    public function test_arabic_money_conversion_is_exact(): void
    {
        $this->assertSame(15050, Money::parse('١٥٠٫٥٠', 2));
        $this->assertSame(1001, Money::parse('10.01', 2));
        $this->assertSame('10.01', Money::decimal(1001, 2));
        $this->assertSame(3000, Money::parse('30', 2));
        $this->expectException(ValidationException::class);
        Money::parse('1.001', 2);
    }

    public function test_dst_invalid_and_ambiguous_local_times_require_resolution(): void
    {
        foreach (['2026-04-24 00:30:00', '2026-10-29 23:30:00'] as $time) {
            try {
                LocalTime::utc($time);
                $this->fail('Unresolved DST time accepted.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('time', $exception->errors());
            }
        }$this->assertSame(23 * 3600, strtotime(LocalTime::dayStartUtc('2026-04-25')) - strtotime(LocalTime::dayStartUtc('2026-04-24')));
        $this->assertSame(25 * 3600, strtotime(LocalTime::dayStartUtc('2026-10-30')) - strtotime(LocalTime::dayStartUtc('2026-10-29')));
        $early = LocalTime::utc('2026-10-29 23:30:00', '+03:00');
        $late = LocalTime::utc('2026-10-29 23:30:00', '+02:00');
        $this->assertSame(3600, strtotime($late) - strtotime($early));
    }

    public function test_randomized_partial_collections_reconcile_each_line_and_order(): void
    {
        mt_srand(42);
        $services = [];
        for ($index = 0; $index < 10; $index++) {
            $services[] = $this->operations->service(['code' => 'S'.$index, 'name' => 'Service '.$index, 'price' => mt_rand(100, 2000), 'policy' => 'flexible', 'active' => 1]);
        }$customer = $this->operations->customer(['name' => 'Customer', 'contact' => '010']);
        $id = $this->operations->draft(['customer_id' => $customer, 'lines' => array_map(fn ($service) => ['service_id' => $service], $services)]);
        $this->operations->issue($id, ['policy' => 'flexible']);
        $total = Ledger::order($id)['charge'];
        $left = $total;
        while ($left > 0) {
            $amount = min($left, mt_rand(1, 500));
            $this->operations->payment($id, ['amount' => $amount, 'method_id' => 1, 'external_reference' => 'VERIFIED', 'request_key' => (string) Str::uuid()]);
            $left -= $amount;
            $ledger = Ledger::order($id);
            $this->assertSame($total - $left, $ledger['retained']);
            $this->assertSame($left, $ledger['due']);
            $this->assertSame(0, $ledger['refund_due']);
        }foreach (Ledger::lines($id) as $line) {
            $this->assertSame($line->charge, $line->retained);
        }
    }

    public function test_historical_cutoff_omits_later_refund_and_csv_neutralizes_formulas(): void
    {
        $this->assertSame('-100', Reporting::safeCsv(-100));
        $this->assertSame("'=SUM(A1)", Reporting::safeCsv('=SUM(A1)'));
        $this->assertSame("' +CMD", Reporting::safeCsv(' +CMD'));
        $customer = $this->operations->customer(['name' => '=FORMULA', 'contact' => '010']);
        $service = $this->operations->service(['code' => 'HIST', 'name' => 'Service', 'price' => 1000, 'policy' => 'flexible', 'active' => 1]);
        $id = $this->operations->draft(['customer_id' => $customer, 'lines' => [['service_id' => $service]]]);
        Carbon::setTestNow('2026-10-01 12:00:00');
        $this->operations->issue($id, ['policy' => 'flexible']);
        try {
            $payment = $this->operations->payment($id, ['amount' => 1000, 'method_id' => 1, 'external_reference' => 'REAL', 'request_key' => (string) Str::uuid()]);
            $line = DB::table('order_lines')->where('order_id', $id)->value('id');
            $allocation = DB::table('payment_allocations')->where('payment_id', $payment)->value('id');
            Carbon::setTestNow('2026-10-02 12:00:00');
            $this->operations->credit($line, ['amount' => 100, 'reason' => 'Later credit']);
            $request = $this->operations->requestRefund($id, ['amount' => 100, 'method_id' => 1, 'reason' => 'Later refund', 'allocations' => [$allocation => 100]]);
            $this->operations->reviewRefund($request, 'approve', ['reason' => 'Reviewed']);
            $this->operations->disburse($request, ['external_reference' => 'REAL-REFUND', 'request_key' => (string) Str::uuid()]);
            $historical = Reporting::financial('2026-10-01 00:00:00', '2026-10-01 23:59:59');
            $current = Reporting::financial('2026-10-01 00:00:00', '2026-10-02 23:59:59');
            $this->assertSame(1000, $historical['net']);
            $this->assertSame(0, $historical['refunds']);
            $this->assertSame(900, $current['net']);
            $this->assertSame(100, $current['refunds']);
            $this->assertSame(1000, Ledger::order($id, '2026-10-01 23:59:59')['retained']);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_retention_preserves_the_last_verified_backup_and_never_live_data(): void
    {
        $directory = sys_get_temp_dir().'/cqms-backups-'.bin2hex(random_bytes(6));
        mkdir($directory, 0700);
        config(['cqms.backup_daily' => 1, 'cqms.backup_weekly' => 1]);
        $snapshots = [];
        try {
            foreach (['2026-08-01', '2026-09-01', '2026-10-01', '2026-10-10'] as $index => $date) {
                Carbon::setTestNow($date.' 12:00:00');
                $snapshots[] = Recovery::backup($directory);
                if ($index === 0) {
                    Recovery::restore($snapshots[0], $directory.'/verified.sqlite');
                }
            }
            $this->assertFileExists($snapshots[0]);
            $this->assertFileDoesNotExist($snapshots[1]);
            $this->assertFileDoesNotExist($snapshots[2]);
            $this->assertFileExists($snapshots[3]);
            $this->assertFileExists($this->databasePath);
            $this->assertSame('ok', DB::selectOne('PRAGMA integrity_check')->integrity_check);
            $manifest = json_decode(file_get_contents($snapshots[3].'.json'), true);
            $this->assertSame(hash_file('sha256', $snapshots[3]), $manifest['checksum']);
            $this->assertArrayNotHasKey('APP_KEY', $manifest);
        } finally {
            Carbon::setTestNow();
            foreach (glob($directory.'/*') as $file) {
                unlink($file);
            }
            rmdir($directory);
        }
    }

    public function test_hours_start_date_attribution_and_independent_gross_exceptions(): void
    {
        DB::table('employees')->insert(['user_id' => $this->administrator->id, 'code' => 'HOURS', 'name' => 'Hours']);
        DB::table('schedule_entries')->insert(['employee_id' => 1, 'starts_at' => '2026-10-09 06:00:00', 'ends_at' => '2026-10-09 14:00:00', 'break_minutes' => 30, 'status' => 'published', 'reason' => 'Test', 'actor_id' => $this->administrator->id]);
        DB::table('attendance_intervals')->insert([['employee_id' => 1, 'original_in' => '2026-10-09 05:50:00', 'effective_in' => '2026-10-09 05:50:00', 'original_out' => '2026-10-09 10:00:00', 'effective_out' => '2026-10-09 10:00:00', 'in_key' => 'hours-A'], ['employee_id' => 1, 'original_in' => '2026-10-09 10:30:00', 'effective_in' => '2026-10-09 10:30:00', 'original_out' => '2026-10-09 15:00:00', 'effective_out' => '2026-10-09 15:00:00', 'in_key' => 'hours-B']]);
        $hours = Staffing::hours(1, '2026-10-09 00:00:00', '2026-10-09 23:59:59', true);
        $this->assertSame(450, $hours['planned']);
        $this->assertSame(520, $hours['actual']);
        $this->assertSame(70, $hours['outside']);
        $this->assertSame(10, $hours['early']);
        $this->assertSame(0, $hours['late_arrival']);
        $this->assertSame(60, $hours['late_finish']);
        $this->assertSame(0, Staffing::hours(1, '2026-10-10 00:00:00', '2026-10-10 23:59:59')['actual']);
    }

    public function test_inventory_and_commerce_history_restore_into_an_isolated_database(): void
    {
        $inventory = new Inventory($this->administrator);
        $item = $inventory->item(['code' => 'RESTORE', 'name' => 'Retail', 'kind' => 'retail', 'unit' => 'piece', 'price' => 1000, 'active' => 1, 'request_key' => (string) Str::uuid()]);
        $inventory->adjust($item, ['direction' => 'in', 'quantity' => '2', 'unit_cost' => 200, 'reason' => 'Opening stock', 'request_key' => (string) Str::uuid()]);
        $sales = new ProductSales($this->administrator);
        $customer = $this->operations->customer(['name' => 'Buyer', 'contact' => '010']);
        $sale = $sales->create(['customer_id' => $customer, 'lines' => [['item_id' => $item, 'quantity' => '1']], 'request_key' => (string) Str::uuid()]);
        $sales->collect($sale, ['amount' => 1000, 'method_id' => 1, 'external_reference' => 'BANK-RESTORE', 'request_key' => (string) Str::uuid()]);
        $directory = sys_get_temp_dir().'/cqms-stock-restore-'.bin2hex(random_bytes(6));
        try {
            $snapshot = Recovery::backup($directory);
            Recovery::restore($snapshot, $directory.'/restored.sqlite');
            $restored = new \SQLite3($directory.'/restored.sqlite', SQLITE3_OPEN_READONLY);
            $this->assertSame(1000, $restored->querySingle('SELECT quantity FROM stock_items'));
            $this->assertSame(200, $restored->querySingle('SELECT stock_value FROM stock_items'));
            $this->assertSame(1000, $restored->querySingle('SELECT SUM(quantity) FROM stock_movements'));
            $this->assertSame(1000, $restored->querySingle('SELECT amount FROM commerce_settlements'));
            $this->assertSame('ok', $restored->querySingle('PRAGMA integrity_check'));
            $this->assertSame(0, $restored->querySingle('SELECT COUNT(*) FROM pragma_foreign_key_check'));
            $restored->close();
            $this->assertSame(1000, (int) DB::table('stock_items')->where('id', $item)->value('quantity'));
        } finally {
            foreach (glob($directory.'/*') ?: [] as $file) {
                unlink($file);
            }
            if (is_dir($directory)) {
                rmdir($directory);
            }
        }
    }
}

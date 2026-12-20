<?php

namespace Tests\Feature;

use App\Domain\Administration;
use App\Domain\Operations;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Feature tests: guards in Operations that mutation testing showed were never asserted - order lifecycle, retired services,
 * inactive employees and payment methods, after-payment policy, deposit boundaries, refund capacity and refund approval.
 */
class MutationGuardTest extends TestCase
{
    private string $databasePath;

    private Operations $operations;

    protected function setUp(): void
    {
        parent::setUp();
        $this->databasePath = tempnam(sys_get_temp_dir(), 'cqms-guard-');
        config(['database.connections.sqlite.database' => $this->databasePath]);
        DB::purge();
        Artisan::call('migrate', ['--force' => true]);
        $administrator = User::factory()->create(['roles' => ['admin'], 'active' => true]);
        (new Administration($administrator))->settings(['organization' => 'Test', 'currency' => 'EGP', 'precision' => 2, 'timezone' => 'Africa/Cairo', 'receipt_width' => 80]);
        DB::table('payment_methods')->insert(['code' => 'BANK', 'name' => 'Bank', 'kind' => 'noncash', 'reference_required' => 1]);
        $this->operations = new Operations($administrator);
    }

    protected function tearDown(): void
    {
        DB::disconnect();
        foreach (['', '-wal', '-shm'] as $suffix) {
            @unlink($this->databasePath.$suffix);
        }
        parent::tearDown();
    }

    private function serviceId(string $policy = 'flexible', int $price = 1000, array $extra = []): int
    {
        return $this->operations->service(['code' => 'S'.Str::random(6), 'name' => 'Service', 'price' => $price, 'policy' => $policy, 'active' => 1] + $extra);
    }

    private function customerId(): int
    {
        return $this->operations->customer(['name' => 'Customer', 'contact' => '010']);
    }

    private function draftOrder(string $policy = 'flexible'): int
    {
        return $this->operations->draft(['customer_id' => $this->customerId(), 'lines' => [['service_id' => $this->serviceId($policy)]]]);
    }

    private function issuedOrder(string $policy = 'flexible'): int
    {
        $order = $this->draftOrder($policy);
        $this->operations->issue($order, ['policy' => $policy]);

        return $order;
    }

    /**
     * @return array{order: int, line: int, allocations: array<int, int>}
     */
    private function paidOrder(array $payments): array
    {
        $order = $this->issuedOrder();
        $allocations = [];
        foreach ($payments as $amount) {
            $payment = $this->operations->payment($order, ['amount' => $amount, 'method_id' => 1, 'external_reference' => 'BANK-REF', 'request_key' => (string) Str::uuid()]);
            $allocations[] = (int) DB::table('payment_allocations')->where('payment_id', $payment)->value('id');
        }

        return ['order' => $order, 'line' => (int) DB::table('order_lines')->where('order_id', $order)->value('id'), 'allocations' => $allocations];
    }

    private function refund(int $order, int $amount, int $allocation): int
    {
        return $this->operations->requestRefund($order, ['amount' => $amount, 'method_id' => 1, 'reason' => 'Customer refund', 'allocations' => [$allocation => $amount]]);
    }

    private function assertRejected(callable $action): void
    {
        try {
            $action();
        } catch (ValidationException) {
            $this->addToAssertionCount(1);

            return;
        }
        $this->fail('The operation was accepted but must be rejected.');
    }

    public function test_only_a_draft_can_be_edited_or_issued_and_it_needs_a_service_line(): void
    {
        $order = $this->issuedOrder();
        $service = DB::table('services')->value('id');
        $this->assertRejected(fn () => $this->operations->issue($order, ['policy' => 'flexible']));
        $this->assertRejected(fn () => $this->operations->editDraft($order, ['lines' => [['service_id' => $service]]]));

        $empty = $this->draftOrder();
        DB::table('order_lines')->where('order_id', $empty)->delete();
        $this->assertRejected(fn () => $this->operations->issue($empty, ['policy' => 'flexible']));
        $this->assertSame('draft', DB::table('orders')->where('id', $empty)->value('lifecycle'));
    }

    public function test_retired_services_and_inactive_employees_are_rejected(): void
    {
        $retired = $this->serviceId();
        DB::table('services')->where('id', $retired)->update(['active' => 0]);
        $this->assertRejected(fn () => $this->operations->draft(['customer_id' => $this->customerId(), 'lines' => [['service_id' => $retired]]]));

        $order = $this->issuedOrder();
        $line = DB::table('order_lines')->where('order_id', $order)->value('id');
        $employee = DB::table('employees')->insertGetId(['user_id' => User::factory()->create()->id, 'code' => 'E-OFF', 'name' => 'Off', 'active' => 0]);
        $this->assertRejected(fn () => $this->operations->assign($line, $employee, 'Cover the shift'));
        $this->assertNull(DB::table('order_lines')->where('id', $line)->value('employee_id'));
    }

    public function test_payments_need_an_open_order_an_active_method_and_finished_work_for_after_policy(): void
    {
        $key = fn () => (string) Str::uuid();
        $draft = $this->draftOrder();
        $this->assertRejected(fn () => $this->operations->payment($draft, ['amount' => 100, 'method_id' => 1, 'external_reference' => 'BANK-REF', 'request_key' => $key()]));

        $order = $this->issuedOrder();
        $inactive = DB::table('payment_methods')->insertGetId(['code' => 'OLD', 'name' => 'Old', 'kind' => 'noncash', 'reference_required' => 1, 'active' => 0]);
        $this->assertRejected(fn () => $this->operations->payment($order, ['amount' => 100, 'method_id' => $inactive, 'external_reference' => 'BANK-REF', 'request_key' => $key()]));

        $after = $this->issuedOrder('after');
        $this->assertRejected(fn () => $this->operations->payment($after, ['amount' => 100, 'method_id' => 1, 'external_reference' => 'BANK-REF', 'request_key' => $key()]));
        $this->assertSame(0, DB::table('payments')->count());
    }

    public function test_deposit_may_equal_but_never_exceed_the_price_or_order_value(): void
    {
        $this->serviceId('deposit', 1000, ['deposit_kind' => 'fixed', 'deposit_value' => 1000]);
        $this->assertRejected(fn () => $this->serviceId('deposit', 1000, ['deposit_kind' => 'fixed', 'deposit_value' => 1001]));

        $order = $this->draftOrder('deposit');
        $this->assertRejected(fn () => $this->operations->issue($order, ['policy' => 'deposit', 'deposit_kind' => 'fixed', 'deposit_value' => 1001]));
        $this->operations->issue($order, ['policy' => 'deposit', 'deposit_kind' => 'fixed', 'deposit_value' => 1000]);
        $this->assertSame(1000, (int) DB::table('orders')->where('id', $order)->value('required_deposit'));
    }

    public function test_a_refund_cannot_exceed_what_is_left_of_the_original_receipt(): void
    {
        $paid = $this->paidOrder([500, 500]);
        $this->operations->credit($paid['line'], ['reason' => 'Customer canceled the work'], true);
        [$first] = $paid['allocations'];
        $request = $this->refund($paid['order'], 300, $first);
        $this->operations->reviewRefund($request, 'approve', ['reason' => 'Reviewed']);
        $this->operations->disburse($request, ['external_reference' => 'BANK-REFUND', 'request_key' => (string) Str::uuid()]);

        $again = $this->refund($paid['order'], 300, $first);
        $this->assertRejected(fn () => $this->operations->reviewRefund($again, 'approve', ['reason' => 'Reviewed']));
        $this->assertSame('requested', DB::table('refund_requests')->where('id', $again)->value('status'));
    }

    public function test_approved_refunds_together_cannot_exceed_the_service_refund_obligation(): void
    {
        $paid = $this->paidOrder([1000]);
        $this->operations->credit($paid['line'], ['amount' => 400, 'reason' => 'Partly not delivered']);
        [$allocation] = $paid['allocations'];
        $this->operations->reviewRefund($this->refund($paid['order'], 300, $allocation), 'approve', ['reason' => 'Reviewed']);

        $second = $this->refund($paid['order'], 200, $allocation);
        $this->assertRejected(fn () => $this->operations->reviewRefund($second, 'approve', ['reason' => 'Reviewed']));
        $this->assertSame('requested', DB::table('refund_requests')->where('id', $second)->value('status'));
    }

    public function test_only_an_approved_refund_can_be_disbursed(): void
    {
        $paid = $this->paidOrder([1000]);
        $this->operations->credit($paid['line'], ['amount' => 400, 'reason' => 'Partly not delivered']);
        $request = $this->refund($paid['order'], 100, $paid['allocations'][0]);

        $this->assertRejected(fn () => $this->operations->disburse($request, ['external_reference' => 'BANK-REFUND', 'request_key' => (string) Str::uuid()]));
        $this->assertSame('requested', DB::table('refund_requests')->where('id', $request)->value('status'));
        $this->assertSame(0, DB::table('refund_allocations')->count());
    }
}

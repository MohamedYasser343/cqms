<?php

namespace Tests\Feature;

use App\Domain\Administration;
use App\Domain\Operations;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class OverpaymentFeedbackTest extends TestCase
{
    use DatabaseMigrations;

    private int $service;

    protected function setUp(): void
    {
        parent::setUp();

        $admin = User::factory()->create(['roles' => ['admin'], 'active' => true]);
        $cashier = User::factory()->create(['roles' => ['cashier'], 'active' => true]);
        (new Administration($admin))->settings(['organization' => 'Coursework', 'currency' => 'EGP', 'precision' => 2, 'timezone' => 'Africa/Cairo', 'receipt_width' => 80]);
        $this->service = (new Operations($admin))->service(['code' => 'COURSE-SERVICE', 'name' => 'Course service', 'price' => 1000, 'policy' => 'flexible', 'active' => 1]);
        DB::table('payment_methods')->insert(['id' => 1, 'code' => 'BANK', 'name' => 'Bank', 'kind' => 'noncash', 'reference_required' => 1]);
        $this->actingAs($cashier)->withSession(['locale' => 'en']);
    }

    public function test_issued_order_overpayment_reports_the_maximum(): void
    {
        $order = $this->postJson('/actions/service-order', $this->checkout('0'))->assertOk()->json('id');
        $this->assertFeedback('/actions/payment/'.$order, $this->payment(), 'Payment exceeds the current balance due. Maximum: 10.00 EGP.');
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_inline_overpayment_reports_the_maximum_without_saving(): void
    {
        $this->assertFeedback('/actions/service-order', $this->checkout('2'), 'Payment exceeds the current balance due. Maximum: 10.00 EGP.');
        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_arabic_overpayment_feedback_preserves_the_exact_limit(): void
    {
        $order = $this->postJson('/actions/service-order', $this->checkout('0'))->assertOk()->json('id');
        $this->withSession(['locale' => 'ar']);
        $message = 'الدفعة أكبر من المبلغ المستحق دلوقتي. الحد الأقصى: 10.00 EGP.';
        $this->assertFeedback('/actions/payment/'.$order, $this->payment(), $message);
        $this->assertFeedback('/actions/service-order', $this->checkout('2'), $message);
    }

    #[DataProvider('paymentBoundaries')]
    public function test_payment_amount_boundary(int $amount, bool $accepted): void
    {
        $order = $this->postJson('/actions/service-order', $this->checkout('0'))->assertOk()->json('id');
        $response = $this->postJson('/actions/payment/'.$order, array_replace($this->payment(), ['amount' => $amount]));

        $response->assertStatus($accepted ? 200 : 422);
        $this->assertDatabaseCount('payments', $accepted ? 1 : 0);
    }

    public static function paymentBoundaries(): array
    {
        return [[0, false], [1, true], [2, true], [999, true], [1000, true], [1001, false]];
    }

    #[DataProvider('openingFloatBoundaries')]
    public function test_opening_float_boundary(int $amount, bool $accepted): void
    {
        $drawer = DB::table('drawers')->insertGetId(['code' => 'COURSE', 'name' => 'Course drawer', 'active' => 1]);
        $response = $this->postJson('/actions/open-session', ['drawer_id' => $drawer, 'opening_float' => $amount]);

        $response->assertStatus($accepted ? 200 : 422);
        $this->assertDatabaseCount('cash_sessions', $accepted ? 1 : 0);
    }

    public static function openingFloatBoundaries(): array
    {
        return [[-1, false], [0, true], [1, true], [99999999999, true], [100000000000, true], [100000000001, false]];
    }

    private function checkout(string $collection): array
    {
        return [
            'request_key' => (string) Str::uuid(),
            'collect_now' => $collection,
            'customer' => ['name' => 'Test customer', 'contact' => '01000000000'],
            'lines' => [['service_id' => $this->service]],
            'checkout' => $this->payment(),
        ];
    }

    private function payment(): array
    {
        return ['request_key' => (string) Str::uuid(), 'method_id' => 1, 'amount' => 1001, 'external_reference' => 'COURSE-001'];
    }

    private function assertFeedback(string $route, array $data, string $message): void
    {
        $this->postJson($route, $data)->assertUnprocessable()->assertJsonPath('errors.operation.0', $message);
    }
}

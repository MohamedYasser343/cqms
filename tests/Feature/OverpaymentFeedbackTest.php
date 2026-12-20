<?php

namespace Tests\Feature;

use App\Domain\Administration;
use App\Domain\Operations;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class OverpaymentFeedbackTest extends TestCase
{
    use DatabaseMigrations;

    private const ENGLISH_LIMIT = 'Payment exceeds the current balance due. Maximum: 10.00 EGP.';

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
        $this->assertFeedback('/actions/payment/'.$order, $this->payment(), self::ENGLISH_LIMIT);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_inline_overpayment_reports_the_maximum_without_saving(): void
    {
        $this->assertFeedback('/actions/service-order', $this->checkout('2'), self::ENGLISH_LIMIT);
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

<?php

namespace App\Domain;

use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

final class DailyOperations extends CommerceAction
{
    public function serviceOrder(array $data): int
    {
        Access::require($this->actor, 'orders');
        validator($data, ['collect_now' => 'required|in:0,1,2', 'finished' => 'sometimes|boolean', 'checkout' => 'nullable|array', 'customer' => 'nullable|array', 'customer.name' => 'nullable|required_with:customer.contact|string|max:160', 'customer.contact' => 'nullable|required_with:customer.name|string|max:160'])->validate();
        $key = $data['request_key'] ?? '';

        return $this->atomic('daily.service', $data, function (array $data) use ($key): int {
            $operations = new Operations($this->actor);
            if (empty($data['customer_id']) && ! empty($data['customer']['name'])) {
                $data['customer_id'] = $operations->customer($data['customer']);
            }
            $collect = (string) $data['collect_now'];
            $this->check($collect === '1' || ! empty($data['customer_id']), 'Choose or add a customer when payment will be collected later.');
            $id = $operations->draft($data);
            $total = (int) DB::table('order_lines')->where('order_id', $id)->sum('quoted');
            $checkout = $data['checkout'] ?? [];
            $checkout['request_key'] = (string) Uuid::uuid5(Uuid::NAMESPACE_URL, $key.':service-payment');
            if ($collect === '1') {
                $checkout['amount'] = $total;
            }
            if ($collect !== '0' && $total > 0) {
                $this->prepareCashCheckout($checkout);
            }
            $issue = ['policy' => $collect === '1' && empty($data['finished']) ? 'before' : 'flexible', 'finish_work' => ! empty($data['finished'])];
            if (empty($data['customer_id']) && $collect === '1') {
                $issue['checkout'] = $checkout;
            }
            $operations->issue($id, $issue);
            if (! empty($data['customer_id']) && $collect !== '0' && $total > 0) {
                $operations->payment($id, $checkout);
            }

            return $id;
        });
    }

    public function finishService(int $id, array $data): int
    {
        Access::require($this->actor, 'work');

        return $this->atomic('daily.finish', $data, function () use ($id): int {
            $line = $this->record('order_lines', $id);
            $operations = new Operations($this->actor);
            if ($line->state === 'pending') {
                $operations->work($id, 'start');
            }
            $operations->work($id, 'complete');

            return $id;
        }, $id);
    }

    public function purchase(array $data): int
    {
        Access::require($this->actor, 'purchasing');
        validator($data, ['received_now' => 'required|boolean', 'pay_now' => 'required|boolean', 'checkout' => 'nullable|array'])->validate();
        $this->check(! $data['pay_now'] || $data['received_now'], 'Receive the goods before recording their payment.');
        $key = $data['request_key'] ?? '';

        return $this->atomic('daily.purchase', $data, function (array $data) use ($key): int {
            $purchase = new Purchasing($this->actor);
            $id = $purchase->create($data + ['request_key' => (string) Uuid::uuid5(Uuid::NAMESPACE_URL, $key.':purchase')]);
            if ($data['received_now']) {
                $lines = DB::table('purchase_lines')->where('purchase_id', $id)->get()->map(fn (object $line): array => ['line_id' => $line->id, 'quantity' => Money::decimal($line->quantity, 3)])->all();
                $purchase->receive($id, ['lines' => $lines, 'request_key' => (string) Uuid::uuid5(Uuid::NAMESPACE_URL, $key.':receive')]);
            }
            if ($data['pay_now']) {
                $checkout = $data['checkout'] ?? [];
                $checkout['amount'] = $purchase->balance($id)['due'];
                $checkout['request_key'] = (string) Uuid::uuid5(Uuid::NAMESPACE_URL, $key.':supplier-payment');
                if ($checkout['amount'] > 0) {
                    $this->prepareCashCheckout($checkout);
                    $purchase->pay($id, $checkout);
                }
            }

            return $id;
        });
    }
}

<?php

namespace App\Domain;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Ramsey\Uuid\Uuid;

final class DailyOperations extends CommerceAction
{
    public function serviceOrder(array $data): int
    {
        Access::require($this->actor, 'orders');
        validator($data, ['collect_now' => 'required|in:0,1,2', 'finished' => 'sometimes|boolean', 'checkout' => 'nullable|array', 'discount' => 'nullable|array', 'customer' => 'nullable|array', 'customer.name' => 'nullable|required_with:customer.contact|string|max:160', 'customer.contact' => 'nullable|required_with:customer.name|string|max:160'])->validate();
        $key = $data['request_key'] ?? '';

        return $this->atomic('daily.service', $data, function (array $data) use ($key): int {
            $operations = new Operations($this->actor);
            if (empty($data['customer_id']) && ! empty($data['customer']['name'])) {
                $data['customer_id'] = $operations->customer($data['customer']);
            }
            validator($data, [
                'lines' => 'required|array|min:1|max:100',
                'lines.*.service_id' => 'required',
                'lines.*.custom_name' => 'nullable|string|max:160',
                'lines.*.custom_price' => 'nullable|integer|min:1|max:100000000000',
            ])->validate();
            foreach ($data['lines'] as &$line) {
                if (($line['service_id'] ?? null) !== 'other') {
                    continue;
                }
                $name = trim($line['custom_name'] ?? '');
                $this->check($name !== '' && isset($line['custom_price']), 'Enter the new service name and price.');
                $service = ['code' => 'CUSTOM-'.str_replace('-', '', (string) Str::uuid()), 'name' => $name, 'price' => $line['custom_price'], 'policy' => 'flexible', 'active' => 1];
                $line['service_id'] = DB::table('services')->insertGetId($service);
                unset($line['quoted'], $line['reason']);
                DB::table('audit_events')->insert(['actor_id' => $this->actor->id, 'action' => 'service.custom_created', 'entity_type' => 'services', 'entity_id' => $line['service_id'], 'after_json' => json_encode($service), 'posted_at' => Operations::now()]);
            }
            unset($line);
            $collect = (string) $data['collect_now'];
            $id = $operations->draft($data);
            $lines = DB::table('order_lines')->where('order_id', $id)->orderBy('sequence')->get();
            $discount = SaleDiscount::calculate($lines->pluck('quoted')->all(), $data['discount'] ?? []);
            if ($discount['discount_kind'] !== null) {
                DB::table('orders')->where('id', $id)->update(array_intersect_key($discount, array_flip(['discount_kind', 'discount_value', 'discount_amount'])));
                foreach ($lines as $index => $line) {
                    DB::table('order_lines')->where('id', $line->id)->update(['quoted' => $line->quoted - $discount['allocations'][$index], 'discount_amount' => $discount['allocations'][$index]]);
                }
                SaleDiscount::audit($this->actor, 'orders', $id, $discount, $this->currency());
            }
            $total = $discount['total'];
            $checkout = $data['checkout'] ?? [];
            if ($total === 0) {
                validator($checkout, ['amount' => 'sometimes|integer|min:0|max:0'])->validate();
                $collect = '1';
            }
            $this->check($collect === '1' || ! empty($data['customer_id']), 'Choose or add a customer when payment will be collected later.');
            $checkout['request_key'] = (string) Uuid::uuid5(Uuid::NAMESPACE_URL, $key.':service-payment');
            if ($collect === '1') {
                $checkout['amount'] = $total;
            }
            if ($collect === '2') {
                validator($checkout, ['amount' => 'required|integer|min:0|max:100000000000'])->validate();
                if ((int) $checkout['amount'] > $total) {
                    $currency = $this->currency();
                    $this->check(false, __('Payment exceeds the current balance due. Maximum: :limit.', ['limit' => Money::decimal($total, $currency['precision']).' '.$currency['currency']]));
                }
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
                    $purchase->pay($id, $checkout);
                }
            }

            return $id;
        });
    }
}

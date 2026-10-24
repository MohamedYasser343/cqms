<?php

namespace App\Domain;

use Illuminate\Support\Facades\DB;

final class ProductSales extends CommerceAction
{
    public function create(array $data): int
    {
        Access::require($this->actor, 'product_sales');
        validator($data, ['customer_id' => 'nullable|integer', 'lines' => 'required|array|min:1|max:50', 'lines.*.item_id' => 'required|integer', 'lines.*.quantity' => 'required|string', 'lines.*.unit_price' => 'nullable|integer|min:0|max:100000000000'])->validate();

        return $this->atomic('sale.create', $data, function (array $data) {
            $customer = ! empty($data['customer_id']) ? $this->record('customers', (int) $data['customer_id']) : null;
            $id = DB::table('product_sales')->insertGetId(['reference' => Operations::reference('PSL'), 'customer_id' => $customer?->id, 'customer_name' => $customer?->name ?? __('Anonymous walk-in'), 'actor_id' => $this->actor->id, 'posted_at' => Operations::now()] + $this->currency());
            $total = 0;
            foreach ($data['lines'] as $input) {
                $item = $this->record('stock_items', (int) $input['item_id']);
                $this->check($item->active && in_array($item->kind, ['retail', 'both']), 'Choose an active retail product.');
                $quantity = self::quantity($input['quantity']);
                $price = isset($input['unit_price']) ? (int) $input['unit_price'] : $item->price;
                if ($price !== $item->price) {
                    Access::require($this->actor, 'inventory');
                    $this->reason($data);
                }
                $amount = self::proportional($price, $quantity, 1000);
                $total += $amount;
                $this->check($total <= 100000000000, 'The amount is too large.');
                $this->check($quantity <= $item->quantity, 'Not enough stock. Check the available quantity before continuing.');
                $cost = self::proportional($item->stock_value, $quantity, $item->quantity);
                $line = DB::table('product_sale_lines')->insertGetId(['sale_id' => $id, 'item_id' => $item->id, 'name' => $item->name, 'unit' => $item->unit, 'quantity' => $quantity, 'unit_price' => $price, 'amount' => $amount, 'cost' => $cost]);
                (new Inventory($this->actor))->move($item->id, -$quantity, -$cost, 'sale', 'product_sale_lines', $line);
            }
            if (! empty($data['checkout'])) {
                $this->check(($customer !== null && empty($data['checkout']['full'])) || (int) ($data['checkout']['amount'] ?? 0) === $total, 'Immediate checkout must collect the full product total.');
                if ($total > 0) {
                    $this->prepareCashCheckout($data['checkout']);
                    (new CommerceSettlement($this->actor))->post('sale', $id, 1, $data['checkout'], $this->balance($id));
                }
            }
            $this->check($customer !== null || $this->balance($id)['due'] === 0, 'Choose a named customer for partial or deferred product payment.');

            return $id;
        });
    }

    /** @return array{charge:int,net_paid:int,due:int,refund_due:int} */
    public function balance(int $id): array
    {
        $charge = (int) DB::table('product_sale_lines')->where('sale_id', $id)->sum('amount') - (int) DB::table('product_returns')->where('sale_id', $id)->sum('amount');
        $paid = (int) DB::table('commerce_settlements')->where('document_type', 'sale')->where('document_id', $id)->selectRaw('COALESCE(SUM(direction*amount),0) net')->value('net');

        return ['charge' => $charge, 'net_paid' => $paid, 'due' => max(0, $charge - $paid), 'refund_due' => max(0, $paid - $charge)];
    }

    public function collect(int $id, array $data): int
    {
        Access::require($this->actor, 'product_sales');

        return $this->atomic('sale.collect', $data, function (array $data) use ($id) {
            $this->record('product_sales', $id);

            return (new CommerceSettlement($this->actor))->post('sale', $id, 1, $data, $this->balance($id));
        }, $id);
    }

    public function returnGoods(int $id, array $data): int
    {
        Access::require($this->actor, 'inventory');
        if (isset($data['lines'])) {
            validator($data, ['lines' => 'required|array|min:1|max:50', 'lines.*.line_id' => 'required|integer|distinct', 'lines.*.quantity' => 'nullable|string'])->validate();
        }

        return $this->atomic('sale.return', $data, function (array $data) use ($id): int {
            $result = null;
            foreach ($data['lines'] ?? [$data] as $input) {
                if (isset($data['lines']) && (($input['quantity'] ?? '') === '' || Money::parse($input['quantity'], 3) === 0)) {
                    continue;
                }
                $returned = $this->returnLine($id, array_replace($input, ['reason' => $this->reason($data)]));
                $result ??= $returned;
            }
            $this->check($result !== null, 'Enter at least one quantity actually returned.');

            return $result;
        }, $id);
    }

    private function returnLine(int $id, array $data): int
    {
        validator($data, ['disposition' => 'required|in:restock,discard'])->validate();
        $line = $this->record('product_sale_lines', (int) ($data['line_id'] ?? 0));
        $this->check($line->sale_id === $id, 'Choose a line from this product sale.');
        $quantity = self::quantity((string) ($data['quantity'] ?? ''));
        $returned = (int) DB::table('product_returns')->where('line_id', $line->id)->sum('quantity');
        $this->check($quantity + $returned <= $line->quantity, 'The return exceeds the original quantity still eligible for return.');
        $previous = DB::table('product_returns')->where('line_id', $line->id)->selectRaw('COALESCE(SUM(amount),0) amount, COALESCE(SUM(cost),0) cost')->first();
        $amount = self::proportional($line->amount, $quantity + $returned, $line->quantity) - $previous->amount;
        $cost = self::proportional($line->cost, $quantity + $returned, $line->quantity) - $previous->cost;
        $reason = $this->reason($data);
        $return = DB::table('product_returns')->insertGetId(['sale_id' => $id, 'line_id' => $line->id, 'quantity' => $quantity, 'amount' => $amount, 'cost' => $cost, 'disposition' => $data['disposition'], 'reason' => $reason, 'actor_id' => $this->actor->id, 'posted_at' => Operations::now()]);
        if ($data['disposition'] === 'restock') {
            (new Inventory($this->actor))->move($line->item_id, $quantity, $cost, 'product_return', 'product_returns', $return, $reason);
        }

        return $return;
    }

    public function refund(int $id, array $data): int
    {
        Access::require($this->actor, 'product_sales');

        return $this->atomic('sale.refund', $data, function (array $data) use ($id) {
            $this->record('product_sales', $id);

            return (new CommerceSettlement($this->actor))->post('sale', $id, -1, $data, $this->balance($id), true);
        }, $id);
    }
}

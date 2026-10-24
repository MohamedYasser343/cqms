<?php

namespace App\Domain;

use Illuminate\Support\Facades\DB;

final class Inventory extends CommerceAction
{
    public function item(array $data, ?int $id = null): int
    {
        Access::require($this->actor, 'inventory');
        validator($data, ['code' => 'nullable|string|max:40', 'name' => 'required|string|max:160', 'kind' => 'required|in:retail,material,both', 'unit' => 'required|string|max:40', 'price' => 'required|integer|min:0|max:100000000000', 'active' => 'required|boolean'])->validate();

        return $this->atomic('stock.item', $data, function (array $data) use ($id) {
            $this->currency();
            $data['code'] ??= Operations::reference('ITM');
            $this->check(! DB::table('stock_items')->where('code', $data['code'])->when($id, fn ($q) => $q->where('id', '!=', $id))->exists(), 'Item code already exists.');
            $row = array_intersect_key($data, array_flip(['code', 'name', 'kind', 'unit', 'price', 'active']));
            if ($id) {
                $item = $this->record('stock_items', $id);
                $this->check($item->code === $data['code'] && $item->unit === $data['unit'], 'Keep the original item code and stock unit. Create another item for a different unit.');
                DB::table('stock_items')->where('id', $id)->update($row);

                return $id;
            }

            return DB::table('stock_items')->insertGetId($row);
        }, $id);
    }

    public function adjust(int $id, array $data): int
    {
        Access::require($this->actor, 'inventory');
        validator($data, ['quantity' => 'required_without:counted_quantity|string', 'direction' => 'required_without:counted_quantity|in:in,out', 'counted_quantity' => 'sometimes|required|string', 'expected_quantity' => 'required_with:counted_quantity|string', 'unit_cost' => 'nullable|integer|min:0|max:100000000000'])->validate();

        return $this->atomic('stock.adjust', $data, function (array $data) use ($id) {
            if (isset($data['counted_quantity'])) {
                $item = $this->record('stock_items', $id);
                $counted = Money::parse($data['counted_quantity'], 3);
                $this->check($counted >= 0 && $counted <= 1000000000, 'Enter a valid counted quantity.');
                $this->check(Money::parse($data['expected_quantity'], 3) === $item->quantity, 'Stock changed while you counted. Refresh and check the quantity again.');
                $difference = $counted - $item->quantity;
                $this->check($difference !== 0, 'The counted quantity already matches the stock balance.');
                $data['direction'] = $difference > 0 ? 'in' : 'out';
                $data['quantity'] = Money::decimal(abs($difference), 3);
            }
            $quantity = self::quantity($data['quantity']);
            $value = null;
            if ($data['direction'] === 'in') {
                $this->check(isset($data['unit_cost']), 'Enter the cost per stock unit for incoming stock.');
                $value = self::proportional((int) $data['unit_cost'], $quantity, 1000);
            }

            return $this->move($id, $data['direction'] === 'in' ? $quantity : -$quantity, $value, 'adjustment', 'stock_items', $id, $this->reason($data));
        }, $id);
    }

    public function move(int $itemId, int $quantity, ?int $value, string $kind, string $sourceType, int $sourceId, ?string $reason = null, ?int $serviceLineId = null, ?int $originId = null): int
    {
        $this->check(DB::connection()->getPdo()->inTransaction(), 'Stock movements must be saved within a transaction.');
        $item = $this->record('stock_items', $itemId);
        $this->check($quantity !== 0 && $item->quantity + $quantity >= 0 && $item->quantity + $quantity <= 1000000000, 'Not enough stock. Check the available quantity before continuing.');
        if ($quantity < 0 && $value === null) {
            $value = -self::proportional($item->stock_value, -$quantity, $item->quantity);
        }
        $this->check($value !== null && $item->stock_value + $value >= 0 && $item->stock_value + $value <= 100000000000, 'The stock value is outside the supported range.');

        return DB::table('stock_movements')->insertGetId(['item_id' => $itemId, 'quantity' => $quantity, 'value' => $value, 'kind' => $kind, 'source_type' => $sourceType, 'source_id' => $sourceId, 'reason' => $reason, 'service_line_id' => $serviceLineId, 'origin_id' => $originId, 'actor_id' => $this->actor->id, 'posted_at' => Operations::now()]);
    }

    private function serviceAccess(int $id): object
    {
        $line = $this->record('order_lines', $id);
        $order = $this->record('orders', $line->order_id);
        $this->check($order->lifecycle === 'issued' && in_array($line->state, ['in_progress', 'completed']), 'Choose an issued service that has started or completed.');
        if (! $this->actor->canDo('inventory')) {
            $this->check($line->employee_id === Access::employee($this->actor)->id, 'You can record materials only for your assigned services.');
        }

        return $line;
    }

    public function consume(int $id, array $data): int
    {
        abort_unless($this->actor->canDo('inventory') || $this->actor->canDo('work'), 403);
        if (! $this->actor->canDo('inventory')) {
            Access::employee($this->actor);
        }
        validator($data, ['line_id' => 'required|integer', 'quantity' => 'required|string', 'kind' => 'required|in:consumption,waste'])->validate();

        return $this->atomic('stock.consume', $data, function (array $data) use ($id) {
            return $this->consumeItem($id, $data);
        }, $id);
    }

    public function consumeMany(int $serviceLineId, array $data): int
    {
        abort_unless($this->actor->canDo('inventory') || $this->actor->canDo('work'), 403);
        if (! $this->actor->canDo('inventory')) {
            Access::employee($this->actor);
        }
        validator($data, ['lines' => 'required|array|min:1|max:50', 'lines.*.item_id' => 'required|integer', 'lines.*.quantity' => 'required|string', 'lines.*.kind' => 'required|in:consumption,waste', 'note' => 'nullable|string|max:1600', 'reason' => 'required|string|min:3|max:2000'])->validate();

        return $this->atomic('stock.consume_many', $data, function (array $data) use ($serviceLineId): int {
            $this->serviceAccess($serviceLineId);
            if (! empty(trim($data['note'] ?? ''))) {
                $data['reason'] = ($data['reason'] ?? '').' — '.trim($data['note']);
            }
            $result = null;
            foreach ($data['lines'] as $input) {
                $movement = $this->consumeItem((int) $input['item_id'], array_replace($input, ['line_id' => $serviceLineId, 'reason' => $this->reason($data)]));
                $result ??= $movement;
            }

            return $result;
        }, $serviceLineId);
    }

    private function consumeItem(int $id, array $data): int
    {
        $line = $this->serviceAccess((int) $data['line_id']);
        $item = $this->record('stock_items', $id);
        $this->check($item->active && in_array($item->kind, ['material', 'both']), 'Choose an active service material.');

        return $this->move($id, -self::quantity($data['quantity']), null, $data['kind'], 'order_lines', $line->id, $this->reason($data), $line->id);
    }

    public function returnMaterial(int $id, array $data): int
    {
        abort_unless($this->actor->canDo('inventory') || $this->actor->canDo('work'), 403);

        return $this->atomic('stock.material_return', $data, function (array $data) use ($id) {
            $original = $this->record('stock_movements', $id);
            $this->check($original->kind === 'consumption', 'Only unused consumed material can be returned. Waste cannot be returned.');
            $this->serviceAccess($original->service_line_id);
            $quantity = self::quantity((string) ($data['quantity'] ?? ''));
            $returned = (int) DB::table('stock_movements')->where('origin_id', $id)->sum('quantity');
            $this->check($returned + $quantity <= -$original->quantity, 'The return exceeds the original quantity still eligible for return.');
            $prior = (int) DB::table('stock_movements')->where('origin_id', $id)->sum('value');
            $value = self::proportional(-$original->value, $returned + $quantity, -$original->quantity) - $prior;

            return $this->move($original->item_id, $quantity, $value, 'material_return', 'stock_movements', $id, $this->reason($data), $original->service_line_id, $id);
        }, $id);
    }
}

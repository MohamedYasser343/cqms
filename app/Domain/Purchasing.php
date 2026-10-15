<?php

namespace App\Domain;

use Illuminate\Support\Facades\DB;

final class Purchasing extends CommerceAction
{
    public function supplier(array $data, ?int $id = null): int
    {
        Access::require($this->actor, 'purchasing');
        validator($data, ['name' => 'required|string|max:160', 'contact' => 'required|string|max:160', 'active' => 'sometimes|boolean'])->validate();

        return $this->atomic('purchase.supplier', $data, function (array $data) use ($id) {
            $row = ['name' => $data['name'], 'contact' => $data['contact'], 'active' => (int) ($data['active'] ?? 1)];
            if ($id) {
                $this->record('suppliers', $id);
                DB::table('suppliers')->where('id', $id)->update($row);

                return $id;
            }

            return DB::table('suppliers')->insertGetId($row);
        }, $id);
    }

    public function create(array $data): int
    {
        Access::require($this->actor, 'purchasing');
        validator($data, ['supplier_id' => 'required|integer', 'lines' => 'required|array|min:1|max:50', 'lines.*.item_id' => 'required|integer', 'lines.*.quantity' => 'required|string', 'lines.*.unit_price' => 'required|integer|min:0|max:100000000000'])->validate();

        return $this->atomic('purchase.create', $data, function (array $data) {
            $supplier = $this->record('suppliers', (int) $data['supplier_id']);
            $this->check((bool) $supplier->active, 'Choose an active supplier.');
            $id = DB::table('purchases')->insertGetId(['reference' => Operations::reference('PUR'), 'supplier_id' => $supplier->id, 'supplier_name' => $supplier->name, 'actor_id' => $this->actor->id, 'posted_at' => Operations::now()] + $this->currency());
            $total = 0;
            foreach ($data['lines'] as $input) {
                $item = $this->record('stock_items', (int) $input['item_id']);
                $this->check((bool) $item->active, 'Choose an active stock item.');
                $quantity = self::quantity($input['quantity']);
                $amount = self::proportional((int) $input['unit_price'], $quantity, 1000);
                $total += $amount;
                $this->check($total <= 100000000000, 'The amount is too large.');
                DB::table('purchase_lines')->insert(['purchase_id' => $id, 'item_id' => $item->id, 'name' => $item->name, 'unit' => $item->unit, 'quantity' => $quantity, 'unit_price' => (int) $input['unit_price'], 'amount' => $amount]);
            }

            return $id;
        });
    }

    public function receive(int $id, array $data): int
    {
        Access::require($this->actor, 'purchasing');

        if (isset($data['lines'])) {
            validator($data, ['lines' => 'required|array|min:1|max:50', 'lines.*.line_id' => 'required|integer|distinct', 'lines.*.quantity' => 'nullable|string'])->validate();
        }

        return $this->atomic('purchase.receive', $data, function (array $data) use ($id): int {
            $this->record('purchases', $id);
            $receipt = null;
            foreach ($data['lines'] ?? [$data] as $input) {
                $line = $this->record('purchase_lines', (int) ($input['line_id'] ?? 0));
                $this->check($line->purchase_id === $id, 'Choose a line from this purchase.');
                if (isset($data['lines']) && (($input['quantity'] ?? '') === '' || Money::parse($input['quantity'], 3) === 0)) {
                    continue;
                }
                $result = $this->receiveLine($id, $input);
                $receipt ??= $result;
            }
            $this->check($receipt !== null, 'Enter at least one quantity actually received.');

            return $receipt;
        }, $id);
    }

    private function receiveLine(int $id, array $data): int
    {
        $line = $this->record('purchase_lines', (int) ($data['line_id'] ?? 0));
        $this->check($line->purchase_id === $id, 'Choose a line from this purchase.');
        $quantity = self::quantity((string) ($data['quantity'] ?? ''));
        $received = (int) DB::table('purchase_receipts')->where('line_id', $line->id)->sum('quantity');
        $this->check($quantity + $received <= $line->quantity, 'The receipt exceeds the quantity still waiting for delivery.');
        $previous = (int) DB::table('purchase_receipts')->where('line_id', $line->id)->sum('amount');
        $amount = self::proportional($line->amount, $quantity + $received, $line->quantity) - $previous;
        $receipt = DB::table('purchase_receipts')->insertGetId(['purchase_id' => $id, 'line_id' => $line->id, 'quantity' => $quantity, 'amount' => $amount, 'actor_id' => $this->actor->id, 'posted_at' => Operations::now()]);
        (new Inventory($this->actor))->move($line->item_id, $quantity, $amount, 'receipt', 'purchase_receipts', $receipt);

        return $receipt;
    }

    public function returnGoods(int $id, array $data): int
    {
        Access::require($this->actor, 'purchasing');
        if (isset($data['lines'])) {
            validator($data, ['lines' => 'required|array|min:1|max:50', 'lines.*.line_id' => 'required|integer|distinct', 'lines.*.quantity' => 'nullable|string'])->validate();
        }

        return $this->atomic('purchase.return', $data, function (array $data) use ($id): int {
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
        $line = $this->record('purchase_lines', (int) ($data['line_id'] ?? 0));
        $this->check($line->purchase_id === $id, 'Choose a line from this purchase.');
        $quantity = self::quantity((string) ($data['quantity'] ?? ''));
        $received = (int) DB::table('purchase_receipts')->where('line_id', $line->id)->sum('quantity');
        $returned = (int) DB::table('purchase_returns')->where('line_id', $line->id)->sum('quantity');
        $this->check($quantity + $returned <= $received, 'The return exceeds the original quantity still eligible for return.');
        $previous = (int) DB::table('purchase_returns')->where('line_id', $line->id)->sum('amount');
        $amount = self::proportional($line->amount, $quantity + $returned, $line->quantity) - $previous;
        $reason = $this->reason($data);
        $return = DB::table('purchase_returns')->insertGetId(['purchase_id' => $id, 'line_id' => $line->id, 'quantity' => $quantity, 'amount' => $amount, 'reason' => $reason, 'actor_id' => $this->actor->id, 'posted_at' => Operations::now()]);
        (new Inventory($this->actor))->move($line->item_id, -$quantity, null, 'purchase_return', 'purchase_returns', $return, $reason);

        return $return;
    }

    /** @return array{charge:int,net_paid:int,due:int,refund_due:int} */
    public function balance(int $id): array
    {
        $charge = (int) DB::table('purchase_receipts')->where('purchase_id', $id)->sum('amount') - (int) DB::table('purchase_returns')->where('purchase_id', $id)->sum('amount');
        $paid = -(int) DB::table('commerce_settlements')->where('document_type', 'purchase')->where('document_id', $id)->selectRaw('COALESCE(SUM(direction*amount),0) net')->value('net');

        return ['charge' => $charge, 'net_paid' => $paid, 'due' => max(0, $charge - $paid), 'refund_due' => max(0, $paid - $charge)];
    }

    public function pay(int $id, array $data): int
    {
        Access::require($this->actor, 'purchasing');

        return $this->atomic('purchase.pay', $data, function (array $data) use ($id) {
            $this->record('purchases', $id);

            return (new CommerceSettlement($this->actor))->post('purchase', $id, -1, $data, $this->balance($id));
        }, $id);
    }

    public function refund(int $id, array $data): int
    {
        Access::require($this->actor, 'purchasing');

        return $this->atomic('purchase.refund', $data, function (array $data) use ($id) {
            $this->record('purchases', $id);

            return (new CommerceSettlement($this->actor))->post('purchase', $id, 1, $data, $this->balance($id), true);
        }, $id);
    }
}

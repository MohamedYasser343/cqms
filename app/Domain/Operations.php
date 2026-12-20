<?php

namespace App\Domain;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class Operations
{
    public function __construct(private User $actor) {}

    public static function now(): string
    {
        return now('UTC')->format('Y-m-d H:i:s');
    }

    public static function reference(string $prefix): string
    {
        return WriteTransaction::run(function () use ($prefix) {
            DB::table('reference_sequences')->insertOrIgnore(['prefix' => $prefix, 'value' => 1]);
            $number = (int) DB::table('reference_sequences')->where('prefix', $prefix)->value('value');
            DB::table('reference_sequences')->where('prefix', $prefix)->update(['value' => $number + 1]);

            return $prefix.'-'.now(LocalTime::zone())->format('Ymd').'-'.str_pad((string) $number, 6, '0', STR_PAD_LEFT);
        });
    }

    private function check(bool $condition, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages(['operation' => __($message)]);
        }
    }

    private function reason(array $data): string
    {
        $reason = trim($data['reason'] ?? '');
        $this->check(strlen($reason) >= 3, 'A meaningful reason is required.');

        return $reason;
    }

    private function amount(mixed $value, bool $zero = false): int
    {
        $this->check(filter_var($value, FILTER_VALIDATE_INT) !== false && (int) $value >= ($zero ? 0 : 1) && (int) $value <= 100000000000, 'Enter a valid integer amount in minor units.');

        return (int) $value;
    }

    private function record(string $table, int $id): object
    {
        $record = DB::table($table)->find($id);
        abort_unless($record, 404);

        return $record;
    }

    private function audit(string $action, string $table, int $id, ?string $reason = null, mixed $before = null, mixed $after = null): void
    {
        DB::table('audit_events')->insert(['actor_id' => $this->actor->id, 'action' => $action, 'entity_type' => $table, 'entity_id' => $id, 'reason' => $reason, 'before_json' => $before === null ? null : json_encode($before), 'after_json' => $after === null ? null : json_encode($after), 'posted_at' => self::now()]);
    }

    private function issued(int $id): object
    {
        $o = $this->record('orders', $id);
        $this->check($o->lifecycle === 'issued', 'The order must be issued and open.');

        return $o;
    }

    private function session(): object
    {
        $s = DB::table('cash_sessions')->where('cashier_id', $this->actor->id)->whereNull('closed_at')->first();
        $this->check((bool) $s, 'Open your own cash session before posting cash.');

        return $s;
    }

    private function activeEmployee(int $id): object
    {
        $e = $this->record('employees', $id);
        $this->check((bool) $e->active, 'The employee is inactive.');

        return $e;
    }

    public function service(array $data, ?int $id = null): int
    {
        Access::require($this->actor, 'catalog');
        validator($data, ['code' => 'required|string|max:40', 'name' => 'required|string|max:160', 'price' => 'required|integer|min:0|max:100000000000', 'policy' => 'required|in:before,after,deposit,flexible', 'duration' => 'nullable|integer|min:0', 'active' => 'required|boolean', 'deposit_kind' => 'in:fixed,percent', 'deposit_value' => 'integer|min:0'])->validate();

        return WriteTransaction::run(function () use ($data, $id) {
            $this->check(! DB::table('services')->where('code', $data['code'])->when($id, fn ($q) => $q->where('id', '!=', $id))->exists(), 'Service code already exists.');
            $kind = $data['deposit_kind'] ?? 'fixed';
            $value = (int) ($data['deposit_value'] ?? 0);
            $this->check($kind !== 'percent' || $value <= 10000, 'Percentage must be between 0 and 10000 basis points.');
            $this->check($kind !== 'fixed' || $value <= (int) $data['price'], 'Fixed deposit cannot exceed price.');
            $row = array_intersect_key($data, array_flip(['code', 'name', 'category', 'price', 'duration', 'policy', 'active'])) + ['deposit_kind' => $kind, 'deposit_value' => $value];
            $before = $id ? $this->record('services', $id) : null;
            if ($id) {
                DB::table('services')->where('id', $id)->update($row);
            } else {
                $id = DB::table('services')->insertGetId($row);
            }
            $this->audit('catalog.saved', 'services', $id, null, $before, $row);

            return $id;
        });
    }

    public function customer(array $data): int
    {
        Access::require($this->actor, 'orders');
        validator($data, ['name' => 'required|string|max:160', 'contact' => 'required|string|max:160', 'notes' => 'nullable|string|max:2000'])->validate();

        return WriteTransaction::run(function () use ($data) {
            $id = DB::table('customers')->insertGetId(array_intersect_key($data, array_flip(['name', 'contact', 'notes'])));
            $this->audit('customer.created', 'customers', $id);

            return $id;
        });
    }

    private function insertLine(object $order, array $input): int
    {
        $service = $this->record('services', (int) $input['service_id']);
        $this->check((bool) $service->active, 'Retired services cannot be added to an order.');
        $quoted = isset($input['quoted']) ? $this->amount($input['quoted'], true) : $service->price;
        if ($quoted !== $service->price || $quoted === 0) {
            Access::require($this->actor, 'approve');
            $this->reason($input);
        }
        $employeeId = ! empty($input['employee_id']) ? (int) $input['employee_id'] : null;
        if ($employeeId) {
            $this->activeEmployee($employeeId);
        }
        $id = DB::table('order_lines')->insertGetId(['order_id' => $order->id, 'service_id' => $service->id, 'sequence' => 1 + (int) DB::table('order_lines')->where('order_id', $order->id)->max('sequence'), 'code' => $service->code, 'name' => $service->name, 'quoted' => $quoted, 'duration' => $service->duration, 'employee_id' => $employeeId, 'issued_at' => $order->lifecycle === 'issued' ? self::now() : null]);
        if ($quoted !== $service->price || $quoted === 0) {
            $this->audit('price.override', 'order_lines', $id, $input['reason'], ['catalog' => $service->price], ['quoted' => $quoted]);
        }

        return $id;
    }

    public function draft(array $data): int
    {
        Access::require($this->actor, 'orders');
        validator($data, ['customer_id' => 'nullable|integer|exists:customers,id', 'lines' => 'required|array|min:1|max:100', 'lines.*.service_id' => 'required|integer|exists:services,id', 'notes' => 'nullable|string|max:2000'])->validate();

        return WriteTransaction::run(function () use ($data) {
            $id = DB::table('orders')->insertGetId(['reference' => self::reference('ORD'), 'customer_id' => $data['customer_id'] ?? null, 'created_by' => $this->actor->id, 'created_at' => self::now(), 'notes' => $data['notes'] ?? null]);
            foreach ($data['lines'] as $line) {
                $this->insertLine($this->record('orders', $id), $line);
            }
            $this->audit('order.drafted', 'orders', $id);

            return $id;
        });
    }

    public function editDraft(int $id, array $data): int
    {
        Access::require($this->actor, 'orders');
        validator($data, ['customer_id' => 'nullable|integer|exists:customers,id', 'lines' => 'required|array|min:1|max:100', 'lines.*.service_id' => 'required|integer|exists:services,id'])->validate();

        return WriteTransaction::run(function () use ($id, $data) {
            $order = $this->record('orders', $id);
            $this->check($order->lifecycle === 'draft', 'Only drafts can be edited.');
            DB::table('order_lines')->where('order_id', $id)->delete();
            DB::table('orders')->where('id', $id)->update(['customer_id' => $data['customer_id'] ?? null, 'notes' => $data['notes'] ?? null]);
            foreach ($data['lines'] as $line) {
                $this->insertLine($order, $line);
            }$this->audit('order.draft_edited', 'orders', $id);

            return $id;
        });
    }

    public function linkCustomer(int $id, array $data): int
    {
        Access::require($this->actor, 'approve');

        return WriteTransaction::run(function () use ($id, $data) {
            $order = $this->issued($id);
            $this->check($order->customer_id === null, 'This order already has a named customer.');
            $customer = $this->record('customers', (int) ($data['customer_id'] ?? 0));
            $this->check(trim($customer->name) !== '' && trim($customer->contact) !== '', 'Select a named, contactable customer.');
            $reason = $this->reason($data);
            DB::table('orders')->where('id', $id)->update(['customer_id' => $customer->id]);
            $this->audit('order.customer_linked', 'orders', $id, $reason);

            return $id;
        });
    }

    private function threshold(int $charge, string $kind, int $value): int
    {
        $this->check(in_array($kind, ['fixed', 'percent']), 'Choose a valid deposit kind.');
        $this->check($value >= 0 && ($kind !== 'percent' || $value <= 10000), 'Invalid deposit value.');
        $threshold = $kind === 'percent' ? intdiv($charge * $value + 9999, 10000) : $value;
        $this->check($threshold <= $charge, 'Deposit threshold exceeds order value.');

        return $threshold;
    }

    public function issue(int $id, array $data): int
    {
        Access::require($this->actor, 'orders');
        validator($data, ['policy' => 'required|in:before,after,deposit,flexible', 'finish_work' => 'sometimes|boolean', 'deposit_kind' => 'in:fixed,percent', 'deposit_value' => 'integer|min:0'])->validate();

        return WriteTransaction::run(function () use ($id, $data) {
            $o = $this->record('orders', $id);
            $this->check($o->lifecycle === 'draft', 'Only a draft can be issued.');
            $currency = DB::table('settings')->where('key', 'currency')->value('value');
            $this->check((bool) $currency, 'Complete organization and currency setup first.');
            $lines = DB::table('order_lines')->where('order_id', $id)->get();
            $this->check($lines->isNotEmpty(), 'Add a service line before issuing.');
            $this->check(! DB::table('order_lines as l')->join('services as s', 's.id', '=', 'l.service_id')->where('l.order_id', $id)->where('s.active', 0)->exists(), 'A draft contains a retired service.');
            if ($o->customer_id) {
                $c = $this->record('customers', $o->customer_id);
                $this->check(trim($c->name) !== '' && trim($c->contact) !== '', 'A named, contactable customer is required.');
            } else {
                $this->check(($data['policy'] === 'before' || ($data['policy'] === 'flexible' && ! empty($data['finish_work']))) && (isset($data['checkout']) || (int) $lines->sum('quoted') === 0), 'Anonymous orders require atomic full immediate checkout.');
            }
            $kind = $data['deposit_kind'] ?? 'fixed';
            $value = (int) ($data['deposit_value'] ?? 0);
            $threshold = $data['policy'] === 'deposit' ? $this->threshold((int) $lines->sum('quoted'), $kind, $value) : 0;
            DB::table('orders')->where('id', $id)->update(['lifecycle' => 'issued', 'policy' => $data['policy'], 'deposit_kind' => $kind, 'deposit_value' => $value, 'required_deposit' => $threshold, 'currency' => $currency, 'precision' => (int) DB::table('settings')->where('key', 'precision')->value('value'), 'revision' => 1, 'issued_at' => self::now()]);
            DB::table('order_lines')->where('order_id', $id)->update(['issued_at' => self::now()]);
            $this->audit('order.issued', 'orders', $id, null, null, ['policy' => $data['policy'], 'threshold' => $threshold]);
            if (! empty($data['finish_work'])) {
                foreach ($lines as $line) {
                    $this->work($line->id, 'start');
                    $this->work($line->id, 'complete');
                }
            }
            if (! $o->customer_id && (int) $lines->sum('quoted') > 0) {
                $checkout = $data['checkout'];
                $checkout['amount'] = (int) $lines->sum('quoted');
                $this->payment($id, $checkout);
            }

            return $id;
        });
    }

    public function revise(int $id, array $data): int
    {
        Access::require($this->actor, 'approve');

        return WriteTransaction::run(function () use ($id, $data) {
            $o = $this->issued($id);
            $reason = $this->reason($data);
            $this->check(! empty($data['customer_accepted']), 'Record customer acceptance of the revised order.');
            if (! empty($data['line'])) {
                $this->insertLine($o, $data['line']);
            }
            $policy = $data['policy'] ?? $o->policy;
            $this->check(in_array($policy, ['before', 'after', 'deposit', 'flexible']), 'Invalid policy.');
            $this->check($o->customer_id !== null || $policy === 'before', 'A named customer is required for deferred policy.');
            $this->check($o->customer_id !== null || Ledger::order($id)['due'] === 0, 'Link a named customer before adding unpaid services.');
            $kind = $data['deposit_kind'] ?? $o->deposit_kind;
            $value = (int) ($data['deposit_value'] ?? $o->deposit_value);
            $threshold = $policy === 'deposit' ? $this->threshold(Ledger::order($id)['charge'], $kind, $value) : 0;
            $row = ['policy' => $policy, 'deposit_kind' => $kind, 'deposit_value' => $value, 'required_deposit' => $threshold, 'revision' => $o->revision + 1];
            DB::table('orders')->where('id', $id)->update($row);
            DB::table('order_revisions')->insert(['order_id' => $id, 'revision' => $o->revision + 1, 'policy' => $policy, 'required_deposit' => $threshold, 'reason' => $reason, 'approved_by' => $this->actor->id, 'posted_at' => self::now()]);
            $this->audit('order.revised', 'orders', $id, $reason, $o, $row);

            return $id;
        });
    }

    public function assign(int $lineId, ?int $employeeId, string $reason): int
    {
        Access::require($this->actor, 'orders');

        return WriteTransaction::run(function () use ($lineId, $employeeId, $reason) {
            $line = $this->record('order_lines', $lineId);
            $this->issued($line->order_id);
            $this->check(in_array($line->state, ['pending', 'in_progress']), 'Final work cannot be reassigned.');
            if ($employeeId) {
                $this->activeEmployee($employeeId);
            }
            DB::table('order_lines')->where('id', $lineId)->update(['employee_id' => $employeeId]);
            $order = $this->record('orders', $line->order_id);
            $before = (array) $line;
            $before['employee_name'] = $line->employee_id ? DB::table('employees')->where('id', $line->employee_id)->value('name') : null;
            $this->audit('work.assigned', 'order_lines', $lineId, $reason, $before, [
                'employee_id' => $employeeId,
                'employee_name' => $employeeId ? DB::table('employees')->where('id', $employeeId)->value('name') : null,
                'assignment_context' => ['service_name' => $line->name, 'order_reference' => $order->reference, 'customer_name' => $order->customer_id ? DB::table('customers')->where('id', $order->customer_id)->value('name') : null],
            ]);

            return $lineId;
        });
    }

    public function work(int $lineId, string $action, array $data = []): int
    {
        Access::require($this->actor, 'work');

        return WriteTransaction::run(function () use ($lineId, $action, $data) {
            $line = $this->record('order_lines', $lineId);
            $o = $this->issued($line->order_id);
            $manager = Access::allows($this->actor, 'approve');
            if (! $manager) {
                $this->check($line->employee_id === Access::employee($this->actor)->id, 'Only the assigned employee may update this work.');
            }
            $this->check(in_array($action, ['start', 'complete']), 'Invalid work action.');
            if ($action === 'start') {
                $this->check($line->state === 'pending', 'Only pending work can start.');
                $t = Ledger::order($o->id);
                $missing = $o->policy === 'before' ? $t['due'] : ($o->policy === 'deposit' ? max(0, min($o->required_deposit, $t['charge']) - $t['retained']) : 0);
                if ($missing > 0) {
                    $this->check($manager && ! empty($data['override']), __('Start blocked: collect :amount more before work can start.', ['amount' => Money::decimal($missing, (int) $o->precision).' '.$o->currency]));
                    $this->audit('work.gate_override', 'order_lines', $lineId, $this->reason($data));
                }
                $row = ['state' => 'in_progress', 'started_at' => self::now()];
            } else {
                if ($manager && $line->state === 'pending') {
                    $this->work($lineId, 'start', $data);
                    $line = $this->record('order_lines', $lineId);
                } else {
                    $this->check($line->state === 'in_progress', 'Start work before completing it.');
                }
                $row = ['state' => 'completed', 'completed_at' => self::now(), 'completed_by' => $this->actor->id];
            }
            DB::table('order_lines')->where('id', $lineId)->update($row);
            $this->audit('work.'.$action, 'order_lines', $lineId, $data['reason'] ?? null, $line, $row);

            return $lineId;
        });
    }

    public function payment(int $orderId, array $data): int
    {
        Access::require($this->actor, 'orders');
        $amount = $this->amount($data['amount'] ?? null);
        $key = $data['request_key'] ?? '';
        $this->check(is_string($key) && strlen($key) >= 16 && strlen($key) <= 120, 'A unique request key is required.');

        $correctionId = ! empty($data['correction_id']) ? (int) $data['correction_id'] : null;

        return WriteTransaction::run(function () use ($orderId, $data, $amount, $key, $correctionId) {
            $existing = DB::table('payments')->where('request_key', $key)->first();
            if ($existing) {
                $this->check($existing->order_id === $orderId && $existing->actor_id === $this->actor->id && $existing->amount === $amount && $existing->method_id === (int) ($data['method_id'] ?? 0)
                    && $existing->external_reference === ($data['external_reference'] ?? null)
                    && $existing->correction_id === $correctionId
                    && ($existing->tendered === null || ($existing->tendered === $this->amount($data['tendered'] ?? $amount)
                        && (! isset($data['change']) || $existing->change === (int) $data['change']))),
                    'Request key already belongs to a different payment.');
                if (isset($data['allocations'])) {
                    $this->check(is_array($data['allocations']), 'Payment allocations are required.');
                    $submitted = array_map(fn (mixed $part): int => $this->amount($part), $data['allocations']);
                    $recorded = DB::table('payment_allocations')->where('payment_id', $existing->id)->pluck('amount', 'line_id')->all();
                    $this->check($submitted == $recorded, 'Request key already belongs to a different payment.');
                }

                return $existing->id;
            }
            $o = $this->issued($orderId);
            $t = Ledger::order($orderId);
            $this->check($o->policy !== 'after' || in_array($t['delivery'], ['completed', 'canceled']), 'After-payment policy blocks collection until all work completes.');
            $this->check($amount <= $t['due'], __('Payment exceeds the current balance due. Maximum: :limit.', ['limit' => Money::decimal($t['due'], $o->precision).' '.$o->currency]));
            $method = $this->record('payment_methods', (int) $data['method_id']);
            $this->check((bool) $method->active, 'Payment method is inactive.');
            $session = null;
            $tender = null;
            $change = null;
            if ($method->kind === 'cash') {
                Access::require($this->actor, 'cash');
                $session = $this->session();
                $tender = $this->amount($data['tendered'] ?? $amount);
                $this->check($tender >= $amount, 'Cash tender is below payment.');
                $change = $tender - $amount;
                if (isset($data['change'])) {
                    $this->check((int) $data['change'] === $change, 'Change does not match cash tender.');
                }
            } elseif ($method->reference_required) {
                $this->check(strlen(trim($data['external_reference'] ?? '')) >= 3, 'Record the external noncash reference.');
            }
            $allocations = $data['allocations'] ?? null;
            if ($allocations === null) {
                $left = $amount;
                $allocations = [];
                foreach ($t['lines'] as $line) {
                    $part = min($left, $line->due);
                    if ($part > 0 && $line->state !== 'canceled') {
                        $allocations[$line->id] = $part;
                        $left -= $part;
                    }
                }
            }
            $this->check(is_array($allocations) && count($allocations) > 0, 'Payment allocations are required.');
            $sum = 0;
            foreach ($allocations as $lineId => $part) {
                $part = $this->amount($part);
                $line = collect($t['lines'])->firstWhere('id', (int) $lineId);
                $this->check($line && $line->state !== 'canceled' && $part <= $line->due, 'Invalid line allocation or line balance exceeded.');
                $sum += $part;
            }
            $this->check($sum === $amount, 'Allocation sum must equal the receipt amount.');
            if ($correctionId) {
                $correction = $this->record('financial_corrections', $correctionId);
                $this->check($correction->order_id === $orderId && $correction->status === 'returned', 'Select a returned correction belonging to this order.');
            }
            $id = DB::table('payments')->insertGetId(['reference' => self::reference('RCPT'), 'order_id' => $orderId, 'method_id' => $method->id, 'amount' => $amount, 'tendered' => $tender, 'change' => $change, 'external_reference' => $data['external_reference'] ?? null, 'actor_id' => $this->actor->id, 'session_id' => $session?->id, 'posted_at' => self::now(), 'request_key' => $key, 'correction_id' => $correctionId, 'receipt_snapshot' => json_encode(['charge' => $t['charge'], 'credits' => $t['credits'], 'retained' => $t['retained'] + $amount, 'due' => $t['due'] - $amount, 'refund_due' => $t['refund_due']])]);
            if ($correctionId) {
                DB::table('financial_corrections')->where('id', $correctionId)->update(['status' => 'replaced']);
            }
            foreach ($allocations as $lineId => $part) {
                DB::table('payment_allocations')->insert(['payment_id' => $id, 'line_id' => (int) $lineId, 'amount' => (int) $part, 'delivery_state' => collect($t['lines'])->firstWhere('id', (int) $lineId)->state]);
            }
            if ($session) {
                $this->movementRow($session->id, 'payment', 1, $amount, ['payment_id' => $id]);
            }
            $this->audit('payment.posted', 'payments', $id, null, null, ['order_id' => $orderId, 'amount' => $amount, 'allocations' => $allocations]);

            return $id;
        });
    }

    public function credit(int $lineId, array $data, bool $cancel = false): int
    {
        Access::require($this->actor, 'approve');

        return WriteTransaction::run(function () use ($lineId, $data, $cancel) {
            $line = $this->record('order_lines', $lineId);
            $this->issued($line->order_id);
            $reason = $this->reason($data);
            $t = collect(Ledger::lines($line->order_id))->firstWhere('id', $lineId);
            if ($cancel) {
                $this->check(in_array($line->state, ['pending', 'in_progress']), 'Completed or canceled work cannot be canceled.');
            }
            $amount = $cancel ? $t->charge : $this->amount($data['amount'] ?? null);
            $this->check($amount <= $t->charge, 'Credit exceeds the remaining service charge.');
            if ($amount > 0) {
                DB::table('credits')->insert(['reference' => self::reference('CR'), 'line_id' => $lineId, 'amount' => $amount, 'kind' => $cancel ? 'cancellation' : 'service_credit', 'reason' => $reason, 'actor_id' => $this->actor->id, 'posted_at' => self::now()]);
            }
            if ($cancel) {
                DB::table('order_lines')->where('id', $lineId)->update(['state' => 'canceled', 'canceled_at' => self::now()]);
            }
            $this->audit($cancel ? 'line.canceled' : 'credit.posted', 'order_lines', $lineId, $reason, null, ['amount' => $amount]);

            return $lineId;
        });
    }

    public function requestRefund(int $orderId, array $data): int
    {
        Access::require($this->actor, 'orders');

        return WriteTransaction::run(function () use ($orderId, $data) {
            $order = $this->issued($orderId);
            $this->check($order->customer_id !== null, 'Link a named customer before requesting a refund.');
            $amount = $this->amount($data['amount'] ?? null);
            $reason = $this->reason($data);
            $purpose = $data['purpose'] ?? 'service_refund';
            $this->check(in_array($purpose, ['service_refund', 'payment_error_return']), 'Invalid refund purpose.');
            $method = $this->record('payment_methods', (int) $data['method_id']);
            $this->check((bool) $method->active, 'Refund method is inactive.');
            $allocations = $data['allocations'] ?? [];
            $this->check(is_array($allocations) && count($allocations) > 0, 'Select the original receipt allocations.');
            $sum = 0;
            foreach ($allocations as $allocationId => $part) {
                $a = $this->record('payment_allocations', (int) $allocationId);
                $line = $this->record('order_lines', $a->line_id);
                $this->check($line->order_id === $orderId, 'Original allocation belongs to another order.');
                $sum += $this->amount($part);
            }
            $this->check($sum === $amount, 'Refund allocations must sum to the requested amount.');
            $correctionId = null;
            if ($purpose === 'payment_error_return') {
                $first = $this->record('payment_allocations', (int) array_key_first($allocations));
                $correctionId = DB::table('financial_corrections')->insertGetId(['reference' => self::reference('COR'), 'order_id' => $orderId, 'payment_id' => $first->payment_id, 'reason' => $reason, 'kind' => 'payment_error_return', 'requested_by' => $this->actor->id, 'posted_at' => self::now()]);
            }
            $id = DB::table('refund_requests')->insertGetId(['reference' => self::reference('REQ'), 'order_id' => $orderId, 'purpose' => $purpose, 'method_id' => $method->id, 'amount' => $amount, 'reason' => $reason, 'requested_by' => $this->actor->id, 'created_at' => self::now(), 'correction_id' => $correctionId]);
            foreach ($allocations as $a => $part) {
                DB::table('refund_reservations')->insert(['request_id' => $id, 'allocation_id' => (int) $a, 'amount' => (int) $part]);
            }
            $this->audit('refund.requested', 'refund_requests', $id, $reason);

            return $id;
        });
    }

    private function refundCapacity(object $request): void
    {
        $byLine = [];
        foreach (DB::table('refund_reservations')->where('request_id', $request->id)->get() as $reservation) {
            $a = $this->record('payment_allocations', $reservation->allocation_id);
            $returned = (int) DB::table('refund_allocations')->where('allocation_id', $a->id)->sum('amount');
            $reserved = (int) DB::table('refund_reservations as r')->join('refund_requests as q', 'q.id', '=', 'r.request_id')->where('r.allocation_id', $a->id)->where('q.status', 'approved')->where('q.id', '!=', $request->id)->sum('r.amount');
            $this->check($reservation->amount <= $a->amount - $returned - $reserved, 'Refund exceeds available original receipt allocation.');
            $byLine[$a->line_id] = ($byLine[$a->line_id] ?? 0) + $reservation->amount;
        }
        foreach ($byLine as $lineId => $amount) {
            $line = collect(Ledger::lines($request->order_id))->firstWhere('id', $lineId);
            $other = (int) DB::table('refund_reservations as r')->join('refund_requests as q', 'q.id', '=', 'r.request_id')->join('payment_allocations as a', 'a.id', '=', 'r.allocation_id')->where('a.line_id', $lineId)->where('q.status', 'approved')->where('q.id', '!=', $request->id)->sum('r.amount');
            $cap = $request->purpose === 'service_refund' ? $line->refund_due : $line->retained;
            $this->check($amount <= $cap - $other, 'Refund exceeds the service refund obligation or retained funds.');
        }
    }

    public function reviewRefund(int $id, string $action, array $data = []): int
    {
        Access::require($this->actor, 'approve');

        return WriteTransaction::run(function () use ($id, $action, $data) {
            $r = $this->record('refund_requests', $id);
            $this->issued($r->order_id);
            $this->check(in_array($r->status, ['requested', 'approved']), 'Refund request is already final.');
            $this->check(in_array($action, ['approve', 'reject', 'cancel']), 'Invalid review action.');
            if ($action === 'approve') {
                $this->check($r->status === 'requested', 'Refund is already approved.');
                $this->refundCapacity($r);
            }
            $reason = $this->reason($data);
            DB::table('refund_requests')->where('id', $id)->update(['status' => ['approve' => 'approved', 'reject' => 'rejected', 'cancel' => 'canceled'][$action], 'approved_by' => $this->actor->id, 'approved_at' => self::now()]);
            if ($r->correction_id) {
                DB::table('financial_corrections')->where('id', $r->correction_id)->update(['status' => $action === 'approve' ? 'approved' : 'rejected', 'approved_by' => $this->actor->id]);
            }$this->audit('refund.'.$action, 'refund_requests', $id, $reason);

            return $id;
        });
    }

    public function disburse(int $id, array $data): int
    {
        Access::require($this->actor, 'orders');
        $key = $data['request_key'] ?? '';
        $this->check(is_string($key) && strlen($key) >= 16, 'A unique request key is required.');

        return WriteTransaction::run(function () use ($id, $data, $key) {
            $existing = DB::table('refunds')->where('request_key', $key)->first();
            if ($existing) {
                $this->check($existing->request_id === $id && $existing->actor_id === $this->actor->id, 'Request key belongs to another refund.');

                return $existing->id;
            }
            $r = $this->record('refund_requests', $id);
            $this->issued($r->order_id);
            $this->check($r->status === 'approved', 'Only an approved refund may be disbursed.');
            $this->refundCapacity($r);
            $method = $this->record('payment_methods', $r->method_id);
            $this->check((bool) $method->active, 'Refund method is inactive.');
            $session = null;
            if ($method->kind === 'cash') {
                Access::require($this->actor, 'cash');
                $session = $this->session();
                $this->check(Ledger::expected($session->id) >= $r->amount, 'Insufficient drawer funds for refund.');
            } elseif ($method->reference_required) {
                $this->check(strlen(trim($data['external_reference'] ?? '')) >= 3, 'Record external refund evidence.');
            }
            $totals = Ledger::order($r->order_id);
            $returnedByLine = DB::table('refund_reservations as r')->join('payment_allocations as a', 'a.id', '=', 'r.allocation_id')->where('r.request_id', $id)->selectRaw('a.line_id,SUM(r.amount) amount')->groupBy('a.line_id')->pluck('amount', 'line_id');
            $due = 0;
            $refundDue = 0;
            foreach ($totals['lines'] as $line) {
                $retained = $line->retained - (int) ($returnedByLine[$line->id] ?? 0);
                $due += max(0, $line->charge - $retained);
                $refundDue += max(0, $retained - $line->charge);
            }$snapshot = ['charge' => $totals['charge'], 'credits' => $totals['credits'], 'retained' => $totals['retained'] - $r->amount, 'due' => $due, 'refund_due' => $refundDue];
            $refund = DB::table('refunds')->insertGetId(['reference' => self::reference('REF'), 'request_id' => $id, 'method_id' => $method->id, 'amount' => $r->amount, 'actor_id' => $this->actor->id, 'session_id' => $session?->id, 'external_reference' => $data['external_reference'] ?? null, 'posted_at' => self::now(), 'request_key' => $key, 'receipt_snapshot' => json_encode($snapshot)]);
            foreach (DB::table('refund_reservations')->where('request_id', $id)->get() as $a) {
                DB::table('refund_allocations')->insert(['refund_id' => $refund, 'allocation_id' => $a->allocation_id, 'amount' => $a->amount]);
            }
            if ($session) {
                $this->movementRow($session->id, 'refund', -1, $r->amount, ['refund_id' => $refund]);
            }
            DB::table('refund_requests')->where('id', $id)->update(['status' => 'disbursed']);
            if ($r->correction_id) {
                DB::table('financial_corrections')->where('id', $r->correction_id)->update(['status' => 'returned']);
            }$this->audit('refund.disbursed', 'refunds', $refund, $r->reason);

            return $refund;
        });
    }

    public function closeOrder(int $id): int
    {
        Access::require($this->actor, 'orders');

        return WriteTransaction::run(function () use ($id) {
            $this->issued($id);
            $t = Ledger::order($id);
            $this->check(in_array($t['delivery'], ['completed', 'canceled']) && $t['due'] === 0 && $t['refund_due'] === 0, 'Finish all work and settle both balance and refund obligations before closing.');
            $this->check(! DB::table('refund_requests')->where('order_id', $id)->whereIn('status', ['requested', 'approved'])->exists(), 'Resolve pending refund requests before closing.');
            $this->check(! DB::table('financial_requests as r')->join('order_lines as l', 'l.id', '=', 'r.line_id')->where('l.order_id', $id)->where('r.status', 'requested')->exists(), 'Resolve financial requests before closing.');
            $this->check(! DB::table('financial_corrections')->where('order_id', $id)->whereIn('status', ['requested', 'approved'])->exists(), 'Resolve financial corrections before closing.');
            DB::table('orders')->where('id', $id)->update(['lifecycle' => 'closed', 'closed_at' => self::now()]);
            $this->audit('order.closed', 'orders', $id);

            return $id;
        });
    }

    public function reopen(int $id, array $data): int
    {
        Access::require($this->actor, 'approve');

        return WriteTransaction::run(function () use ($id, $data) {
            $o = $this->record('orders', $id);
            $this->check($o->lifecycle === 'closed', 'Only closed orders may reopen.');
            $reason = $this->reason($data);
            DB::table('orders')->where('id', $id)->update(['lifecycle' => 'issued', 'closed_at' => null]);
            $this->audit('order.reopened', 'orders', $id, $reason);

            return $id;
        });
    }

    public function openSession(array $data): int
    {
        Access::require($this->actor, 'cash');

        return WriteTransaction::run(function () use ($data) {
            $float = $this->amount($data['opening_float'] ?? null, true);
            $drawer = $this->record('drawers', (int) $data['drawer_id']);
            $this->check((bool) $drawer->active, 'Drawer is inactive.');
            $this->check(! DB::table('cash_sessions')->whereNull('closed_at')->where(fn ($q) => $q->where('drawer_id', $drawer->id)->orWhere('cashier_id', $this->actor->id))->exists(), 'This drawer or cashier already has an open session.');
            $id = DB::table('cash_sessions')->insertGetId(['reference' => self::reference('CS'), 'drawer_id' => $drawer->id, 'cashier_id' => $this->actor->id, 'opened_at' => self::now(), 'opening_float' => $float]);
            $this->audit('cash.opened', 'cash_sessions', $id);

            return $id;
        });
    }

    private function movementRow(int $sessionId, string $kind, int $direction, int $amount, array $extra = []): int
    {
        return DB::table('cash_movements')->insertGetId(['session_id' => $sessionId, 'kind' => $kind, 'direction' => $direction, 'amount' => $amount, 'actor_id' => $this->actor->id, 'posted_at' => self::now()] + $extra);
    }

    public function movement(int $sessionId, array $data): int
    {
        Access::require($this->actor, 'cash');

        return WriteTransaction::run(function () use ($sessionId, $data) {
            $key = $data['request_key'] ?? '';
            $this->check(is_string($key) && strlen($key) >= 16, 'A request key is required.');
            $existing = DB::table('cash_movements')->where('request_key', $key)->first();
            if ($existing) {
                $this->check($existing->actor_id === $this->actor->id && $existing->session_id === $sessionId && $existing->amount === $this->amount($data['amount'] ?? null) && $existing->kind === ($data['kind'] ?? ''), 'Request key already used.');

                return $existing->id;
            }$s = $this->record('cash_sessions', $sessionId);
            $this->check($s->closed_at === null && $s->cashier_id === $this->actor->id, 'Use your own open cash session.');
            $kind = $data['kind'] ?? '';
            $this->check(in_array($kind, ['paid_in', 'paid_out', 'safe_drop']), 'Invalid cash movement type.');
            if ($kind !== 'safe_drop') {
                Access::require($this->actor, 'approve');
            }$amount = $this->amount($data['amount'] ?? null);
            $reason = $this->reason($data);
            $this->check(strlen(trim($data['category'] ?? '')) > 0, 'A movement category is required.');
            $direction = $kind === 'paid_in' ? 1 : -1;
            if ($direction < 0) {
                $this->check(Ledger::expected($sessionId) >= $amount, 'Cash out exceeds available funds.');
            }
            $id = $this->movementRow($sessionId, $kind, $direction, $amount, ['category' => $data['category'], 'reason' => $reason, 'request_key' => $key]);
            $this->audit('cash.movement', 'cash_movements', $id, $reason);

            return $id;
        });
    }

    public function closeSession(int $id, array $data): int
    {
        Access::require($this->actor, 'cash');

        return WriteTransaction::run(function () use ($id, $data) {
            $s = $this->record('cash_sessions', $id);
            $this->check($s->closed_at === null, 'Session is already closed.');
            $forced = $s->cashier_id !== $this->actor->id;
            if ($forced) {
                Access::require($this->actor, 'approve');
            }$count = $this->amount($data['counted'] ?? null, true);
            $expected = Ledger::expected($id);
            $variance = $count - $expected;
            $reason = ($variance !== 0 || $forced) ? $this->reason($data) : ($data['reason'] ?? null);
            DB::table('cash_sessions')->where('id', $id)->update(['closed_at' => self::now(), 'counted' => $count, 'expected' => $expected, 'variance' => $variance, 'reason' => $reason, 'closed_by' => $this->actor->id, 'forced' => (int) $forced]);
            $this->audit('cash.closed', 'cash_sessions', $id, $reason, null, ['counted' => $count, 'expected' => $expected, 'variance' => $variance, 'forced' => $forced]);

            return $id;
        });
    }

    public function reviewSession(int $id, array $data): int
    {
        Access::require($this->actor, 'approve');

        return WriteTransaction::run(function () use ($id, $data) {
            $s = $this->record('cash_sessions', $id);
            $this->check($s->closed_at !== null, 'Close the session before reviewing.');
            $this->check(! DB::table('cash_reviews')->where('session_id', $id)->exists(), 'Session has already been reviewed.');
            $reason = $this->reason($data);
            DB::table('cash_reviews')->insert(['session_id' => $id, 'actor_id' => $this->actor->id, 'reason' => $reason, 'posted_at' => self::now()]);
            $this->audit('cash.reviewed', 'cash_sessions', $id, $reason);

            return $id;
        });
    }
}

<?php

namespace App\Domain;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

abstract class CommerceAction
{
    public function __construct(protected User $actor) {}

    protected function check(bool $condition, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages(['operation' => __($message)]);
        }
    }

    protected function record(string $table, int $id): object
    {
        $record = DB::table($table)->where('id', $id)->first();
        abort_if($record === null, 404);

        return $record;
    }

    protected function reason(array $data): string
    {
        $reason = trim($data['reason'] ?? '');
        $this->check(mb_strlen($reason) >= 3 && mb_strlen($reason) <= 2000, 'Explain the reason in at least three characters.');

        return $reason;
    }

    public static function quantity(string $value): int
    {
        $quantity = Money::parse($value, 3);
        if ($quantity < 1 || $quantity > 1000000000) {
            throw ValidationException::withMessages(['quantity' => __('Enter a positive quantity with up to three decimal places.')]);
        }

        return $quantity;
    }

    public static function proportional(int $amount, int $quantity, int $total): int
    {
        return intdiv($amount, $total) * $quantity + intdiv(($amount % $total) * $quantity + intdiv($total, 2), $total);
    }

    protected function atomic(string $action, array $data, callable $callback, ?int $id = null): int
    {
        validator($data, ['request_key' => 'required|uuid'])->validate();
        $key = $data['request_key'];
        unset($data['request_key']);
        $hash = hash('sha256', json_encode([$id, $data], JSON_THROW_ON_ERROR));

        return WriteTransaction::run(function () use ($action, $data, $callback, $key, $hash) {
            $existing = DB::table('commerce_requests')->where('request_key', $key)->first();
            if ($existing) {
                $this->check($existing->actor_id === $this->actor->id && $existing->action === $action && $existing->payload_hash === $hash, 'This request key was already used for different details. Refresh before starting another action.');

                return $existing->result_id;
            }
            $result = $callback($data);
            DB::table('commerce_requests')->insert(['request_key' => $key, 'actor_id' => $this->actor->id, 'action' => $action, 'payload_hash' => $hash, 'result_id' => $result, 'posted_at' => Operations::now()]);
            DB::table('audit_events')->insert(['actor_id' => $this->actor->id, 'action' => $action, 'entity_type' => 'commerce', 'entity_id' => $result, 'reason' => $data['reason'] ?? null, 'after_json' => json_encode($data), 'posted_at' => Operations::now()]);

            return $result;
        });
    }

    protected function prepareCashCheckout(array $checkout): void
    {
        if (! array_key_exists('opening_float', $checkout) || DB::table('payment_methods')->where('id', $checkout['method_id'] ?? null)->value('kind') !== 'cash') {
            return;
        }
        Access::require($this->actor, 'cash');
        if (DB::table('cash_sessions')->where('cashier_id', $this->actor->id)->whereNull('closed_at')->exists()) {
            return;
        }
        $drawers = DB::table('drawers')->where('active', 1)->pluck('id');
        $drawerId = $checkout['drawer_id'] ?? ($drawers->count() === 1 ? $drawers->first() : null);
        validator(['drawer_id' => $drawerId, 'opening_float' => $checkout['opening_float']], [
            'drawer_id' => 'required|integer',
            'opening_float' => 'required|integer|min:0|max:100000000000',
        ])->validate();
        (new Operations($this->actor))->openSession(['drawer_id' => $drawerId, 'opening_float' => $checkout['opening_float']]);
    }

    protected function currency(): array
    {
        $settings = DB::table('settings')->pluck('value', 'key');
        $this->check(! empty($settings['currency']), 'Complete organization and currency setup in Administration before issuing orders.');

        return ['currency' => $settings['currency'], 'precision' => (int) $settings['precision']];
    }
}

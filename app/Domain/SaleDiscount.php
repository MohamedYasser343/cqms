<?php

namespace App\Domain;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SaleDiscount
{
    /**
     * @param  list<int>  $amounts
     * @param  array{kind?:string|null,amount?:int|string|null,percent?:string|null}  $discount
     * @return array{subtotal:int,discount_kind:?string,discount_value:int,discount_amount:int,total:int,allocations:list<int>}
     */
    public static function calculate(array $amounts, array $discount = []): array
    {
        validator($discount, ['kind' => 'nullable|in:fixed,percent', 'amount' => 'nullable|integer|min:0|max:100000000000', 'percent' => 'nullable|string'])->validate();
        $subtotal = 0;
        foreach ($amounts as $amount) {
            self::check($amount >= 0 && $amount <= 100000000000 && $subtotal <= 100000000000 - $amount, 'The amount is too large.');
            $subtotal += $amount;
        }
        $kind = ($discount['kind'] ?? '') === '' ? null : $discount['kind'];
        $value = 0;
        $amount = 0;
        if ($kind === 'fixed') {
            validator($discount, ['amount' => 'required|integer|min:0|max:100000000000'])->validate();
            $value = (int) $discount['amount'];
            self::check($value <= $subtotal, 'The discount exceeds the sale total.');
            $amount = $value;
        } elseif ($kind === 'percent') {
            validator($discount, ['percent' => 'required|string'])->validate();
            $value = Money::parse($discount['percent'], 2);
            self::check($value <= 10000, 'The discount percentage must be between 0 and 100.');
            [$whole, $remainder] = self::ratio($subtotal, $value, 10000);
            $amount = $whole + ($remainder >= 5000 ? 1 : 0);
        }
        $allocations = [];
        $cumulative = 0;
        $allocated = 0;
        foreach ($amounts as $lineAmount) {
            $cumulative += $lineAmount;
            $share = $subtotal === 0 ? 0 : self::ratio($amount, $cumulative, $subtotal)[0];
            $allocations[] = $share - $allocated;
            $allocated = $share;
        }

        return ['subtotal' => $subtotal, 'discount_kind' => $kind, 'discount_value' => $value, 'discount_amount' => $amount, 'total' => $subtotal - $amount, 'allocations' => $allocations];
    }

    /**
     * @param  array{subtotal:int,discount_kind:?string,discount_value:int,discount_amount:int,total:int,allocations:list<int>}  $discount
     * @param  array{currency:string,precision:int}  $currency
     */
    public static function audit(User $actor, string $type, int $id, array $discount, array $currency): void
    {
        if ($discount['discount_kind'] === null) {
            return;
        }
        unset($discount['allocations']);
        DB::table('audit_events')->insert(['actor_id' => $actor->id, 'action' => 'discount.applied', 'entity_type' => $type, 'entity_id' => $id, 'after_json' => json_encode($discount + $currency, JSON_THROW_ON_ERROR), 'posted_at' => Operations::now()]);
    }

    /** @return array{int,int} */
    private static function ratio(int $amount, int $weight, int $total): array
    {
        $quotient = 0;
        $remainder = 0;
        foreach (str_split((string) $weight) as $digit) {
            $partial = $remainder * 10 + $amount * (int) $digit;
            $quotient = $quotient * 10 + intdiv($partial, $total);
            $remainder = $partial % $total;
        }

        return [$quotient, $remainder];
    }

    private static function check(bool $condition, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages(['discount' => __($message)]);
        }
    }
}

<?php

namespace App\Domain;

use Illuminate\Validation\ValidationException;

final class Money
{
    public static function parse(string $value, int $precision): int
    {
        $value = strtr(trim($value), ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9', '٫' => '.']);
        $pattern = $precision > 0 ? '/^\d+(?:\.\d{1,'.$precision.'})?$/' : '/^\d+$/';
        if (! preg_match($pattern, $value) || strlen(explode('.', $value)[0]) > 11) {
            throw ValidationException::withMessages(['amount' => __('Enter a valid amount with up to :digits decimal places.', ['digits' => $precision])]);
        }
        $parts = explode('.', $value);
        $minor = (int) $parts[0] * (10 ** $precision) + (int) str_pad($parts[1] ?? '', $precision, '0');
        if ($minor > 100000000000) {
            throw ValidationException::withMessages(['amount' => __('The amount is too large.')]);
        }

        return $minor;
    }

    public static function decimal(int $minor, int $precision): string
    {
        $scale = 10 ** $precision;

        return (string) intdiv($minor, $scale).($precision ? '.'.str_pad((string) ($minor % $scale), $precision, '0', STR_PAD_LEFT) : '');
    }

    public static function overpaymentMessage(int $maximum, int $precision, string $currency): string
    {
        return __('Payment exceeds the current balance due. Maximum: :limit.', ['limit' => self::decimal($maximum, $precision).' '.$currency]);
    }

    public static function decode(array $data, int $precision): array
    {
        $result = [];
        foreach ($data as $key => $value) {
            if (str_starts_with((string) $key, 'money__')) {
                $real = substr($key, 7);
                if ($value !== null && $value !== '') {
                    $result[$real] = self::parse((string) $value, $precision);
                }
            } else {
                $result[$key] = is_array($value) ? self::decode($value, $precision) : $value;
            }
        }

        return $result;
    }
}

<?php

namespace App\Domain;

use Carbon\CarbonImmutable;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class LocalTime
{
    public static function zone(): string
    {
        return DB::table('settings')->where('key', 'timezone')->value('value') ?? 'Africa/Cairo';
    }

    public static function utc(string $input, ?string $offset = null): string
    {
        $local = str_replace('T', ' ', trim($input));
        if (preg_match('/(Z|[+-]\d{2}:\d{2})$/', $local, $match)) {
            $offset = $match[1] === 'Z' ? '+00:00' : $match[1];
            $local = substr($local, 0, -strlen($match[1]));
        }
        if (strlen($local) === 16) {
            $local .= ':00';
        }
        $naive = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $local, new DateTimeZone('UTC'));
        if (! $naive || $naive->format('Y-m-d H:i:s') !== $local) {
            throw ValidationException::withMessages(['time' => __('Enter a valid local date and time.')]);
        }
        $zone = new DateTimeZone(self::zone());
        $transitions = $zone->getTransitions($naive->getTimestamp() - 172800, $naive->getTimestamp() + 172800);
        $candidates = [];
        foreach (array_unique(array_column($transitions, 'offset')) as $seconds) {
            $candidate = $naive->getTimestamp() - $seconds;
            $dt = (new DateTimeImmutable('@'.$candidate))->setTimezone($zone);
            if ($dt->format('Y-m-d H:i:s') === $local && ($offset === null || $dt->format('P') === $offset)) {
                $candidates[$candidate] = $dt;
            }
        }
        if (count($candidates) !== 1) {
            throw ValidationException::withMessages(['time' => __(count($candidates) === 0 ? 'This local time does not exist or the offset is invalid.' : 'This local time is ambiguous. Supply its UTC offset.')]);
        }

        return reset($candidates)->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    public static function dayStartUtc(string $date): string
    {
        // A report date starts at the first real instant of that calendar day, even if midnight is skipped.
        return (new DateTimeImmutable($date.' 00:00:00', new DateTimeZone(self::zone())))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    public static function display(?string $utc): string
    {
        if (! $utc) {
            return '—';
        }
        $attributes = request()->attributes;
        if (! $attributes->has('cqms.display-timezone')) {
            $attributes->set('cqms.display-timezone', self::zone());
        }

        return CarbonImmutable::parse($utc, 'UTC')->setTimezone($attributes->get('cqms.display-timezone'))->locale(app()->getLocale())->translatedFormat('d M Y H:i P');
    }
}

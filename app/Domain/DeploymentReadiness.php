<?php

namespace App\Domain;

use App\Models\User;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\DB;
use Throwable;

final class DeploymentReadiness
{
    /** @return array{technical_ready: bool, checks: array<string, bool>, manual_acceptance: list<string>} */
    public static function check(): array
    {
        $key = (string) config('app.key');
        $decodedKey = str_starts_with($key, 'base64:') ? base64_decode(substr($key, 7), true) : $key;
        $validKey = is_string($decodedKey) && Encrypter::supported($decodedKey, (string) config('app.cipher'));
        $checks = [
            'production_configuration' => app()->environment('production') && ! config('app.debug') && $validKey && str_starts_with((string) config('app.url'), 'https://') && config('session.secure') === true,
            'sqlite_configuration' => false,
            'database_integrity' => false,
            'migrations_current' => false,
            'installation_complete' => false,
            'stock_reconciled' => false,
            'cash_reconciled' => false,
            'recent_backup' => false,
            'verified_restore' => false,
        ];
        try {
            $checks['sqlite_configuration'] = DB::connection()->getDriverName() === 'sqlite' && is_file(config('database.connections.sqlite.database')) && strtolower(DB::selectOne('PRAGMA journal_mode')->journal_mode) === 'wal' && (int) DB::selectOne('PRAGMA foreign_keys')->foreign_keys === 1;
            $checks['database_integrity'] = DB::selectOne('PRAGMA integrity_check')->integrity_check === 'ok' && count(DB::select('PRAGMA foreign_key_check')) === 0;
            $migrations = array_map(static fn (string $file): string => pathinfo($file, PATHINFO_FILENAME), glob(database_path('migrations/*.php')));
            $checks['migrations_current'] = array_diff($migrations, DB::table('migrations')->pluck('migration')->all()) === [];
            $settings = DB::table('settings')->pluck('value', 'key');
            $checks['installation_complete'] = filled($settings['organization'] ?? null) && preg_match('/^[A-Z]{3}$/', $settings['currency'] ?? '') === 1 && in_array((string) ($settings['precision'] ?? ''), ['0', '1', '2', '3'], true) && in_array($settings['timezone'] ?? '', timezone_identifiers_list(), true) && User::where('active', true)->get()->contains(static fn (User $user): bool => in_array('admin', $user->roles ?? [], true));
            $checks['stock_reconciled'] = (int) DB::selectOne('SELECT COUNT(*) differences FROM stock_items i LEFT JOIN (SELECT item_id,SUM(quantity) quantity,SUM(value) value FROM stock_movements GROUP BY item_id) m ON m.item_id=i.id WHERE i.quantity!=COALESCE(m.quantity,0) OR i.stock_value!=COALESCE(m.value,0)')->differences === 0;
            $checks['cash_reconciled'] = (int) DB::selectOne('SELECT COUNT(*) differences FROM cash_sessions s LEFT JOIN (SELECT session_id,SUM(direction*amount) amount FROM cash_movements GROUP BY session_id) m ON m.session_id=s.id WHERE s.closed_at IS NOT NULL AND (s.expected!=s.opening_float+COALESCE(m.amount,0) OR s.variance!=s.counted-s.expected)')->differences === 0;
            $latest = DB::table('backup_runs')->orderByDesc('id')->first();
            $checks['recent_backup'] = $latest !== null && $latest->status === 'success' && $latest->finished_at >= now('UTC')->subHours(26)->format('Y-m-d H:i:s') && self::snapshotExists($latest);
            $verified = DB::table('backup_runs')->where('status', 'success')->whereNotNull('verified_at')->orderByDesc('verified_at')->first();
            $checks['verified_restore'] = $verified !== null && self::snapshotExists($verified);
        } catch (Throwable $exception) {
            report($exception);
        }

        return [
            'technical_ready' => ! in_array(false, $checks, true),
            'checks' => $checks,
            'manual_acceptance' => ['Owner and representative staff walkthrough', 'Physical printer calibration on installed devices', 'Full workload sizing on the production host'],
        ];
    }

    private static function snapshotExists(object $run): bool
    {
        return is_file($run->path ?? '') && is_string($run->checksum) && hash_equals($run->checksum, hash_file('sha256', $run->path));
    }
}

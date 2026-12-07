<?php

namespace App\Domain;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use SQLite3;

final class Recovery
{
    public static function backup(?string $directory = null): string
    {
        $directory = $directory ?? config('cqms.backup_directory');
        if (! is_dir($directory) && ! mkdir($directory, 0700, true)) {
            throw new RuntimeException('Cannot create backup directory.');
        }
        if (str_starts_with(realpath($directory).DIRECTORY_SEPARATOR, realpath(public_path()).DIRECTORY_SEPARATOR)) {
            throw new RuntimeException('Backups must be outside the public directory.');
        }
        $path = $directory.'/cqms-'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(4)).'.sqlite';
        $id = DB::table('backup_runs')->insertGetId(['started_at' => Operations::now(), 'status' => 'running']);
        try {
            $source = new SQLite3(config('database.connections.sqlite.database'), SQLITE3_OPEN_READONLY);
            $target = new SQLite3($path, SQLITE3_OPEN_READWRITE | SQLITE3_OPEN_CREATE);
            $source->busyTimeout(5000);
            if (! $source->backup($target)) {
                throw new RuntimeException('SQLite online backup failed.');
            }$target->close();
            $source->close();
            chmod($path, 0600);
            $check = new SQLite3($path, SQLITE3_OPEN_READONLY);
            if ($check->querySingle('PRAGMA integrity_check') !== 'ok') {
                throw new RuntimeException('Snapshot integrity check failed.');
            }$check->close();
            DB::table('backup_runs')->where('id', $id)->update(['finished_at' => Operations::now(), 'status' => 'success', 'path' => $path, 'size' => filesize($path), 'checksum' => hash_file('sha256', $path)]);
            self::manifest($path);
            self::retain($directory);

            return $path;
        } catch (\Throwable $e) {
            DB::table('backup_runs')->where('id', $id)->update(['finished_at' => Operations::now(), 'status' => 'failed', 'error' => 'Snapshot failed; consult host logs.']);
            throw $e;
        }
    }

    private static function manifest(string $path): void
    {
        // Only an inventory is included. Credentials and APP_KEY stay in restricted external custody.
        $inventory = ['created_at' => Operations::now(), 'checksum' => hash_file('sha256', $path), 'size' => filesize($path), 'timezone' => LocalTime::zone(), 'currency' => DB::table('settings')->where('key', 'currency')->value('value'), 'precision' => DB::table('settings')->where('key', 'precision')->value('value'), 'php' => PHP_VERSION, 'laravel' => app()->version(), 'storage' => 'No user uploads in this release. Local assets are versioned with the application.', 'separate_required_items' => ['APP_KEY in restricted secret storage', 'deployment .env inventory', 'exact application release and composer.lock']];
        if (file_put_contents($path.'.json', json_encode($inventory, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)) === false) {
            throw new RuntimeException('Cannot write snapshot inventory.');
        }
        chmod($path.'.json', 0600);
    }

    public static function retain(string $directory): void
    {
        $directory = realpath($directory);
        if (! $directory) {
            return;
        }
        $rows = DB::table('backup_runs')->where('status', 'success')->orderByDesc('started_at')->orderByDesc('id')->get()->filter(fn ($row) => is_file($row->path ?? '') && dirname(realpath($row->path)) === $directory && preg_match('/^cqms-\d{8}-\d{6}-[a-f0-9]{8}\.sqlite$/', basename($row->path)))->values();
        $keep = [];
        $days = [];
        $weeks = [];
        foreach ($rows as $row) {
            $day = substr($row->started_at, 0, 10);
            $week = (new \DateTimeImmutable($row->started_at.' UTC'))->format('o-W');
            if (! isset($days[$day]) && count($days) < max(1, config('cqms.backup_daily'))) {
                $days[$day] = true;
                $keep[$row->id] = true;
            }if (! isset($weeks[$week]) && count($weeks) < max(1, config('cqms.backup_weekly'))) {
                $weeks[$week] = true;
                $keep[$row->id] = true;
            }
        }
        $validated = $rows->first(fn ($row) => $row->verified_at !== null);
        if ($validated) {
            $keep[$validated->id] = true;
        }
        foreach ($rows as $row) {
            if (isset($keep[$row->id]) || realpath($row->path) === realpath(config('database.connections.sqlite.database'))) {
                continue;
            }if (unlink($row->path) && is_file($row->path.'.json')) {
                unlink($row->path.'.json');
            }
        }
    }

    public static function restore(string $snapshot, string $target): void
    {
        if (! is_file($snapshot) || file_exists($target) || is_link($target) || realpath($snapshot) === realpath(config('database.connections.sqlite.database'))) {
            throw new RuntimeException('Use an existing snapshot and a new isolated target; live overwrite is prohibited.');
        }
        $parent = realpath(dirname($target));
        if (! $parent || str_starts_with($parent.DIRECTORY_SEPARATOR, realpath(public_path()).DIRECTORY_SEPARATOR)) {
            throw new RuntimeException('Restore targets must be outside the public directory.');
        }
        $checksum = hash_file('sha256', $snapshot);
        try {
            $runs = DB::table('backup_runs')->where('status', 'success');
            $known = $runs->get()->first(fn (object $run): bool => realpath($run->path ?? '') === realpath($snapshot));
        } catch (QueryException) {
            $runs = null;
            $known = null;
        }
        $expected = $known?->checksum;
        if (is_file($snapshot.'.json')) {
            $manifest = json_decode(file_get_contents($snapshot.'.json'), true, 512, JSON_THROW_ON_ERROR);
            if (! is_string($manifest['checksum'] ?? null) || ! hash_equals($manifest['checksum'], $checksum)) {
                throw new RuntimeException('Snapshot checksum does not match its inventory.');
            }
        }
        if ($expected !== null && ! hash_equals($expected, $checksum)) {
            throw new RuntimeException('Snapshot checksum does not match its recorded backup.');
        }
        self::validateSnapshot($snapshot);
        $output = @fopen($target, 'xb');
        if ($output === false) {
            throw new RuntimeException('Cannot create a new isolated restore target.');
        }
        try {
            chmod($target, 0600);
            $input = fopen($snapshot, 'rb');
            if ($input === false) {
                throw new RuntimeException('Cannot read snapshot.');
            }
            try {
                if (stream_copy_to_stream($input, $output) === false) {
                    throw new RuntimeException('Cannot create isolated restore.');
                }
            } finally {
                fclose($input);
            }
            fflush($output);
            fclose($output);
            $output = null;
            if (! hash_equals($checksum, hash_file('sha256', $target))) {
                throw new RuntimeException('Restored snapshot checksum mismatch.');
            }
            self::validateSnapshot($target);
        } catch (\Throwable $exception) {
            if (is_resource($output)) {
                fclose($output);
            }
            unlink($target);
            throw $exception;
        }
        try {
            $runs?->where('checksum', $checksum)->update(['verified_at' => Operations::now()]);
        } catch (QueryException $exception) {
            report($exception);
        }
    }

    private static function validateSnapshot(string $path): void
    {
        $database = new SQLite3($path, SQLITE3_OPEN_READONLY);
        try {
            if ($database->querySingle('PRAGMA integrity_check') !== 'ok' || $database->querySingle('SELECT COUNT(*) FROM sqlite_master WHERE name="orders"') !== 1) {
                throw new RuntimeException('Snapshot is invalid.');
            }
            if ($database->query('PRAGMA foreign_key_check')->fetchArray(SQLITE3_ASSOC) !== false) {
                throw new RuntimeException('Snapshot contains foreign key violations.');
            }
            if ($database->querySingle("SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name='stock_items'") === 1) {
                $differences = $database->querySingle('SELECT COUNT(*) FROM stock_items i LEFT JOIN (SELECT item_id,SUM(quantity) quantity,SUM(value) value FROM stock_movements GROUP BY item_id) m ON m.item_id=i.id WHERE i.quantity!=COALESCE(m.quantity,0) OR i.stock_value!=COALESCE(m.value,0)');
                if ($differences !== 0) {
                    throw new RuntimeException('Snapshot stock balances do not reconcile.');
                }
            }
        } finally {
            $database->close();
        }
    }
}

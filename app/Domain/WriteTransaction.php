<?php

namespace App\Domain;

use Illuminate\Support\Facades\DB;
use Throwable;

final class WriteTransaction
{
    private static int $depth = 0;

    public static function run(callable $action): mixed
    {
        if (self::$depth > 0) {
            return $action();
        }
        $pdo = DB::connection()->getPdo();
        $pdo->exec('BEGIN IMMEDIATE');
        self::$depth++;
        try {
            $result = $action();
            $pdo->exec('COMMIT');

            return $result;
        } catch (Throwable $error) {
            $pdo->exec('ROLLBACK');
            throw $error;
        } finally {
            self::$depth--;
        }
    }
}

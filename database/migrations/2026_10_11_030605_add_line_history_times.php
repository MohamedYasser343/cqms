<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE order_lines ADD COLUMN issued_at TEXT');
        DB::statement('ALTER TABLE order_lines ADD COLUMN canceled_at TEXT');
        DB::statement('CREATE INDEX line_issue_time ON order_lines(order_id,issued_at)');
        DB::unprepared("CREATE TRIGGER line_history_time BEFORE UPDATE ON order_lines WHEN (OLD.issued_at IS NOT NULL AND NEW.issued_at IS NOT OLD.issued_at) OR (OLD.completed_at IS NOT NULL AND NEW.completed_at IS NOT OLD.completed_at) OR (OLD.canceled_at IS NOT NULL AND NEW.canceled_at IS NOT OLD.canceled_at) BEGIN SELECT RAISE(ABORT,'Delivery history times are immutable'); END");
    }

    public function down(): void {}
};

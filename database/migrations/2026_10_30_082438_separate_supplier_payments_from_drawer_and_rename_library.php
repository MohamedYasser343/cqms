<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared('DROP TRIGGER commerce_cash_link');
        DB::unprepared(<<<'SQL'
CREATE TRIGGER commerce_cash_link BEFORE INSERT ON commerce_settlements WHEN
(NEW.document_type='purchase' AND NEW.movement_id IS NOT NULL) OR
(NEW.document_type='sale' AND (((SELECT kind FROM payment_methods WHERE id=NEW.method_id)='cash')!=(NEW.movement_id IS NOT NULL) OR (NEW.movement_id IS NOT NULL AND NOT EXISTS(SELECT 1 FROM cash_movements m JOIN cash_sessions s ON s.id=m.session_id WHERE m.id=NEW.movement_id AND m.amount=NEW.amount AND m.direction=NEW.direction AND m.actor_id=NEW.actor_id AND s.cashier_id=NEW.actor_id AND s.closed_at IS NULL))))
BEGIN SELECT RAISE(ABORT,'Invalid commerce cash link'); END;
SQL);
        DB::table('settings')->where('key', 'organization')->whereIn('value', ['Cyber Queen', 'سايبر كوين', 'سايبركوين'])->update(['value' => 'مكتبة كوين']);
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER commerce_cash_link');
        DB::unprepared(<<<'SQL'
CREATE TRIGGER commerce_cash_link BEFORE INSERT ON commerce_settlements WHEN ((SELECT kind FROM payment_methods WHERE id=NEW.method_id)='cash')!=(NEW.movement_id IS NOT NULL) OR (NEW.movement_id IS NOT NULL AND NOT EXISTS(SELECT 1 FROM cash_movements m JOIN cash_sessions s ON s.id=m.session_id WHERE m.id=NEW.movement_id AND m.amount=NEW.amount AND m.direction=NEW.direction AND m.actor_id=NEW.actor_id AND s.cashier_id=NEW.actor_id AND s.closed_at IS NULL)) BEGIN SELECT RAISE(ABORT,'Invalid commerce cash link'); END;
SQL);
    }
};

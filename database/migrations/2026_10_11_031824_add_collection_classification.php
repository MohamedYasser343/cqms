<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared("ALTER TABLE payment_allocations ADD COLUMN delivery_state TEXT; CREATE TRIGGER method_kind_history BEFORE UPDATE ON payment_methods WHEN NEW.kind!=OLD.kind AND (EXISTS(SELECT 1 FROM payments WHERE method_id=OLD.id) OR EXISTS(SELECT 1 FROM refund_requests WHERE method_id=OLD.id)) BEGIN SELECT RAISE(ABORT,'Used payment method kind is immutable'); END;");
    }

    public function down(): void {}
};

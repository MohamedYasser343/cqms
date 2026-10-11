<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TRIGGER issued_identity_immutable BEFORE UPDATE ON orders WHEN OLD.issued_at IS NOT NULL AND (NEW.reference!=OLD.reference OR NEW.customer_id IS NOT OLD.customer_id OR NEW.currency IS NOT OLD.currency OR NEW.precision IS NOT OLD.precision OR NEW.issued_at IS NOT OLD.issued_at OR NEW.created_by!=OLD.created_by OR NEW.created_at!=OLD.created_at) BEGIN SELECT RAISE(ABORT,'Issued identity is immutable'); END;
CREATE TRIGGER final_line_state BEFORE UPDATE ON order_lines WHEN OLD.state IN ('completed','canceled') AND NEW.state!=OLD.state BEGIN SELECT RAISE(ABORT,'Final delivery state is immutable'); END;
CREATE TRIGGER allocation_ownership BEFORE INSERT ON payment_allocations WHEN (SELECT order_id FROM order_lines WHERE id=NEW.line_id)!=(SELECT order_id FROM payments WHERE id=NEW.payment_id) OR (SELECT state FROM order_lines WHERE id=NEW.line_id)='canceled' BEGIN SELECT RAISE(ABORT,'Invalid allocation ownership'); END;
CREATE TRIGGER payment_cash_link BEFORE INSERT ON payments WHEN ((SELECT kind FROM payment_methods WHERE id=NEW.method_id)='cash')!=(NEW.session_id IS NOT NULL) OR (NEW.session_id IS NOT NULL AND ((SELECT cashier_id FROM cash_sessions WHERE id=NEW.session_id)!=NEW.actor_id OR (SELECT closed_at FROM cash_sessions WHERE id=NEW.session_id) IS NOT NULL)) BEGIN SELECT RAISE(ABORT,'Invalid payment cash session'); END;
CREATE TRIGGER refund_cash_link BEFORE INSERT ON refunds WHEN ((SELECT kind FROM payment_methods WHERE id=NEW.method_id)='cash')!=(NEW.session_id IS NOT NULL) OR (NEW.session_id IS NOT NULL AND ((SELECT cashier_id FROM cash_sessions WHERE id=NEW.session_id)!=NEW.actor_id OR (SELECT closed_at FROM cash_sessions WHERE id=NEW.session_id) IS NOT NULL)) BEGIN SELECT RAISE(ABORT,'Invalid refund cash session'); END;
CREATE TRIGGER refund_reservation_final_update BEFORE UPDATE ON refund_reservations WHEN (SELECT status FROM refund_requests WHERE id=OLD.request_id)!='requested' BEGIN SELECT RAISE(ABORT,'Approved reservation is immutable'); END;
CREATE TRIGGER refund_reservation_final_delete BEFORE DELETE ON refund_reservations WHEN (SELECT status FROM refund_requests WHERE id=OLD.request_id)!='requested' BEGIN SELECT RAISE(ABORT,'Approved reservation is immutable'); END;
CREATE TRIGGER refund_request_final_update BEFORE UPDATE ON refund_requests WHEN OLD.status IN ('disbursed','rejected','canceled') OR NEW.order_id!=OLD.order_id OR NEW.amount!=OLD.amount OR NEW.method_id!=OLD.method_id OR NEW.purpose!=OLD.purpose BEGIN SELECT RAISE(ABORT,'Refund request history is immutable'); END;
CREATE TRIGGER refund_request_no_delete BEFORE DELETE ON refund_requests BEGIN SELECT RAISE(ABORT,'Refund request history is immutable'); END;
CREATE TRIGGER correction_final_update BEFORE UPDATE ON attendance_corrections WHEN OLD.status!='requested' OR NEW.requested_in!=OLD.requested_in OR NEW.requested_out!=OLD.requested_out OR NEW.reason!=OLD.reason OR NEW.interval_id!=OLD.interval_id BEGIN SELECT RAISE(ABORT,'Correction history is immutable'); END;
CREATE TRIGGER correction_no_delete BEFORE DELETE ON attendance_corrections BEGIN SELECT RAISE(ABORT,'Correction history is immutable'); END;
SQL);
    }

    public function down(): void
    {
        foreach (['issued_identity_immutable', 'final_line_state', 'allocation_ownership', 'payment_cash_link', 'refund_cash_link', 'refund_reservation_final_update', 'refund_reservation_final_delete', 'refund_request_final_update', 'refund_request_no_delete', 'correction_final_update', 'correction_no_delete'] as $trigger) {
            DB::statement("DROP TRIGGER IF EXISTS {$trigger}");
        }
    }
};

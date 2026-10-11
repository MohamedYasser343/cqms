<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE financial_requests (id INTEGER PRIMARY KEY, line_id INTEGER NOT NULL REFERENCES order_lines(id), kind TEXT NOT NULL CHECK(kind IN ('credit','cancel')), amount INTEGER CHECK(amount>0), reason TEXT NOT NULL, status TEXT NOT NULL DEFAULT 'requested' CHECK(status IN ('requested','approved','rejected')), requested_by INTEGER NOT NULL REFERENCES users(id), reviewed_by INTEGER REFERENCES users(id), reviewed_at TEXT, created_at TEXT NOT NULL);
CREATE TABLE financial_corrections (id INTEGER PRIMARY KEY, reference TEXT NOT NULL UNIQUE, order_id INTEGER NOT NULL REFERENCES orders(id), payment_id INTEGER REFERENCES payments(id), reason TEXT NOT NULL, status TEXT NOT NULL DEFAULT 'requested' CHECK(status IN ('requested','approved','noted','returned','replaced','rejected')), kind TEXT NOT NULL CHECK(kind IN ('note','payment_error_return')), requested_by INTEGER NOT NULL REFERENCES users(id), approved_by INTEGER REFERENCES users(id), posted_at TEXT NOT NULL);
ALTER TABLE payments ADD COLUMN correction_id INTEGER REFERENCES financial_corrections(id);
ALTER TABLE refund_requests ADD COLUMN correction_id INTEGER REFERENCES financial_corrections(id);
CREATE TRIGGER financial_request_history BEFORE UPDATE ON financial_requests WHEN OLD.status!='requested' OR NEW.line_id!=OLD.line_id OR NEW.kind!=OLD.kind OR NEW.amount IS NOT OLD.amount OR NEW.reason!=OLD.reason BEGIN SELECT RAISE(ABORT,'Financial request history is immutable'); END;
CREATE TRIGGER financial_request_no_delete BEFORE DELETE ON financial_requests BEGIN SELECT RAISE(ABORT,'Financial request history is immutable'); END;
CREATE TRIGGER correction_note_history BEFORE UPDATE ON financial_corrections WHEN NEW.order_id!=OLD.order_id OR NEW.payment_id IS NOT OLD.payment_id OR NEW.reason!=OLD.reason OR OLD.status IN ('noted','replaced','rejected') BEGIN SELECT RAISE(ABORT,'Financial correction history is immutable'); END;
CREATE TRIGGER correction_note_no_delete BEFORE DELETE ON financial_corrections BEGIN SELECT RAISE(ABORT,'Financial correction history is immutable'); END;
DROP TRIGGER issued_identity_immutable;
CREATE TRIGGER issued_identity_immutable BEFORE UPDATE ON orders WHEN OLD.issued_at IS NOT NULL AND (NEW.reference!=OLD.reference OR (OLD.customer_id IS NOT NULL AND NEW.customer_id IS NOT OLD.customer_id) OR NEW.currency IS NOT OLD.currency OR NEW.precision IS NOT OLD.precision OR NEW.issued_at IS NOT OLD.issued_at OR NEW.created_by!=OLD.created_by OR NEW.created_at!=OLD.created_at) BEGIN SELECT RAISE(ABORT,'Issued identity is immutable'); END;
SQL);
    }

    public function down(): void {}
};

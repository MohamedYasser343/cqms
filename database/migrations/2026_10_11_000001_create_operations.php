<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
ALTER TABLE users ADD COLUMN roles TEXT NOT NULL DEFAULT '["employee"]';
ALTER TABLE users ADD COLUMN active INTEGER NOT NULL DEFAULT 1 CHECK(active IN (0,1));
CREATE TABLE employees (id INTEGER PRIMARY KEY, user_id INTEGER NOT NULL UNIQUE REFERENCES users(id), code TEXT NOT NULL UNIQUE, name TEXT NOT NULL, active INTEGER NOT NULL DEFAULT 1);
CREATE TABLE settings (key TEXT PRIMARY KEY, value TEXT NOT NULL);
CREATE TABLE services (id INTEGER PRIMARY KEY, code TEXT NOT NULL UNIQUE, name TEXT NOT NULL, category TEXT, price INTEGER NOT NULL CHECK(price>=0), duration INTEGER CHECK(duration>=0), policy TEXT NOT NULL CHECK(policy IN ('before','after','deposit','flexible')), deposit_kind TEXT NOT NULL DEFAULT 'fixed' CHECK(deposit_kind IN ('fixed','percent')), deposit_value INTEGER NOT NULL DEFAULT 0 CHECK(deposit_value>=0), active INTEGER NOT NULL DEFAULT 1 CHECK(active IN (0,1)));
CREATE TABLE customers (id INTEGER PRIMARY KEY, name TEXT NOT NULL, contact TEXT NOT NULL, notes TEXT, active INTEGER NOT NULL DEFAULT 1);
CREATE TABLE orders (id INTEGER PRIMARY KEY, reference TEXT NOT NULL UNIQUE, customer_id INTEGER REFERENCES customers(id), lifecycle TEXT NOT NULL DEFAULT 'draft' CHECK(lifecycle IN ('draft','issued','closed','abandoned')), policy TEXT CHECK(policy IN ('before','after','deposit','flexible')), deposit_kind TEXT DEFAULT 'fixed', deposit_value INTEGER NOT NULL DEFAULT 0, required_deposit INTEGER NOT NULL DEFAULT 0 CHECK(required_deposit>=0), currency TEXT, precision INTEGER, revision INTEGER NOT NULL DEFAULT 0, created_by INTEGER NOT NULL REFERENCES users(id), created_at TEXT NOT NULL, issued_at TEXT, closed_at TEXT, notes TEXT);
CREATE TABLE order_lines (id INTEGER PRIMARY KEY, order_id INTEGER NOT NULL REFERENCES orders(id), service_id INTEGER NOT NULL REFERENCES services(id), sequence INTEGER NOT NULL, code TEXT NOT NULL, name TEXT NOT NULL, quoted INTEGER NOT NULL CHECK(quoted>=0), duration INTEGER, state TEXT NOT NULL DEFAULT 'pending' CHECK(state IN ('pending','in_progress','completed','canceled')), employee_id INTEGER REFERENCES employees(id), started_at TEXT, completed_at TEXT, completed_by INTEGER REFERENCES users(id), UNIQUE(order_id,sequence));
CREATE TABLE order_revisions (id INTEGER PRIMARY KEY, order_id INTEGER NOT NULL REFERENCES orders(id), revision INTEGER NOT NULL, policy TEXT NOT NULL, required_deposit INTEGER NOT NULL, reason TEXT NOT NULL, approved_by INTEGER NOT NULL REFERENCES users(id), posted_at TEXT NOT NULL, UNIQUE(order_id,revision));
CREATE TABLE credits (id INTEGER PRIMARY KEY, reference TEXT NOT NULL UNIQUE, line_id INTEGER NOT NULL REFERENCES order_lines(id), amount INTEGER NOT NULL CHECK(amount>0), kind TEXT NOT NULL, reason TEXT NOT NULL, actor_id INTEGER NOT NULL REFERENCES users(id), posted_at TEXT NOT NULL);
CREATE TABLE drawers (id INTEGER PRIMARY KEY, code TEXT NOT NULL UNIQUE, name TEXT NOT NULL, active INTEGER NOT NULL DEFAULT 1);
CREATE TABLE payment_methods (id INTEGER PRIMARY KEY, code TEXT NOT NULL UNIQUE, name TEXT NOT NULL, kind TEXT NOT NULL CHECK(kind IN ('cash','noncash')), reference_required INTEGER NOT NULL DEFAULT 0, active INTEGER NOT NULL DEFAULT 1);
CREATE TABLE cash_sessions (id INTEGER PRIMARY KEY, reference TEXT NOT NULL UNIQUE, drawer_id INTEGER NOT NULL REFERENCES drawers(id), cashier_id INTEGER NOT NULL REFERENCES users(id), opened_at TEXT NOT NULL, opening_float INTEGER NOT NULL CHECK(opening_float>=0), closed_at TEXT, counted INTEGER CHECK(counted>=0), expected INTEGER, variance INTEGER, reason TEXT, closed_by INTEGER REFERENCES users(id), forced INTEGER NOT NULL DEFAULT 0);
CREATE UNIQUE INDEX open_drawer ON cash_sessions(drawer_id) WHERE closed_at IS NULL;
CREATE UNIQUE INDEX open_cashier ON cash_sessions(cashier_id) WHERE closed_at IS NULL;
CREATE TABLE payments (id INTEGER PRIMARY KEY, reference TEXT NOT NULL UNIQUE, order_id INTEGER NOT NULL REFERENCES orders(id), method_id INTEGER NOT NULL REFERENCES payment_methods(id), amount INTEGER NOT NULL CHECK(amount>0), tendered INTEGER, change INTEGER, external_reference TEXT, actor_id INTEGER NOT NULL REFERENCES users(id), session_id INTEGER REFERENCES cash_sessions(id), posted_at TEXT NOT NULL, request_key TEXT NOT NULL UNIQUE, CHECK((session_id IS NULL AND tendered IS NULL AND change IS NULL) OR (session_id IS NOT NULL AND tendered>=amount AND change=tendered-amount)));
CREATE TABLE payment_allocations (id INTEGER PRIMARY KEY, payment_id INTEGER NOT NULL REFERENCES payments(id), line_id INTEGER NOT NULL REFERENCES order_lines(id), amount INTEGER NOT NULL CHECK(amount>0), UNIQUE(payment_id,line_id));
CREATE TABLE refund_requests (id INTEGER PRIMARY KEY, reference TEXT NOT NULL UNIQUE, order_id INTEGER NOT NULL REFERENCES orders(id), purpose TEXT NOT NULL CHECK(purpose IN ('service_refund','payment_error_return')), method_id INTEGER NOT NULL REFERENCES payment_methods(id), amount INTEGER NOT NULL CHECK(amount>0), reason TEXT NOT NULL, status TEXT NOT NULL DEFAULT 'requested' CHECK(status IN ('requested','approved','rejected','canceled','disbursed')), requested_by INTEGER NOT NULL REFERENCES users(id), approved_by INTEGER REFERENCES users(id), approved_at TEXT, created_at TEXT NOT NULL);
CREATE TABLE refund_reservations (id INTEGER PRIMARY KEY, request_id INTEGER NOT NULL REFERENCES refund_requests(id), allocation_id INTEGER NOT NULL REFERENCES payment_allocations(id), amount INTEGER NOT NULL CHECK(amount>0), UNIQUE(request_id,allocation_id));
CREATE TABLE refunds (id INTEGER PRIMARY KEY, reference TEXT NOT NULL UNIQUE, request_id INTEGER NOT NULL UNIQUE REFERENCES refund_requests(id), method_id INTEGER NOT NULL REFERENCES payment_methods(id), amount INTEGER NOT NULL CHECK(amount>0), actor_id INTEGER NOT NULL REFERENCES users(id), session_id INTEGER REFERENCES cash_sessions(id), external_reference TEXT, posted_at TEXT NOT NULL, request_key TEXT NOT NULL UNIQUE);
CREATE TABLE refund_allocations (id INTEGER PRIMARY KEY, refund_id INTEGER NOT NULL REFERENCES refunds(id), allocation_id INTEGER NOT NULL REFERENCES payment_allocations(id), amount INTEGER NOT NULL CHECK(amount>0), UNIQUE(refund_id,allocation_id));
CREATE TABLE cash_movements (id INTEGER PRIMARY KEY, session_id INTEGER NOT NULL REFERENCES cash_sessions(id), kind TEXT NOT NULL CHECK(kind IN ('payment','refund','paid_in','paid_out','safe_drop')), direction INTEGER NOT NULL CHECK(direction IN (-1,1)), amount INTEGER NOT NULL CHECK(amount>0), payment_id INTEGER UNIQUE REFERENCES payments(id), refund_id INTEGER UNIQUE REFERENCES refunds(id), category TEXT, reason TEXT, actor_id INTEGER NOT NULL REFERENCES users(id), posted_at TEXT NOT NULL, request_key TEXT UNIQUE);
CREATE TABLE cash_reviews (id INTEGER PRIMARY KEY, session_id INTEGER NOT NULL UNIQUE REFERENCES cash_sessions(id), actor_id INTEGER NOT NULL REFERENCES users(id), reason TEXT NOT NULL, posted_at TEXT NOT NULL);
CREATE TABLE shift_templates (id INTEGER PRIMARY KEY, name TEXT NOT NULL UNIQUE, start_time TEXT NOT NULL, end_time TEXT NOT NULL, overnight INTEGER NOT NULL DEFAULT 0, break_minutes INTEGER NOT NULL DEFAULT 0 CHECK(break_minutes>=0), active INTEGER NOT NULL DEFAULT 1);
CREATE TABLE schedule_entries (id INTEGER PRIMARY KEY, employee_id INTEGER NOT NULL REFERENCES employees(id), template_id INTEGER REFERENCES shift_templates(id), starts_at TEXT NOT NULL, ends_at TEXT NOT NULL CHECK(ends_at>starts_at), break_minutes INTEGER NOT NULL DEFAULT 0 CHECK(break_minutes>=0), status TEXT NOT NULL DEFAULT 'draft' CHECK(status IN ('draft','published','canceled')), reason TEXT NOT NULL, actor_id INTEGER NOT NULL REFERENCES users(id), published_at TEXT, fingerprint TEXT UNIQUE);
CREATE TABLE attendance_intervals (id INTEGER PRIMARY KEY, employee_id INTEGER NOT NULL REFERENCES employees(id), original_in TEXT NOT NULL, original_out TEXT, effective_in TEXT NOT NULL, effective_out TEXT, schedule_id INTEGER REFERENCES schedule_entries(id), flags TEXT NOT NULL DEFAULT '[]', in_key TEXT NOT NULL UNIQUE, out_key TEXT UNIQUE, CHECK(effective_out IS NULL OR effective_out>effective_in));
CREATE UNIQUE INDEX open_attendance ON attendance_intervals(employee_id) WHERE effective_out IS NULL;
CREATE TABLE attendance_corrections (id INTEGER PRIMARY KEY, interval_id INTEGER NOT NULL REFERENCES attendance_intervals(id), requested_in TEXT NOT NULL, requested_out TEXT NOT NULL CHECK(requested_out>requested_in), reason TEXT NOT NULL, status TEXT NOT NULL DEFAULT 'requested' CHECK(status IN ('requested','approved','rejected')), requested_by INTEGER NOT NULL REFERENCES users(id), reviewed_by INTEGER REFERENCES users(id), reviewed_at TEXT, previous_in TEXT, previous_out TEXT, created_at TEXT NOT NULL);
CREATE TABLE audit_events (id INTEGER PRIMARY KEY, actor_id INTEGER REFERENCES users(id), action TEXT NOT NULL, entity_type TEXT NOT NULL, entity_id INTEGER, reason TEXT, before_json TEXT, after_json TEXT, posted_at TEXT NOT NULL);
CREATE TABLE backup_runs (id INTEGER PRIMARY KEY, started_at TEXT NOT NULL, finished_at TEXT, status TEXT NOT NULL, path TEXT, checksum TEXT, size INTEGER, error TEXT, verified_at TEXT);
CREATE INDEX lines_order ON order_lines(order_id,state);
CREATE INDEX lines_employee ON order_lines(employee_id,state);
CREATE INDEX payment_order_time ON payments(order_id,posted_at);
CREATE INDEX allocation_line ON payment_allocations(line_id);
CREATE INDEX credit_line_time ON credits(line_id,posted_at);
CREATE INDEX movement_session ON cash_movements(session_id,posted_at);
CREATE INDEX schedule_employee ON schedule_entries(employee_id,starts_at,ends_at);
CREATE INDEX attendance_employee ON attendance_intervals(employee_id,effective_in);
CREATE INDEX audit_entity ON audit_events(entity_type,entity_id,posted_at);
CREATE TRIGGER closed_session_no_update BEFORE UPDATE ON cash_sessions WHEN OLD.closed_at IS NOT NULL BEGIN SELECT RAISE(ABORT,'Closed reconciliation is immutable'); END;
CREATE TRIGGER session_no_delete BEFORE DELETE ON cash_sessions BEGIN SELECT RAISE(ABORT,'Cash history is immutable'); END;
CREATE TRIGGER open_movement BEFORE INSERT ON cash_movements WHEN (SELECT closed_at FROM cash_sessions WHERE id=NEW.session_id) IS NOT NULL BEGIN SELECT RAISE(ABORT,'Cash session is closed'); END;
CREATE TRIGGER line_quote_immutable BEFORE UPDATE ON order_lines WHEN (SELECT lifecycle FROM orders WHERE id=OLD.order_id) != 'draft' AND (NEW.quoted!=OLD.quoted OR NEW.code!=OLD.code OR NEW.name!=OLD.name OR NEW.service_id!=OLD.service_id OR NEW.order_id!=OLD.order_id OR NEW.sequence!=OLD.sequence OR NEW.duration IS NOT OLD.duration) BEGIN SELECT RAISE(ABORT,'Issued snapshot is immutable'); END;
CREATE TRIGGER line_no_delete BEFORE DELETE ON order_lines WHEN (SELECT lifecycle FROM orders WHERE id=OLD.order_id)!='draft' BEGIN SELECT RAISE(ABORT,'Issued lines are immutable'); END;
CREATE TRIGGER order_no_delete BEFORE DELETE ON orders WHEN OLD.lifecycle!='draft' BEGIN SELECT RAISE(ABORT,'Issued orders are immutable'); END;
CREATE TRIGGER original_attendance_immutable BEFORE UPDATE ON attendance_intervals WHEN NEW.original_in!=OLD.original_in OR (OLD.original_out IS NOT NULL AND NEW.original_out IS NOT OLD.original_out) OR NEW.employee_id!=OLD.employee_id BEGIN SELECT RAISE(ABORT,'Original attendance is immutable'); END;
CREATE TRIGGER attendance_no_delete BEFORE DELETE ON attendance_intervals BEGIN SELECT RAISE(ABORT,'Attendance history is immutable'); END;
SQL);
        foreach (['payments', 'payment_allocations', 'refunds', 'refund_allocations', 'credits', 'cash_movements', 'cash_reviews', 'order_revisions', 'audit_events'] as $table) {
            foreach (['UPDATE', 'DELETE'] as $operation) {
                DB::unprepared("CREATE TRIGGER {$table}_no_{$operation} BEFORE {$operation} ON {$table} BEGIN SELECT RAISE(ABORT,'Posted history is immutable'); END");
            }
        }
    }

    public function down(): void
    {
        foreach (['backup_runs', 'audit_events', 'attendance_corrections', 'attendance_intervals', 'schedule_entries', 'shift_templates', 'cash_reviews', 'cash_movements', 'refund_allocations', 'refunds', 'refund_reservations', 'refund_requests', 'payment_allocations', 'payments', 'cash_sessions', 'payment_methods', 'drawers', 'credits', 'order_revisions', 'order_lines', 'orders', 'customers', 'services', 'settings', 'employees'] as $table) {
            DB::statement("DROP TABLE IF EXISTS {$table}");
        }
    }
};

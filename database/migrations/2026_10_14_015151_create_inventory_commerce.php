<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE stock_items (id INTEGER PRIMARY KEY, code TEXT NOT NULL UNIQUE, name TEXT NOT NULL, kind TEXT NOT NULL CHECK(kind IN ('retail','material','both')), unit TEXT NOT NULL, price INTEGER NOT NULL CHECK(price>=0), active INTEGER NOT NULL DEFAULT 1 CHECK(active IN (0,1)), quantity INTEGER NOT NULL DEFAULT 0 CHECK(quantity>=0), stock_value INTEGER NOT NULL DEFAULT 0 CHECK(stock_value>=0), CHECK(quantity>0 OR stock_value=0));
CREATE TABLE suppliers (id INTEGER PRIMARY KEY, name TEXT NOT NULL, contact TEXT NOT NULL, active INTEGER NOT NULL DEFAULT 1 CHECK(active IN (0,1)));
CREATE TABLE purchases (id INTEGER PRIMARY KEY, reference TEXT NOT NULL UNIQUE, supplier_id INTEGER NOT NULL REFERENCES suppliers(id), supplier_name TEXT NOT NULL, actor_id INTEGER NOT NULL REFERENCES users(id), posted_at TEXT NOT NULL, currency TEXT NOT NULL, precision INTEGER NOT NULL);
CREATE TABLE purchase_lines (id INTEGER PRIMARY KEY, purchase_id INTEGER NOT NULL REFERENCES purchases(id), item_id INTEGER NOT NULL REFERENCES stock_items(id), name TEXT NOT NULL, unit TEXT NOT NULL, quantity INTEGER NOT NULL CHECK(quantity>0), unit_price INTEGER NOT NULL CHECK(unit_price>=0), amount INTEGER NOT NULL CHECK(amount>=0));
CREATE TABLE purchase_receipts (id INTEGER PRIMARY KEY, purchase_id INTEGER NOT NULL REFERENCES purchases(id), line_id INTEGER NOT NULL REFERENCES purchase_lines(id), quantity INTEGER NOT NULL CHECK(quantity>0), amount INTEGER NOT NULL CHECK(amount>=0), actor_id INTEGER NOT NULL REFERENCES users(id), posted_at TEXT NOT NULL);
CREATE TABLE purchase_returns (id INTEGER PRIMARY KEY, purchase_id INTEGER NOT NULL REFERENCES purchases(id), line_id INTEGER NOT NULL REFERENCES purchase_lines(id), quantity INTEGER NOT NULL CHECK(quantity>0), amount INTEGER NOT NULL CHECK(amount>=0), reason TEXT NOT NULL, actor_id INTEGER NOT NULL REFERENCES users(id), posted_at TEXT NOT NULL);
CREATE TABLE product_sales (id INTEGER PRIMARY KEY, reference TEXT NOT NULL UNIQUE, customer_id INTEGER REFERENCES customers(id), customer_name TEXT NOT NULL, actor_id INTEGER NOT NULL REFERENCES users(id), posted_at TEXT NOT NULL, currency TEXT NOT NULL, precision INTEGER NOT NULL);
CREATE TABLE product_sale_lines (id INTEGER PRIMARY KEY, sale_id INTEGER NOT NULL REFERENCES product_sales(id), item_id INTEGER NOT NULL REFERENCES stock_items(id), name TEXT NOT NULL, unit TEXT NOT NULL, quantity INTEGER NOT NULL CHECK(quantity>0), unit_price INTEGER NOT NULL CHECK(unit_price>=0), amount INTEGER NOT NULL CHECK(amount>=0), cost INTEGER NOT NULL CHECK(cost>=0));
CREATE TABLE product_returns (id INTEGER PRIMARY KEY, sale_id INTEGER NOT NULL REFERENCES product_sales(id), line_id INTEGER NOT NULL REFERENCES product_sale_lines(id), quantity INTEGER NOT NULL CHECK(quantity>0), amount INTEGER NOT NULL CHECK(amount>=0), cost INTEGER NOT NULL CHECK(cost>=0), disposition TEXT NOT NULL CHECK(disposition IN ('restock','discard')), reason TEXT NOT NULL, actor_id INTEGER NOT NULL REFERENCES users(id), posted_at TEXT NOT NULL);
CREATE TABLE stock_movements (id INTEGER PRIMARY KEY, item_id INTEGER NOT NULL REFERENCES stock_items(id), quantity INTEGER NOT NULL CHECK(quantity!=0), value INTEGER NOT NULL CHECK((quantity>0 AND value>=0) OR (quantity<0 AND value<=0)), kind TEXT NOT NULL CHECK(kind IN ('adjustment','receipt','purchase_return','sale','product_return','consumption','waste','material_return')), source_type TEXT NOT NULL, source_id INTEGER, service_line_id INTEGER REFERENCES order_lines(id), origin_id INTEGER REFERENCES stock_movements(id), reason TEXT, actor_id INTEGER NOT NULL REFERENCES users(id), posted_at TEXT NOT NULL);
CREATE INDEX stock_movement_item_time ON stock_movements(item_id,posted_at);
CREATE TABLE commerce_settlements (id INTEGER PRIMARY KEY, reference TEXT NOT NULL UNIQUE, document_type TEXT NOT NULL CHECK(document_type IN ('sale','purchase')), document_id INTEGER NOT NULL, direction INTEGER NOT NULL CHECK(direction IN (-1,1)), amount INTEGER NOT NULL CHECK(amount>0), method_id INTEGER NOT NULL REFERENCES payment_methods(id), movement_id INTEGER UNIQUE REFERENCES cash_movements(id), original_id INTEGER REFERENCES commerce_settlements(id), tendered INTEGER, change INTEGER, external_reference TEXT, reason TEXT, actor_id INTEGER NOT NULL REFERENCES users(id), posted_at TEXT NOT NULL, snapshot TEXT NOT NULL);
CREATE INDEX commerce_document ON commerce_settlements(document_type,document_id);
CREATE TABLE commerce_requests (id INTEGER PRIMARY KEY, request_key TEXT NOT NULL UNIQUE, actor_id INTEGER NOT NULL REFERENCES users(id), action TEXT NOT NULL, payload_hash TEXT NOT NULL, result_id INTEGER NOT NULL, posted_at TEXT NOT NULL);
CREATE TRIGGER stock_initial_empty BEFORE INSERT ON stock_items WHEN NEW.quantity!=0 OR NEW.stock_value!=0 BEGIN SELECT RAISE(ABORT,'Initial stock must be recorded through movements'); END;
CREATE TRIGGER commerce_method_kind BEFORE UPDATE ON payment_methods WHEN NEW.kind!=OLD.kind AND (EXISTS(SELECT 1 FROM commerce_settlements WHERE method_id=OLD.id) OR EXISTS(SELECT 1 FROM payments WHERE method_id=OLD.id) OR EXISTS(SELECT 1 FROM refunds WHERE method_id=OLD.id)) BEGIN SELECT RAISE(ABORT,'Posted payment method kind is immutable'); END;
CREATE TRIGGER stock_balance_ledger BEFORE UPDATE ON stock_items WHEN NEW.quantity!=(SELECT COALESCE(SUM(quantity),0) FROM stock_movements WHERE item_id=OLD.id) OR NEW.stock_value!=(SELECT COALESCE(SUM(value),0) FROM stock_movements WHERE item_id=OLD.id) BEGIN SELECT RAISE(ABORT,'Stock balance must match its immutable ledger'); END;
CREATE TRIGGER stock_unit_immutable BEFORE UPDATE ON stock_items WHEN NEW.code!=OLD.code OR NEW.unit!=OLD.unit BEGIN SELECT RAISE(ABORT,'Stock code and unit are immutable'); END;
CREATE TRIGGER stock_item_no_delete BEFORE DELETE ON stock_items BEGIN SELECT RAISE(ABORT,'Stock history is immutable'); END;
CREATE TRIGGER stock_movement_apply AFTER INSERT ON stock_movements BEGIN UPDATE stock_items SET quantity=quantity+NEW.quantity, stock_value=stock_value+NEW.value WHERE id=NEW.item_id; END;
CREATE TRIGGER commerce_document_exists BEFORE INSERT ON commerce_settlements WHEN (NEW.document_type='sale' AND NOT EXISTS(SELECT 1 FROM product_sales WHERE id=NEW.document_id)) OR (NEW.document_type='purchase' AND NOT EXISTS(SELECT 1 FROM purchases WHERE id=NEW.document_id)) BEGIN SELECT RAISE(ABORT,'Missing commerce document'); END;
CREATE TRIGGER commerce_cash_link BEFORE INSERT ON commerce_settlements WHEN ((SELECT kind FROM payment_methods WHERE id=NEW.method_id)='cash')!=(NEW.movement_id IS NOT NULL) OR (NEW.movement_id IS NOT NULL AND NOT EXISTS(SELECT 1 FROM cash_movements m JOIN cash_sessions s ON s.id=m.session_id WHERE m.id=NEW.movement_id AND m.amount=NEW.amount AND m.direction=NEW.direction AND m.actor_id=NEW.actor_id AND s.cashier_id=NEW.actor_id AND s.closed_at IS NULL)) BEGIN SELECT RAISE(ABORT,'Invalid commerce cash link'); END;
SQL);
        foreach (['purchases', 'purchase_lines', 'purchase_receipts', 'purchase_returns', 'product_sales', 'product_sale_lines', 'product_returns', 'stock_movements', 'commerce_settlements', 'commerce_requests'] as $table) {
            foreach (['UPDATE', 'DELETE'] as $operation) {
                DB::unprepared("CREATE TRIGGER {$table}_no_{$operation} BEFORE {$operation} ON {$table} BEGIN SELECT RAISE(ABORT,'Commerce history is immutable'); END");
            }
        }
    }

    public function down(): void
    {
        DB::statement('DROP TRIGGER IF EXISTS commerce_method_kind');
        foreach (['commerce_requests', 'commerce_settlements', 'stock_movements', 'product_returns', 'product_sale_lines', 'product_sales', 'purchase_returns', 'purchase_receipts', 'purchase_lines', 'purchases', 'suppliers', 'stock_items'] as $table) {
            DB::statement("DROP TABLE IF EXISTS {$table}");
        }
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        foreach (['orders', 'product_sales'] as $table) {
            DB::statement("ALTER TABLE {$table} ADD COLUMN discount_kind TEXT CHECK(discount_kind IS NULL OR discount_kind IN ('fixed','percent'))");
            DB::statement("ALTER TABLE {$table} ADD COLUMN discount_value INTEGER NOT NULL DEFAULT 0 CHECK(discount_value>=0 AND discount_value<=100000000000)");
            DB::statement("ALTER TABLE {$table} ADD COLUMN discount_amount INTEGER NOT NULL DEFAULT 0 CHECK(discount_amount>=0 AND discount_amount<=100000000000)");
        }
        foreach (['order_lines', 'product_sale_lines'] as $table) {
            DB::statement("ALTER TABLE {$table} ADD COLUMN discount_amount INTEGER NOT NULL DEFAULT 0 CHECK(discount_amount>=0 AND discount_amount<=100000000000)");
        }
        DB::unprepared(<<<'SQL'
CREATE TRIGGER issued_discount_immutable BEFORE UPDATE ON orders WHEN (OLD.lifecycle!='draft' OR OLD.issued_at IS NOT NULL) AND (NEW.discount_kind IS NOT OLD.discount_kind OR NEW.discount_value!=OLD.discount_value OR NEW.discount_amount!=OLD.discount_amount) BEGIN SELECT RAISE(ABORT,'Issued discount is immutable'); END;
CREATE TRIGGER issued_line_discount_immutable BEFORE UPDATE ON order_lines WHEN (OLD.issued_at IS NOT NULL OR (SELECT lifecycle FROM orders WHERE id=OLD.order_id)!='draft') AND NEW.discount_amount!=OLD.discount_amount BEGIN SELECT RAISE(ABORT,'Issued line discount is immutable'); END;
SQL);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('DROP TRIGGER IF EXISTS issued_discount_immutable');
        DB::statement('DROP TRIGGER IF EXISTS issued_line_discount_immutable');
        foreach (['order_lines', 'product_sale_lines'] as $table) {
            DB::statement("ALTER TABLE {$table} DROP COLUMN discount_amount");
        }
        foreach (['orders', 'product_sales'] as $table) {
            foreach (['discount_kind', 'discount_value', 'discount_amount'] as $column) {
                DB::statement("ALTER TABLE {$table} DROP COLUMN {$column}");
            }
        }
    }
};

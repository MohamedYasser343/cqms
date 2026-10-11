<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE payments ADD COLUMN receipt_snapshot TEXT');
        DB::statement('ALTER TABLE refunds ADD COLUMN receipt_snapshot TEXT');
    }

    public function down(): void {}
};

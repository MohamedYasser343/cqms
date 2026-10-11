<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE TABLE reference_sequences (prefix TEXT PRIMARY KEY, value INTEGER NOT NULL CHECK(value>0))');
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS reference_sequences');
    }
};

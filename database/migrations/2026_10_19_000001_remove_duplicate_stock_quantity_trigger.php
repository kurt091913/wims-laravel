<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // StockService is the single source of truth for updating On Hand.
        // This trigger performed the same adjustment a second time.
        DB::unprepared('DROP TRIGGER IF EXISTS `trg_stock_after_insert`');
    }

    public function down(): void
    {
        // Do not restore a trigger that duplicates StockService updates.
    }
};

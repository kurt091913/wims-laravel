<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $columns = DB::getDriverName() === 'mysql'
            ? collect(DB::select('SHOW COLUMNS FROM `stock_transactions`'))->pluck('Field')
            : collect(Schema::getColumnListing('stock_transactions'));

        if (! $columns->contains('request_token')) {
            Schema::table('stock_transactions', function (Blueprint $table): void {
                $table->uuid('request_token')->nullable()->unique()->after('remarks');
            });
        }
    }

    public function down(): void
    {
        $columns = DB::getDriverName() === 'mysql'
            ? collect(DB::select('SHOW COLUMNS FROM `stock_transactions`'))->pluck('Field')
            : collect(Schema::getColumnListing('stock_transactions'));

        if ($columns->contains('request_token')) {
            Schema::table('stock_transactions', function (Blueprint $table): void {
                $table->dropUnique(['request_token']);
                $table->dropColumn('request_token');
            });
        }
    }
};

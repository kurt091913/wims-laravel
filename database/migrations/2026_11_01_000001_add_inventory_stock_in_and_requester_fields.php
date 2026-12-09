<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('stock_transactions')) {
            return;
        }

        $columns = $this->columns();
        if (! in_array('stocked_at', $columns, true)) {
            Schema::table('stock_transactions', function (Blueprint $table): void {
                $table->timestamp('stocked_at')->nullable();
            });
        }
        if (! in_array('requester_name', $columns, true)) {
            Schema::table('stock_transactions', function (Blueprint $table): void {
                $table->string('requester_name')->nullable();
            });
        }
        if (! in_array('requester_department', $columns, true)) {
            Schema::table('stock_transactions', function (Blueprint $table): void {
                $table->string('requester_department')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('stock_transactions')) {
            return;
        }

        $existing = $this->columns();
        $columns = array_values(array_filter(['stocked_at', 'requester_name', 'requester_department'], fn (string $column) => in_array($column, $existing, true)));
        if ($columns !== []) {
            Schema::table('stock_transactions', fn (Blueprint $table) => $table->dropColumn($columns));
        }
    }

    private function columns(): array
    {
        if (DB::getDriverName() === 'mysql') {
            return collect(DB::select('SHOW COLUMNS FROM `stock_transactions`'))->pluck('Field')->all();
        }

        return Schema::getColumnListing('stock_transactions');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('tbl_monthly_fee') || in_array('payment_method', $this->columns(), true)) return;

        Schema::table('tbl_monthly_fee', function (Blueprint $table): void {
            $table->string('payment_method', 10)->nullable();
        });
        DB::table('tbl_monthly_fee')->whereNotNull('gcash_reference')->update(['payment_method' => 'gcash']);
        DB::table('tbl_monthly_fee')->where('status', 'paid')->whereNull('payment_method')->update(['payment_method' => 'cash']);
    }

    public function down(): void
    {
        if (Schema::hasTable('tbl_monthly_fee') && in_array('payment_method', $this->columns(), true)) {
            Schema::table('tbl_monthly_fee', fn (Blueprint $table) => $table->dropColumn('payment_method'));
        }
    }

    private function columns(): array
    {
        if (DB::getDriverName() === 'mysql') {
            return collect(DB::select('SHOW COLUMNS FROM `tbl_monthly_fee`'))->pluck('Field')->all();
        }

        return Schema::getColumnListing('tbl_monthly_fee');
    }
};

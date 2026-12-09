<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('tbl_monthly_fee')) {
            return;
        }

        if (! in_array('category', $this->columns(), true)) {
            Schema::table('tbl_monthly_fee', function (Blueprint $table): void {
                $table->string('category', 40)->default('monthly_due');
            });
        }
        DB::table('tbl_monthly_fee')->whereNull('category')->update(['category' => 'monthly_due']);

        $legacyIndex = $this->indexFor(['user_id', 'billing_month']);
        if ($legacyIndex) {
            // MySQL may use the legacy composite unique key to enforce the
            // user foreign key, so provide a dedicated supporting index first.
            if (! $this->hasIndexFor(['user_id'])) {
                Schema::table('tbl_monthly_fee', fn (Blueprint $table) => $table->index('user_id', 'tbl_monthly_fee_user_id_index'));
            }
            Schema::table('tbl_monthly_fee', fn (Blueprint $table) => $table->dropUnique($legacyIndex));
        }
        if (! $this->indexFor(['user_id', 'billing_month', 'category'])) {
            Schema::table('tbl_monthly_fee', fn (Blueprint $table) => $table->unique(['user_id', 'billing_month', 'category']));
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('tbl_monthly_fee')) {
            return;
        }

        $categoryIndex = $this->indexFor(['user_id', 'billing_month', 'category']);
        if ($categoryIndex) {
            Schema::table('tbl_monthly_fee', fn (Blueprint $table) => $table->dropUnique($categoryIndex));
        }
        if (in_array('category', $this->columns(), true)) {
            Schema::table('tbl_monthly_fee', fn (Blueprint $table) => $table->dropColumn('category'));
        }
        if (! $this->indexFor(['user_id', 'billing_month'])) {
            Schema::table('tbl_monthly_fee', fn (Blueprint $table) => $table->unique(['user_id', 'billing_month']));
        }
    }

    private function columns(): array
    {
        if (DB::getDriverName() === 'mysql') {
            return collect(DB::select('SHOW COLUMNS FROM `tbl_monthly_fee`'))->pluck('Field')->all();
        }

        return Schema::getColumnListing('tbl_monthly_fee');
    }

    private function indexFor(array $columns): ?string
    {
        if (DB::getDriverName() === 'mysql') {
            return collect(DB::select('SHOW INDEX FROM `tbl_monthly_fee`'))
                ->where('Non_unique', 0)
                ->groupBy('Key_name')
                ->first(fn ($index) => $index->sortBy('Seq_in_index')->pluck('Column_name')->values()->all() === $columns)
                ?->first()->Key_name;
        }

        if (DB::getDriverName() === 'sqlite') {
            foreach (DB::select("PRAGMA index_list('tbl_monthly_fee')") as $index) {
                if (! $index->unique) continue;
                $indexedColumns = collect(DB::select("PRAGMA index_info('{$index->name}')"))->sortBy('seqno')->pluck('name')->values()->all();
                if ($indexedColumns === $columns) return $index->name;
            }
        }

        return null;
    }

    private function hasIndexFor(array $columns): bool
    {
        if (DB::getDriverName() === 'mysql') {
            return collect(DB::select('SHOW INDEX FROM `tbl_monthly_fee`'))
                ->groupBy('Key_name')
                ->contains(fn ($index) => $index->sortBy('Seq_in_index')->pluck('Column_name')->values()->all() === $columns);
        }

        if (DB::getDriverName() === 'sqlite') {
            foreach (DB::select("PRAGMA index_list('tbl_monthly_fee')") as $index) {
                $indexedColumns = collect(DB::select("PRAGMA index_info('{$index->name}')"))->sortBy('seqno')->pluck('name')->values()->all();
                if ($indexedColumns === $columns) return true;
            }
        }

        return false;
    }
};

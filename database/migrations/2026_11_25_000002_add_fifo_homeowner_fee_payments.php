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

        if (! in_array('paid_amount', $this->columns('tbl_monthly_fee'), true)) {
            Schema::table('tbl_monthly_fee', function (Blueprint $table): void {
                $table->decimal('paid_amount', 12, 2)->default(0)->after('amount');
            });
        }

        DB::table('tbl_monthly_fee')->where('status', 'paid')->where('paid_amount', 0)->update(['paid_amount' => DB::raw('amount')]);
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE `tbl_monthly_fee` MODIFY `status` ENUM('unpaid','partial','paid','overdue','waived') NOT NULL DEFAULT 'unpaid'");
        }

        $userIdType = DB::getDriverName() === 'mysql'
            ? strtolower(DB::selectOne("SHOW COLUMNS FROM `users` WHERE Field = 'id'")->Type)
            : 'bigint';

        if (! Schema::hasTable('homeowner_fee_payments')) {
            Schema::create('homeowner_fee_payments', function (Blueprint $table) use ($userIdType): void {
                $table->id();
                str_contains($userIdType, 'bigint') ? $table->unsignedBigInteger('user_id') : $table->unsignedInteger('user_id');
                $table->decimal('amount', 12, 2);
                $table->string('payment_method', 10);
                $table->string('reference', 64)->nullable()->unique();
                $table->date('payment_date');
                $table->string('status', 12)->default('pending');
                str_contains($userIdType, 'bigint') ? $table->unsignedBigInteger('submitted_by') : $table->unsignedInteger('submitted_by');
                str_contains($userIdType, 'bigint') ? $table->unsignedBigInteger('approved_by')->nullable() : $table->unsignedInteger('approved_by')->nullable();
                $table->timestamp('approved_at')->nullable();
                $table->timestamps();
                $table->foreign('user_id')->references('id')->on('users');
                $table->foreign('submitted_by')->references('id')->on('users');
                $table->foreign('approved_by')->references('id')->on('users');
                $table->index(['user_id', 'status']);
            });
        }

        if (! Schema::hasTable('homeowner_fee_payment_allocations')) {
            Schema::create('homeowner_fee_payment_allocations', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('payment_id')->constrained('homeowner_fee_payments')->cascadeOnDelete();
                $table->unsignedBigInteger('fee_id');
                $table->decimal('amount', 12, 2);
                $table->timestamps();
                $table->foreign('fee_id')->references('id')->on('tbl_monthly_fee');
                $table->unique(['payment_id', 'fee_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('homeowner_fee_payment_allocations');
        Schema::dropIfExists('homeowner_fee_payments');
    }

    private function columns(string $table): array
    {
        if (DB::getDriverName() === 'mysql') {
            return collect(DB::select("SHOW COLUMNS FROM `{$table}`"))->pluck('Field')->all();
        }

        return Schema::getColumnListing($table);
    }
};

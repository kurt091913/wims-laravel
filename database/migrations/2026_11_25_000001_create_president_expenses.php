<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('president_expenses')) {
            return;
        }

        $userIdType = DB::getDriverName() === 'mysql'
            ? strtolower(DB::selectOne("SHOW COLUMNS FROM `users` WHERE Field = 'id'")->Type)
            : 'bigint';

        Schema::create('president_expenses', function (Blueprint $table) use ($userIdType): void {
            $table->id();
            $table->string('purpose', 40);
            $table->string('other_purpose', 120)->nullable();
            $table->date('expense_date');
            $table->decimal('total_amount', 12, 2);
            str_contains($userIdType, 'bigint') ? $table->unsignedBigInteger('created_by') : $table->unsignedInteger('created_by');
            $table->foreign('created_by')->references('id')->on('users');
            $table->timestamps();
            $table->index(['expense_date', 'created_by']);
        });

        Schema::create('president_expense_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('expense_id')->constrained('president_expenses')->cascadeOnDelete();
            $table->string('description', 255);
            $table->decimal('amount', 12, 2);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('president_expense_lines');
        Schema::dropIfExists('president_expenses');
    }
};

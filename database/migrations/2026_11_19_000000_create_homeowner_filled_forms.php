<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('homeowner_filled_forms')) return;
        $userIdType = DB::getDriverName() === 'mysql' ? strtolower(DB::selectOne("SHOW COLUMNS FROM `users` WHERE Field = 'id'")->Type) : 'bigint';
        Schema::create('homeowner_filled_forms', function (Blueprint $table) use ($userIdType): void {
            $table->id();
            $table->unsignedBigInteger('form_request_id')->unique();
            str_contains($userIdType, 'bigint') ? $table->unsignedBigInteger('saved_by') : $table->unsignedInteger('saved_by');
            $table->string('form_type', 60);
            $table->longText('form_data');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->foreign('form_request_id')->references('id')->on('homeowner_form_requests')->cascadeOnDelete();
            $table->foreign('saved_by')->references('id')->on('users')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('homeowner_filled_forms');
    }
};

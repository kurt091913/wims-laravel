<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('parcel_delivery_logs')) {
            return;
        }

        $userIdType = DB::getDriverName() === 'mysql'
            ? strtolower(DB::selectOne("SHOW COLUMNS FROM `users` WHERE Field = 'id'")->Type)
            : 'bigint';

        Schema::create('parcel_delivery_logs', function (Blueprint $table) use ($userIdType): void {
            $table->id();
            str_contains($userIdType, 'bigint') ? $table->unsignedBigInteger('created_by') : $table->unsignedInteger('created_by');
            $table->string('control_no', 30)->nullable();
            $table->longText('parcels')->nullable();
            $table->longText('exceptions')->nullable();
            $table->text('exception_details')->nullable();
            $table->string('shift_date', 100)->nullable();
            $table->string('log_checked_by', 150)->nullable();
            $table->timestamps();
            $table->index(['control_no', 'created_at'], 'parcel_delivery_control_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('parcel_delivery_logs');
    }
};

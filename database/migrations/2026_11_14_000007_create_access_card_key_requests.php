<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('access_card_key_requests')) {
            return;
        }

        $userIdType = DB::getDriverName() === 'mysql'
            ? strtolower(DB::selectOne("SHOW COLUMNS FROM `users` WHERE Field = 'id'")->Type)
            : 'bigint';

        Schema::create('access_card_key_requests', function (Blueprint $table) use ($userIdType): void {
            $table->id();
            str_contains($userIdType, 'bigint') ? $table->unsignedBigInteger('created_by') : $table->unsignedInteger('created_by');
            $table->string('control_no', 30)->nullable();
            $table->string('requester_unit', 150);
            $table->string('contact_no', 50)->nullable();
            $table->longText('request_types');
            $table->text('reason_details')->nullable();
            $table->string('id_checked_by', 150)->nullable();
            $table->dateTime('checked_at')->nullable();
            $table->longText('credentials')->nullable();
            $table->string('deactivation_completed_by', 150)->nullable();
            $table->dateTime('deactivation_completed_at')->nullable();
            $table->dateTime('system_time')->nullable();
            $table->decimal('replacement_fee', 10, 2)->nullable();
            $table->string('reference_no', 100)->nullable();
            foreach (['requester', 'issuing_staff', 'approving_officer'] as $role) {
                $table->string($role.'_name', 150)->nullable();
                $table->string($role.'_signature', 150)->nullable();
                $table->dateTime($role.'_signed_at')->nullable();
            }
            $table->timestamps();
            $table->index(['control_no', 'requester_unit'], 'ack_control_requester_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('access_card_key_requests');
    }
};

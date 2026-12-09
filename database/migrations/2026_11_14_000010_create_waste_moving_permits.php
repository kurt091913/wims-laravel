<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('waste_moving_permits')) {
            return;
        }

        $userIdType = DB::getDriverName() === 'mysql'
            ? strtolower(DB::selectOne("SHOW COLUMNS FROM `users` WHERE Field = 'id'")->Type)
            : 'bigint';

        Schema::create('waste_moving_permits', function (Blueprint $table) use ($userIdType): void {
            $table->id();
            str_contains($userIdType, 'bigint') ? $table->unsignedBigInteger('created_by') : $table->unsignedInteger('created_by');
            $table->string('control_no', 30)->nullable();
            $table->string('requester_unit', 150);
            $table->string('contact_no', 50)->nullable();
            $table->longText('activities');
            $table->dateTime('requested_from')->nullable();
            $table->dateTime('requested_to')->nullable();
            $table->string('route_lift_requested', 200)->nullable();
            $table->text('items_quantity')->nullable();
            $table->string('hauler_company_plate', 300)->nullable();
            $table->longText('control_checks')->nullable();
            $table->decimal('deposit_fee', 10, 2)->nullable();
            $table->string('reference_receipt_no', 100)->nullable();
            $table->longText('pre_check_conditions')->nullable();
            $table->longText('post_check_conditions')->nullable();
            $table->string('damage_work_order_no', 100)->nullable();
            $table->string('closed_by', 150)->nullable();
            $table->dateTime('closed_at')->nullable();
            $table->text('remarks')->nullable();
            foreach (['applicant', 'pmo_security', 'custodian'] as $role) {
                $table->string($role.'_name', 150)->nullable();
                $table->string($role.'_signature', 150)->nullable();
                $table->dateTime($role.'_signed_at')->nullable();
            }
            $table->timestamps();
            $table->index(['control_no', 'requester_unit'], 'waste_moving_control_requester_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('waste_moving_permits');
    }
};

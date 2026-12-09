<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('violation_notices')) return;
        $userIdType = DB::getDriverName() === 'mysql' ? strtolower(DB::selectOne("SHOW COLUMNS FROM `users` WHERE Field = 'id'")->Type) : 'bigint';
        Schema::create('violation_notices', function (Blueprint $table) use ($userIdType): void {
            $table->id();
            str_contains($userIdType, 'bigint') ? $table->unsignedBigInteger('created_by') : $table->unsignedInteger('created_by');
            foreach (['control_no' => 30, 'notice_no' => 100, 'recipient_unit' => 150, 'issued_by' => 150, 'alleged_location' => 200] as $column => $length) $table->string($column, $length)->nullable();
            $table->dateTime('issued_at')->nullable();
            $table->text('rule_provision_reference')->nullable();
            $table->dateTime('alleged_at')->nullable();
            $table->longText('observed_facts')->nullable();
            $table->text('required_corrective_action')->nullable();
            $table->dateTime('compliance_deadline')->nullable();
            $table->dateTime('reinspection_date')->nullable();
            $table->text('enforcement_step_fee')->nullable();
            $table->longText('recipient_response')->nullable();
            $table->dateTime('response_received_at')->nullable();
            $table->string('compliance_status', 20)->nullable();
            $table->text('verification_closure_notes')->nullable();
            foreach (['issuing_officer', 'recipient_witness', 'reviewer'] as $role) {
                $table->string($role.'_name', 150)->nullable();
                $table->string($role.'_signature', 150)->nullable();
                $table->dateTime($role.'_signed_at')->nullable();
            }
            $table->timestamps();
            $table->index(['control_no', 'recipient_unit'], 'violation_control_recipient_idx');
        });
    }
    public function down(): void { Schema::dropIfExists('violation_notices'); }
};

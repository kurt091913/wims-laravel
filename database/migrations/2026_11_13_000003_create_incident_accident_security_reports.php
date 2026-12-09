<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('incident_accident_security_reports')) return;
        $type = DB::getDriverName() === 'mysql' ? strtolower(DB::selectOne("SHOW COLUMNS FROM `users` WHERE Field = 'id'")->Type) : 'bigint';
        Schema::create('incident_accident_security_reports', function (Blueprint $table) use ($type): void {
            $table->id(); str_contains($type, 'bigint') ? $table->unsignedBigInteger('created_by') : $table->unsignedInteger('created_by');
            $table->string('incident_no', 50)->nullable(); $table->dateTime('occurred_at'); $table->string('exact_location', 255); $table->string('reported_by', 150); $table->longText('incident_types'); $table->string('incident_type_other', 100)->nullable(); $table->text('persons_involved')->nullable(); $table->text('witnesses_contact')->nullable();
            $table->longText('immediate_responses')->nullable(); $table->dateTime('response_at')->nullable(); $table->string('responders', 255)->nullable(); $table->text('injury_damage_extent')->nullable(); $table->string('reference_no', 100)->nullable();
            $table->text('factual_narrative'); $table->text('corrective_action')->nullable(); $table->string('follow_up_owner', 150)->nullable(); $table->date('follow_up_due_date')->nullable(); $table->string('status', 20)->nullable();
            foreach (['reporting_person', 'supervisor', 'management_reviewer'] as $role) { $table->string("{$role}_name", 150)->nullable(); $table->string("{$role}_signature", 150)->nullable(); $table->date("{$role}_signed_at")->nullable(); }
            $table->timestamps(); $table->index(['occurred_at', 'status'], 'incident_report_date_status_idx'); $table->foreign('created_by')->references('id')->on('users')->cascadeOnDelete();
        });
    }
    public function down(): void { Schema::dropIfExists('incident_accident_security_reports'); }
};

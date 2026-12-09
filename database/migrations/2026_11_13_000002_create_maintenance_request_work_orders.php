<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('maintenance_request_work_orders')) return;
        $userIdType = DB::getDriverName() === 'mysql' ? strtolower(DB::selectOne("SHOW COLUMNS FROM `users` WHERE Field = 'id'")->Type) : 'bigint';
        $usesBigUserId = str_contains($userIdType, 'bigint');
        Schema::create('maintenance_request_work_orders', function (Blueprint $table) use ($usesBigUserId): void {
            $table->id();
            $usesBigUserId ? $table->unsignedBigInteger('created_by') : $table->unsignedInteger('created_by');
            $table->string('request_no', 50)->nullable(); $table->date('request_date'); $table->string('priority', 20);
            $table->string('requester_unit', 150); $table->string('contact_no', 50)->nullable(); $table->string('location_asset', 255);
            $table->longText('categories'); $table->string('category_other', 100)->nullable(); $table->dateTime('issue_first_observed_at')->nullable(); $table->string('access_availability', 255)->nullable(); $table->text('problem_description');
            $table->string('assigned_to_vendor', 150)->nullable(); $table->dateTime('target_at')->nullable(); $table->string('work_order_no', 50)->nullable(); $table->string('charge_classification', 30)->nullable(); $table->string('access_approval', 255)->nullable(); $table->string('parts_purchase_approval', 255)->nullable();
            $table->text('technician_completion')->nullable(); $table->dateTime('started_at')->nullable(); $table->dateTime('finished_at')->nullable(); $table->string('status', 20)->nullable(); $table->boolean('follow_up_required')->nullable(); $table->date('follow_up_date')->nullable();
            foreach (['technician', 'requester', 'pmo_verifier'] as $role) { $table->string("{$role}_name", 150)->nullable(); $table->string("{$role}_signature", 150)->nullable(); $table->date("{$role}_signed_at")->nullable(); }
            $table->timestamps(); $table->index(['request_date', 'priority'], 'mwo_request_priority_idx'); $table->foreign('created_by')->references('id')->on('users')->cascadeOnDelete();
        });
    }
    public function down(): void { Schema::dropIfExists('maintenance_request_work_orders'); }
};

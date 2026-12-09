<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('repair_work_permits')) return;

        $userIdType = DB::getDriverName() === 'mysql'
            ? strtolower(DB::selectOne("SHOW COLUMNS FROM `users` WHERE Field = 'id'")->Type)
            : 'bigint';
        $usesBigUserId = str_contains($userIdType, 'bigint');

        Schema::create('repair_work_permits', function (Blueprint $table) use ($usesBigUserId): void {
            $table->id();
            $usesBigUserId ? $table->unsignedBigInteger('created_by') : $table->unsignedInteger('created_by');
            $table->string('unit_tower', 80);
            $table->string('applicant_name', 150);
            $table->string('contractor_company', 150);
            $table->string('mobile_email', 150)->nullable();
            $table->date('proposed_start_on');
            $table->date('proposed_end_on');
            $table->string('working_hours_requested', 100);
            $table->longText('nature_of_work');
            $table->string('nature_of_work_other', 100)->nullable();
            $table->text('detailed_scope');
            $table->longText('documents_submitted')->nullable();
            $table->longText('site_conditions')->nullable();
            $table->date('permit_valid_from')->nullable();
            $table->date('permit_valid_to')->nullable();
            $table->string('permit_no', 50)->nullable();
            $table->decimal('deposit_fee', 12, 2)->nullable();
            $table->string('receipt_ref', 100)->nullable();
            $table->date('inspection_date')->nullable();
            $table->text('conditions_restrictions')->nullable();
            foreach (['applicant', 'engineer', 'approver'] as $role) {
                $table->string("{$role}_signatory_name", 150)->nullable();
                $table->string("{$role}_signature", 150)->nullable();
                $table->date("{$role}_signed_at")->nullable();
            }
            $table->timestamps();
            $table->index(['proposed_start_on', 'unit_tower'], 'repair_permit_start_unit_idx');
            $table->foreign('created_by')->references('id')->on('users')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('repair_work_permits');
    }
};

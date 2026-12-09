<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        if(Schema::hasTable('complaint_concern_feedbacks'))return;
        $type=DB::getDriverName()==='mysql'?strtolower(DB::selectOne("SHOW COLUMNS FROM `users` WHERE Field = 'id'")->Type):'bigint';
        Schema::create('complaint_concern_feedbacks',function(Blueprint $table)use($type):void{
            $table->id(); str_contains($type,'bigint')?$table->unsignedBigInteger('created_by'):$table->unsignedInteger('created_by');
            $table->string('complainant_name',150)->nullable();$table->string('unit_location',150)->nullable();$table->string('preferred_contact',150)->nullable();$table->dateTime('date_submitted');$table->longText('contact_methods')->nullable();$table->string('contact_method_other',100)->nullable();$table->boolean('confidentiality_requested')->nullable();
            $table->longText('categories');$table->string('category_other',100)->nullable();$table->string('concern_date_time_location',255)->nullable();$table->string('person_area_concerned',255)->nullable();$table->text('concern_description');
            $table->string('case_reference_no',100)->nullable();$table->string('received_by',150)->nullable();$table->dateTime('received_at')->nullable();$table->string('assigned_to',150)->nullable();$table->date('target_response_date')->nullable();$table->text('actions_taken')->nullable();$table->string('resolution_status',20)->nullable();$table->date('complainant_updated_at')->nullable();$table->date('closed_at')->nullable();
            foreach(['case_handler','reviewer'] as $role){$table->string("{$role}_name",150)->nullable();$table->string("{$role}_signature",150)->nullable();$table->date("{$role}_signed_at")->nullable();}
            $table->timestamps();$table->index(['date_submitted','resolution_status'],'complaint_feedback_date_status_idx');$table->foreign('created_by')->references('id')->on('users')->cascadeOnDelete();
        });
    }
    public function down():void{Schema::dropIfExists('complaint_concern_feedbacks');}
};

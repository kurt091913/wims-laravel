<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('pet_registration_undertakings')) {
            return;
        }

        $userIdType = DB::getDriverName() === 'mysql'
            ? strtolower(DB::selectOne("SHOW COLUMNS FROM `users` WHERE Field = 'id'")->Type)
            : 'bigint';

        Schema::create('pet_registration_undertakings', function (Blueprint $table) use ($userIdType): void {
            $table->id();
            str_contains($userIdType, 'bigint') ? $table->unsignedBigInteger('created_by') : $table->unsignedInteger('created_by');
            $table->string('registration_no', 30)->nullable();
            $table->string('unit_owner_name', 150);
            $table->string('contact_no', 50)->nullable();
            $table->string('pet_name', 150);
            $table->string('species_breed', 150);
            $table->string('color_features', 500)->nullable();
            $table->string('weight_size', 100)->nullable();
            $table->string('age_sex', 100)->nullable();
            $table->string('microchip_tag_no', 100)->nullable();
            $table->date('vaccination_record_date')->nullable();
            $table->string('veterinarian_clinic', 200)->nullable();
            $table->string('emergency_caretaker_phone', 200)->nullable();
            $table->longText('acknowledgements')->nullable();
            $table->string('status', 20)->nullable();
            $table->text('conditions_renewal_date')->nullable();
            foreach (['owner', 'reviewer'] as $role) {
                $table->string($role.'_name', 150)->nullable();
                $table->string($role.'_signature', 150)->nullable();
                $table->dateTime($role.'_signed_at')->nullable();
            }
            $table->timestamps();
            $table->index(['registration_no', 'unit_owner_name'], 'pet_reg_no_owner_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pet_registration_undertakings');
    }
};

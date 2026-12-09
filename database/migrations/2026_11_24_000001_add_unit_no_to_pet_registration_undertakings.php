<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasColumn('pet_registration_undertakings', 'unit_no')) {
            Schema::table('pet_registration_undertakings', function (Blueprint $table): void {
                $table->string('unit_no', 30)->nullable()->after('registration_no');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('pet_registration_undertakings', 'unit_no')) {
            Schema::table('pet_registration_undertakings', function (Blueprint $table): void {
                $table->dropColumn('unit_no');
            });
        }
    }
};

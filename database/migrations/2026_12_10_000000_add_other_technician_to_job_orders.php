<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (DB::getDriverName()==='mysql') {
            $columns=collect(DB::select('SHOW COLUMNS FROM job_orders'))->pluck('Field');
            if(!$columns->contains('other_technician'))DB::statement('ALTER TABLE job_orders ADD other_technician VARCHAR(100) NULL AFTER technician_type');
        } elseif (! Schema::hasColumn('job_orders','other_technician')) {
            Schema::table('job_orders',function(Blueprint $table){$table->string('other_technician',100)->nullable()->after('technician_type');});
        }
    }

    public function down(): void
    {
        if (DB::getDriverName()==='mysql') {
            $columns=collect(DB::select('SHOW COLUMNS FROM job_orders'))->pluck('Field');
            if($columns->contains('other_technician'))DB::statement('ALTER TABLE job_orders DROP COLUMN other_technician');
        } elseif (Schema::hasColumn('job_orders','other_technician')) {
            Schema::table('job_orders',function(Blueprint $table){$table->dropColumn('other_technician');});
        }
    }
};

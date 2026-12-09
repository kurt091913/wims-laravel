<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('user_access')) {
            DB::table('user_access')->whereIn('user_id', DB::table('users')->where('role', 'admin')->select('id'))
                ->update(['monthly_fee' => false, 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        // Access remains deliberately removed; rollback does not grant a financial module automatically.
    }
};

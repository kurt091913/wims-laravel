<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('user_access')) {
            return;
        }

        DB::table('user_access')
            ->whereIn('user_id', DB::table('users')->where('role', 'president')->select('id'))
            ->update(['dashboard' => true, 'updated_at' => now()]);
    }

    public function down(): void
    {
        // Dashboard access is a role policy and is intentionally retained.
    }
};

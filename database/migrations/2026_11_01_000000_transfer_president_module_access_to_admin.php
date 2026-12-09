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

        $modules = [
            'dashboard',
            'maintenance_complaints',
            'neighbourhood_complaint',
            'job_order',
            'inventory',
            'reports',
            'monthly_fee',
            'user_management',
            'announcements',
            'building_management',
        ];
        $columns = Schema::getColumnListing('user_access');
        $modules = array_values(array_intersect($modules, $columns));
        $updatedAt = in_array('updated_at', $columns, true) ? ['updated_at' => now()] : [];

        DB::table('user_access')->whereIn('user_id', DB::table('users')->where('role', 'admin')->select('id'))
            ->update(array_fill_keys($modules, true) + $updatedAt);

        $presidentAccess = array_fill_keys($modules, false);
        if (in_array('announcements', $modules, true)) {
            $presidentAccess['announcements'] = true;
        }
        DB::table('user_access')->whereIn('user_id', DB::table('users')->where('role', 'president')->select('id'))
            ->update($presidentAccess + $updatedAt);
    }

    public function down(): void
    {
        // Access is a policy decision; do not attempt to restore obsolete grants.
    }
};

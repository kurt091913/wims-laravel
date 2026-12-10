<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE complaints MODIFY status ENUM('submitted','under_review','approved','rejected','in_progress','completed','closed','cancelled','declined') NOT NULL DEFAULT 'submitted'");
            DB::statement("ALTER TABLE tbl_neigbor_complaint MODIFY status ENUM('submitted','under_review','resolved','completed','rejected','declined') NOT NULL DEFAULT 'submitted'");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::table('complaints')->where('status','declined')->update(['status'=>'cancelled']);
            DB::table('tbl_neigbor_complaint')->where('status','declined')->update(['status'=>'rejected']);
            DB::statement("ALTER TABLE complaints MODIFY status ENUM('submitted','under_review','approved','rejected','in_progress','completed','closed','cancelled') NOT NULL DEFAULT 'submitted'");
            DB::statement("ALTER TABLE tbl_neigbor_complaint MODIFY status ENUM('submitted','under_review','resolved','completed','rejected') NOT NULL DEFAULT 'submitted'");
        }
    }
};

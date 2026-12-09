<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The deployed WIMS database predates Laravel's bigint user keys.
        // A foreignId() here creates an unsigned BIGINT and causes MySQL to
        // reject the foreign key against the existing unsigned INT users.id.
        $userIdType = DB::getDriverName() === 'mysql'
            ? strtolower(DB::selectOne("SHOW COLUMNS FROM `users` WHERE Field = 'id'")->Type)
            : 'bigint';
        $usesBigUserId = str_contains($userIdType, 'bigint');

        if (! Schema::hasTable('module_notification_reads')) {
            Schema::create('module_notification_reads', function (Blueprint $table) use ($usesBigUserId): void {
                $table->id();
                $usesBigUserId ? $table->unsignedBigInteger('user_id') : $table->unsignedInteger('user_id');
                $table->string('module', 50);
                $table->timestamp('last_read_at');
                $table->timestamps();
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
                $table->unique(['user_id', 'module']);
            });
        }

        // Existing users have already had access to the current activity. Start
        // their badges clean so only activity created after this feature ships is new.
        $now = now();
        foreach (['announcements', 'lost_and_found'] as $module) {
            DB::table('module_notification_reads')->insertUsing(
                ['user_id', 'module', 'last_read_at', 'created_at', 'updated_at'],
                DB::table('users')->selectRaw(
                    'id as user_id, ? as module, ? as last_read_at, ? as created_at, ? as updated_at',
                    [$module, $now, $now, $now]
                )
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('module_notification_reads');
    }
};

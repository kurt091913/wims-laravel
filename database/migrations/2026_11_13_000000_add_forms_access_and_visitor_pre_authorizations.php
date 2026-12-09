<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('user_access') && ! $this->hasAccessColumn('forms')) {
            Schema::table('user_access', function (Blueprint $table): void {
                $table->boolean('forms')->default(false);
            });
        }

        if (Schema::hasTable('user_access')) {
            DB::table('user_access')->whereIn('user_id', DB::table('users')->where('role', 'admin')->select('id'))
                ->update(['forms' => true, 'updated_at' => now()]);
        }

        if (Schema::hasTable('visitor_pre_authorizations')) {
            $this->ensureVisitorIndex();
            $this->ensureVisitorForeignKey();
            return;
        }

        $userIdType = DB::getDriverName() === 'mysql'
            ? strtolower(DB::selectOne("SHOW COLUMNS FROM `users` WHERE Field = 'id'")->Type)
            : 'bigint';
        $usesBigUserId = str_contains($userIdType, 'bigint');

        Schema::create('visitor_pre_authorizations', function (Blueprint $table) use ($usesBigUserId): void {
            $table->id();
            $usesBigUserId ? $table->unsignedBigInteger('created_by') : $table->unsignedInteger('created_by');
            $table->dateTime('expected_arrival_at');
            $table->dateTime('expected_departure_at')->nullable();
            $table->string('visitor_full_name', 150);
            $table->unsignedTinyInteger('visitor_count');
            $table->string('unit_to_visit', 50);
            $table->string('resident_host', 150);
            $table->string('host_contact', 50)->nullable();
            $table->string('purpose_of_visit', 255);
            $table->string('vehicle_plate_no', 50)->nullable();
            $table->string('pre_authorized_by', 150);
            // Older MariaDB installations do not support a native JSON type.
            // The controller serializes the structured access-log rows as JSON.
            $table->longText('access_log')->nullable();
            $table->text('exception_reason')->nullable();
            $table->dateTime('supervisor_notified_at')->nullable();
            $table->text('action_taken')->nullable();
            $table->string('security_supervisor_name', 150)->nullable();
            $table->string('security_supervisor_signature', 150)->nullable();
            $table->dateTime('security_supervisor_signed_at')->nullable();
            $table->string('pmo_reviewer_name', 150)->nullable();
            $table->string('pmo_reviewer_signature', 150)->nullable();
            $table->dateTime('pmo_reviewed_at')->nullable();
            $table->timestamps();
            $table->foreign('created_by')->references('id')->on('users')->cascadeOnDelete();
            $table->index(['expected_arrival_at', 'unit_to_visit'], 'visitor_auth_arrival_unit_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('visitor_pre_authorizations');
        if (Schema::hasTable('user_access') && $this->hasAccessColumn('forms')) {
            Schema::table('user_access', fn (Blueprint $table) => $table->dropColumn('forms'));
        }
    }

    private function hasAccessColumn(string $column): bool
    {
        if (DB::getDriverName() === 'mysql') {
            return collect(DB::select('SHOW COLUMNS FROM `user_access`'))->contains(
                fn (object $definition) => $definition->Field === $column
            );
        }

        return Schema::hasColumn('user_access', $column);
    }

    private function ensureVisitorIndex(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        $exists = collect(DB::select('SHOW INDEX FROM `visitor_pre_authorizations`'))
            ->contains(fn (object $index) => $index->Key_name === 'visitor_auth_arrival_unit_idx');
        if (! $exists) {
            DB::statement('ALTER TABLE `visitor_pre_authorizations` ADD INDEX `visitor_auth_arrival_unit_idx` (`expected_arrival_at`, `unit_to_visit`)');
        }
    }

    private function ensureVisitorForeignKey(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        $exists = DB::table('information_schema.KEY_COLUMN_USAGE')
            ->where('TABLE_SCHEMA', DB::raw('DATABASE()'))
            ->where('TABLE_NAME', 'visitor_pre_authorizations')
            ->where('COLUMN_NAME', 'created_by')
            ->whereNotNull('REFERENCED_TABLE_NAME')
            ->exists();
        if (! $exists) {
            DB::statement('ALTER TABLE `visitor_pre_authorizations` ADD CONSTRAINT `visitor_auth_created_by_fk` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE CASCADE');
        }
    }
};

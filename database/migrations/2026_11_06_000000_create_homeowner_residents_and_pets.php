<?php

use App\Support\ModuleAccess;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $userIdType = DB::getDriverName() === 'mysql'
            ? strtolower(DB::selectOne("SHOW COLUMNS FROM `users` WHERE Field = 'id'")->Type)
            : 'bigint';
        $usesBigUserId = str_contains($userIdType, 'bigint');
        $addHomeownerForeignKey = static function (Blueprint $table): void {
            $table->foreign('homeowner_id')->references('id')->on('users')->cascadeOnDelete();
        };
        $addHomeownerReference = static function (Blueprint $table) use ($usesBigUserId, $addHomeownerForeignKey): void {
            $usesBigUserId ? $table->unsignedBigInteger('homeowner_id') : $table->unsignedInteger('homeowner_id');
            $addHomeownerForeignKey($table);
        };

        if (! Schema::hasTable('homeowner_residents')) {
            Schema::create('homeowner_residents', function (Blueprint $table) use ($addHomeownerReference): void {
                $table->id();
                $addHomeownerReference($table);
                $table->string('full_name');
                $table->string('relationship', 50);
                $table->string('phone', 30)->nullable();
                $table->string('email')->nullable();
                $table->string('emergency_contact', 120)->nullable();
                $table->enum('status', ['active', 'moved_out'])->default('active')->index();
                $table->timestamps();
                $table->index(['homeowner_id', 'status']);
            });
        } else {
            $this->matchHomeownerIdType('homeowner_residents', $usesBigUserId);
            if (! $this->hasHomeownerForeignKey('homeowner_residents')) Schema::table('homeowner_residents', $addHomeownerForeignKey);
        }

        if (! Schema::hasTable('homeowner_pets')) {
            Schema::create('homeowner_pets', function (Blueprint $table) use ($addHomeownerReference): void {
                $table->id();
                $addHomeownerReference($table);
                $table->string('name', 100);
                $table->string('type', 30);
                $table->string('breed', 100)->nullable();
                $table->string('color_marks', 150)->nullable();
                $table->enum('sex', ['male', 'female', 'unknown'])->default('unknown');
                $table->date('date_of_birth')->nullable();
                $table->string('vaccination_status', 120)->nullable();
                $table->boolean('show_owner_contact')->default(false);
                $table->enum('status', ['active', 'inactive'])->default('active')->index();
                $table->uuid('qr_token')->unique();
                $table->timestamps();
                $table->index(['homeowner_id', 'status']);
            });
        } else {
            $this->matchHomeownerIdType('homeowner_pets', $usesBigUserId);
            if (! $this->hasHomeownerForeignKey('homeowner_pets')) Schema::table('homeowner_pets', $addHomeownerForeignKey);
        }

        if (Schema::hasTable('user_access') && ! in_array('homeowner_account', $this->accessColumns(), true)) {
            Schema::table('user_access', function (Blueprint $table): void {
                $table->boolean('homeowner_account')->default(false);
            });
        }

        if (Schema::hasTable('user_access')) {
            DB::table('user_access')->whereIn('user_id', DB::table('users')->whereIn('role', ['admin', 'homeowner'])->select('id'))
                ->update(['homeowner_account' => true, 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('user_access') && in_array('homeowner_account', $this->accessColumns(), true)) {
            Schema::table('user_access', fn (Blueprint $table) => $table->dropColumn('homeowner_account'));
        }
        Schema::dropIfExists('homeowner_pets');
        Schema::dropIfExists('homeowner_residents');
    }

    private function hasHomeownerForeignKey(string $table): bool
    {
        if (DB::getDriverName() !== 'mysql') return false;

        return DB::table('information_schema.KEY_COLUMN_USAGE')
            ->where('TABLE_SCHEMA', DB::raw('DATABASE()'))
            ->where('TABLE_NAME', $table)
            ->where('COLUMN_NAME', 'homeowner_id')
            ->whereNotNull('REFERENCED_TABLE_NAME')
            ->exists();
    }

    private function matchHomeownerIdType(string $table, bool $usesBigUserId): void
    {
        if (DB::getDriverName() !== 'mysql') return;

        $currentType = strtolower(DB::selectOne("SHOW COLUMNS FROM `{$table}` WHERE Field = 'homeowner_id'")->Type);
        $requiredType = $usesBigUserId ? 'bigint unsigned' : 'int unsigned';
        if ($currentType !== $requiredType) {
            DB::statement("ALTER TABLE `{$table}` MODIFY `homeowner_id` ".strtoupper($requiredType).' NOT NULL');
        }
    }

    private function accessColumns(): array
    {
        if (DB::getDriverName() === 'mysql') {
            return collect(DB::select('SHOW COLUMNS FROM `user_access`'))->pluck('Field')->all();
        }

        return Schema::getColumnListing('user_access');
    }
};

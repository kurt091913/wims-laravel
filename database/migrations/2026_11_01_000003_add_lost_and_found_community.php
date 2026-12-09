<?php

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
        $addUserReference = static function (Blueprint $table, string $column, bool $nullable = false, string $onDelete = 'cascade') use ($usesBigUserId): void {
            $definition = $usesBigUserId ? $table->unsignedBigInteger($column) : $table->unsignedInteger($column);
            if ($nullable) $definition->nullable();
            $foreign = $table->foreign($column)->references('id')->on('users');
            $onDelete === 'set null' ? $foreign->nullOnDelete() : $foreign->cascadeOnDelete();
        };

        if (! Schema::hasTable('lost_found_posts')) {
            Schema::create('lost_found_posts', function (Blueprint $table) use ($addUserReference): void {
                $table->id();
                $table->enum('type', ['lost', 'found']);
                $table->string('title', 150);
                $table->text('description');
                $table->string('unit_no', 30)->nullable();
                $table->string('area', 120)->nullable();
                $table->enum('status', ['active', 'resolved', 'hidden'])->default('active')->index();
                $addUserReference($table, 'created_by');
                $addUserReference($table, 'resolved_by', true, 'set null');
                $table->timestamp('resolved_at')->nullable();
                $table->timestamps();
                $table->index(['type', 'status', 'created_at']);
            });
        }
        if (! Schema::hasTable('lost_found_comments')) {
            Schema::create('lost_found_comments', function (Blueprint $table) use ($addUserReference): void {
                $table->id();
                $table->foreignId('post_id')->constrained('lost_found_posts')->cascadeOnDelete();
                $addUserReference($table, 'user_id');
                $table->text('message');
                $table->timestamps();
                $table->index(['post_id', 'created_at']);
            });
        }

        if (! Schema::hasTable('user_access')) return;
        $columns = $this->accessColumns();
        if (! in_array('lost_and_found', $columns, true)) {
            Schema::table('user_access', function (Blueprint $table): void {
                $table->boolean('lost_and_found')->default(false);
            });
        }
        DB::table('user_access')->whereIn('user_id', DB::table('users')->whereIn('role', ['admin', 'homeowner', 'president'])->select('id'))
            ->update(['lost_and_found' => true, 'updated_at' => now()]);
    }

    public function down(): void
    {
        if (Schema::hasTable('user_access') && in_array('lost_and_found', $this->accessColumns(), true)) {
            Schema::table('user_access', fn (Blueprint $table) => $table->dropColumn('lost_and_found'));
        }
        Schema::dropIfExists('lost_found_comments');
        Schema::dropIfExists('lost_found_posts');
    }

    private function accessColumns(): array
    {
        if (DB::getDriverName() === 'mysql') {
            return collect(DB::select('SHOW COLUMNS FROM `user_access`'))->pluck('Field')->all();
        }

        return Schema::getColumnListing('user_access');
    }
};

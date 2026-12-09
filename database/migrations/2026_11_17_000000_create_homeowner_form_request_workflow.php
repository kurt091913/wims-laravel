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
        $addUserReference = static function (Blueprint $table, string $column, bool $nullable = false) use ($usesBigUserId) {
            $definition = $usesBigUserId ? $table->unsignedBigInteger($column) : $table->unsignedInteger($column);

            return $nullable ? $definition->nullable() : $definition;
        };

        if (! Schema::hasTable('homeowner_form_requests')) {
            Schema::create('homeowner_form_requests', function (Blueprint $table) use ($addUserReference): void {
                $table->id();
                $table->string('reference_no', 30)->unique();
                $addUserReference($table, 'requester_id');
                $table->string('form_type', 80);
                $table->string('subject', 180);
                $table->date('requested_for')->nullable();
                $table->text('details');
                $table->string('attachment_path')->nullable();
                $table->string('status', 30)->default('submitted')->index();
                $table->text('homeowner_response')->nullable();
                $table->text('admin_comment')->nullable();
                $addUserReference($table, 'reviewed_by', true);
                $table->timestamp('reviewed_at')->nullable();
                $table->timestamps();
                $table->index(['requester_id', 'status']);
                $table->foreign('requester_id')->references('id')->on('users')->cascadeOnDelete();
                $table->foreign('reviewed_by')->references('id')->on('users')->nullOnDelete();
            });
        } else {
            // A failed first run creates the table before MySQL attempts its FKs.
            // Preserve anything already written there while repairing the key types.
            Schema::table('homeowner_form_requests', function (Blueprint $table) use ($addUserReference): void {
                $addUserReference($table, 'requester_id')->change();
                $addUserReference($table, 'reviewed_by', true)->change();
                $table->foreign('requester_id')->references('id')->on('users')->cascadeOnDelete();
                $table->foreign('reviewed_by')->references('id')->on('users')->nullOnDelete();
            });
        }

        if (! Schema::hasTable('homeowner_form_request_histories')) {
            Schema::create('homeowner_form_request_histories', function (Blueprint $table) use ($addUserReference): void {
                $table->id();
                $table->foreignId('form_request_id')->constrained('homeowner_form_requests')->cascadeOnDelete();
                $addUserReference($table, 'actor_id', true);
                $table->string('from_status', 30)->nullable();
                $table->string('to_status', 30);
                $table->text('note')->nullable();
                $table->timestamps();
                $table->foreign('actor_id')->references('id')->on('users')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('homeowner_form_request_histories');
        Schema::dropIfExists('homeowner_form_requests');
    }
};

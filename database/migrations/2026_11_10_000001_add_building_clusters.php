<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('building_clusters')) {
            Schema::create('building_clusters', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('floor_id')->constrained('building_floors')->cascadeOnDelete();
                $table->unsignedSmallInteger('cluster_number');
                $table->string('name')->nullable();
                $table->timestamps();
                $table->unique(['floor_id', 'cluster_number']);
            });
        }

        if (Schema::hasTable('building_rooms') && ! $this->hasColumn('building_rooms', 'cluster_id')) {
            Schema::table('building_rooms', function (Blueprint $table): void {
                $table->foreignId('cluster_id')->nullable()->after('floor_id')->constrained('building_clusters')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('building_rooms') && $this->hasColumn('building_rooms', 'cluster_id')) {
            Schema::table('building_rooms', fn (Blueprint $table) => $table->dropConstrainedForeignId('cluster_id'));
        }
        Schema::dropIfExists('building_clusters');
    }

    private function hasColumn(string $table, string $column): bool
    {
        if (DB::getDriverName() === 'mysql') {
            return collect(DB::select("SHOW COLUMNS FROM `{$table}`"))->pluck('Field')->contains($column);
        }

        return in_array($column, Schema::getColumnListing($table), true);
    }
};

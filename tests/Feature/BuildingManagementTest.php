<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\ModuleAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BuildingManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_building_receives_the_standard_floor_cluster_and_room_layout(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        ModuleAccess::ensureFor($admin);

        $this->actingAs($admin)->post(route('buildings.store'), ['name' => 'Tower Standard'])
            ->assertRedirect(route('buildings.index', ['building_id' => 1]));

        $buildingId = DB::table('residential_buildings')->where('name', 'Tower Standard')->value('id');
        $this->assertSame(12, DB::table('building_floors')->where('building_id', $buildingId)->count());
        $this->assertSame(48, DB::table('building_clusters as c')->join('building_floors as f', 'f.id', '=', 'c.floor_id')->where('f.building_id', $buildingId)->count());
        $this->assertSame(384, DB::table('building_rooms as r')->join('building_floors as f', 'f.id', '=', 'r.floor_id')->where('f.building_id', $buildingId)->count());

        $firstFloorId = DB::table('building_floors')->where('building_id', $buildingId)->where('floor_number', 1)->value('id');
        $this->assertSame(4, DB::table('building_clusters')->where('floor_id', $firstFloorId)->count());
        $this->assertSame(8, DB::table('building_rooms as r')->join('building_clusters as c', 'c.id', '=', 'r.cluster_id')->where('c.floor_id', $firstFloorId)->where('c.cluster_number', 1)->count());
    }
}

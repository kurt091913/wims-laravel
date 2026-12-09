<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class BuildingManagementController extends Controller
{
    private const STANDARD_FLOORS = 12;
    private const STANDARD_CLUSTERS_PER_FLOOR = 4;
    private const STANDARD_ROOMS_PER_CLUSTER = 8;

    public function index(Request $request)
    {
        $buildings = DB::table('residential_buildings as b')
            ->leftJoin('users as p', 'p.id', '=', 'b.president_id')
            ->select('b.*', 'p.name as president_name')
            ->orderBy('b.name')->get();
        $selectedId = (int) $request->query('building_id', $buildings->first()->id ?? 0);
        $selected = $buildings->firstWhere('id', $selectedId);
        $floorChoices = $selected ? DB::table('building_floors')->where('building_id', $selected->id)->orderBy('floor_number')->get() : collect();
        $floors = $selected ? DB::table('building_floors')->where('building_id', $selected->id)->orderBy('floor_number')->paginate(5, ['*'], 'floors_page')->withQueryString() : collect();
        $clusters = $selected ? DB::table('building_clusters as c')->join('building_floors as f', 'f.id', '=', 'c.floor_id')
            ->whereIn('c.floor_id', $floors->getCollection()->pluck('id'))->select('c.*', 'f.floor_number')->orderBy('f.floor_number')->orderBy('c.cluster_number')->get() : collect();
        $rooms = $selected ? DB::table('building_rooms as r')->join('building_floors as f', 'f.id', '=', 'r.floor_id')->leftJoin('building_clusters as c', 'c.id', '=', 'r.cluster_id')
            ->where('f.building_id', $selected->id)->select('r.*', 'f.floor_number', 'c.cluster_number')->orderBy('f.floor_number')->orderBy('c.cluster_number')->orderBy('r.room_no')->paginate(10, ['*'], 'rooms_page')->withQueryString() : collect();

        return view('buildings.index', compact('buildings', 'selected', 'floorChoices', 'floors', 'clusters', 'rooms') + [
            'presidents' => $request->user()->hasRole('admin') ? User::where('role', 'president')->where('is_active', true)->orderBy('name')->get() : collect(),
        ]);
    }

    public function storeBuilding(Request $request)
    {
        abort_unless($request->user()->hasRole('admin'), 403);
        $data = $request->validate(['name' => 'required|string|max:120|unique:residential_buildings,name', 'president_id' => 'nullable|exists:users,id']);
        if ($data['president_id'] ?? null) {
            $isPresident = User::whereKey($data['president_id'])->where('role', 'president')->where('is_active', true)->exists();
            if (! $isPresident) throw ValidationException::withMessages(['president_id' => 'Choose an active President account.']);
        }
        $buildingId = DB::transaction(function () use ($data) {
            $now = now();
            $buildingId = DB::table('residential_buildings')->insertGetId($data + ['created_at' => $now, 'updated_at' => $now]);

            foreach (range(1, self::STANDARD_FLOORS) as $floorNumber) {
                $floorId = DB::table('building_floors')->insertGetId([
                    'building_id' => $buildingId,
                    'floor_number' => $floorNumber,
                    'name' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                foreach (range(1, self::STANDARD_CLUSTERS_PER_FLOOR) as $clusterNumber) {
                    $clusterId = DB::table('building_clusters')->insertGetId([
                        'floor_id' => $floorId,
                        'cluster_number' => $clusterNumber,
                        'name' => null,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                    $rooms = [];
                    foreach (range(1, self::STANDARD_ROOMS_PER_CLUSTER) as $roomNumber) {
                        $rooms[] = [
                            'floor_id' => $floorId,
                            'cluster_id' => $clusterId,
                            'room_no' => sprintf('F%02d-C%02d-R%02d', $floorNumber, $clusterNumber, $roomNumber),
                            'created_at' => $now,
                            'updated_at' => $now,
                        ];
                    }
                    DB::table('building_rooms')->insert($rooms);
                }
            }

            return $buildingId;
        });

        return redirect()->route('buildings.index', ['building_id' => $buildingId])->with('success', 'Building created with 12 floors, 4 clusters per floor, and 8 rooms per cluster.');
    }

    public function updatePresident(Request $request, int $id)
    {
        abort_unless($request->user()->hasRole('admin'), 403);
        $data = $request->validate(['president_id' => 'nullable|exists:users,id']);
        abort_unless(DB::table('residential_buildings')->where('id', $id)->exists(), 404);
        if ($data['president_id'] ?? null) {
            $isPresident = User::whereKey($data['president_id'])->where('role', 'president')->where('is_active', true)->exists();
            if (! $isPresident) throw ValidationException::withMessages(['president_id' => 'Choose an active President account.']);
        }
        DB::table('residential_buildings')->where('id', $id)->update($data + ['updated_at' => now()]);
        return redirect()->route('buildings.index', ['building_id' => $id])->with('success', 'Building President updated.');
    }

    public function storeFloor(Request $request)
    {
        $data = $request->validate(['building_id' => 'required|exists:residential_buildings,id', 'floor_number' => 'required|integer|min:0|max:999', 'name' => 'nullable|string|max:120']);
        $this->assertCanManageBuilding($request, (int) $data['building_id']);
        $exists = DB::table('building_floors')->where('building_id', $data['building_id'])->where('floor_number', $data['floor_number'])->exists();
        if ($exists) throw ValidationException::withMessages(['floor_number' => 'This floor already exists in the building.']);
        DB::table('building_floors')->insert($data + ['created_at' => now(), 'updated_at' => now()]);
        return redirect()->route('buildings.index', ['building_id' => $data['building_id']])->with('success', 'Floor added.');
    }

    public function storeRoom(Request $request)
    {
        $data = $request->validate(['floor_id' => 'required|exists:building_floors,id', 'room_no' => 'required|string|max:30']);
        $floor = DB::table('building_floors')->find($data['floor_id']);
        $this->assertCanManageBuilding($request, (int) $floor->building_id);
        $exists = DB::table('building_rooms')->where('floor_id', $data['floor_id'])->where('room_no', $data['room_no'])->exists();
        if ($exists) throw ValidationException::withMessages(['room_no' => 'This room already exists on the selected floor.']);
        DB::table('building_rooms')->insert($data + ['created_at' => now(), 'updated_at' => now()]);
        return redirect()->route('buildings.index', ['building_id' => $floor->building_id])->with('success', 'Room added.');
    }

    private function assertCanManageBuilding(Request $request, int $buildingId): void
    {
        abort_unless($request->user()->hasRole('admin'), 403);
    }
}

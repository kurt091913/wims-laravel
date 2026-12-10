<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class PetRegistrationController extends RequestFormController
{
    public function index(Request $request)
    {
        $records = $this->formRecords($request, 'pet_registration_undertakings')
            ->select('id', 'registration_no', 'unit_no', 'unit_owner_name', 'pet_name', 'species_breed', 'status', 'created_at')
            ->latest('id')
            ->paginate(10);
        $formRecord = $request->filled('record')
            ? $this->formRecords($request, 'pet_registration_undertakings')->find($request->integer('record'))
            : null;
        abort_if($request->filled('record') && ! $formRecord, 404);

        $defaultUnitNo = $request->user()->hasRole('homeowner')
            ? $this->accountUnitNumber($request)
            : null;
        $unitNumbers = $this->unitNumbers($defaultUnitNo);
        if ($formRecord?->unit_no && ! $unitNumbers->contains($formRecord->unit_no)) {
            $unitNumbers->push($formRecord->unit_no);
        }

        return view('forms.pet-registration.index', [
            'records' => $records,
            'formRecord' => $formRecord,
            'formValues' => $formRecord ? $this->formValues($formRecord) : [],
            'unitNumbers' => $unitNumbers,
            'defaultUnitNo' => $defaultUnitNo,
        ]);
    }

    public function store(Request $request)
    {
        return $this->save($request);
    }

    public function update(Request $request, int $record)
    {
        abort_unless($this->formRecords($request, 'pet_registration_undertakings')->where('id', $record)->exists(), 404);

        return $this->save($request, $record);
    }

    private function save(Request $request, ?int $record = null)
    {
        $data = $request->validate([
            'unit_no' => ['required', 'string', 'max:30', Rule::in($this->unitNumbers($this->accountUnitNumber($request))->all())],
            'unit_owner_name' => 'required|string|max:150',
            'contact_no' => 'nullable|string|max:50',
            'pet_name' => 'required|string|max:150',
            'species_breed' => 'required|string|max:150',
            'color_features' => 'nullable|string|max:500',
            'weight_size' => 'nullable|string|max:100',
            'age_sex' => 'nullable|string|max:100',
            'microchip_tag_no' => 'nullable|string|max:100',
            'vaccination_record_date' => 'nullable|date',
            'veterinarian_clinic' => 'nullable|string|max:200',
            'emergency_caretaker_phone' => 'nullable|string|max:200',
            'acknowledgements' => 'nullable|array',
            'acknowledgements.*' => 'in:health_record,license,leash_carrier,waste_cleanup,nuisance_damage,restricted_areas,emergency_reporting',
            'status' => ['nullable', Rule::in(['approved', 'conditional', 'rejected'])],
            'conditions_renewal_date' => 'nullable|string|max:1000',
            'owner_name' => 'nullable|string|max:150',
            'owner_signature' => 'nullable|string|max:150',
            'owner_signed_at' => 'nullable|date',
            'reviewer_name' => 'nullable|string|max:150',
            'reviewer_signature' => 'nullable|string|max:150',
            'reviewer_signed_at' => 'nullable|date',
        ]);

        $data['acknowledgements'] = json_encode($data['acknowledgements'] ?? []);
        $data['updated_at'] = now();

        if ($record) {
            $this->formRecords($request, 'pet_registration_undertakings')->where('id', $record)->update($data);
        } else {
            $nextId = (int) DB::table('pet_registration_undertakings')->max('id') + 1;
            $data['registration_no'] = 'PET-'.str_pad((string) $nextId, 5, '0', STR_PAD_LEFT);
            DB::table('pet_registration_undertakings')->insert($data + [
                'created_by' => $request->user()->id,
                'created_at' => now(),
            ]);
        }

        return redirect()->route('forms.pet-registration.index', $record ? ['record' => $record] : [])
            ->with('success', $record ? 'Pet registration updated.' : 'Pet registration saved.');
    }

    private function formValues(object $record): array
    {
        $values = (array) $record;
        $values['acknowledgements[]'] = json_decode($record->acknowledgements ?? '[]', true) ?: [];

        return $values;
    }

    private function unitNumbers(?string $additionalUnitNumber = null)
    {
        $unitNumbers = DB::table('building_rooms as r')
            ->join('building_floors as f', 'f.id', '=', 'r.floor_id')
            ->join('residential_buildings as b', 'b.id', '=', 'f.building_id')
            ->select('r.room_no')
            ->orderBy('b.name')
            ->orderBy('f.floor_number')
            ->orderBy('r.room_no')
            ->pluck('room_no');

        if ($additionalUnitNumber && ! $unitNumbers->contains($additionalUnitNumber)) {
            $unitNumbers->push($additionalUnitNumber);
        }

        return $unitNumbers;
    }

    private function accountUnitNumber(Request $request): ?string
    {
        if ($request->user()->room_id) {
            return DB::table('building_rooms')->where('id', $request->user()->room_id)->value('room_no');
        }

        return $request->user()->unit_no ?: null;
    }
}

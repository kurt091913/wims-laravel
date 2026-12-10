<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class WasteMovingPermitController extends RequestFormController
{
    public function index(Request $request)
    {
        $records = $this->formRecords($request, 'waste_moving_permits')
            ->select('id', 'control_no', 'requester_unit', 'activities', 'requested_from', 'closed_at', 'created_at')
            ->latest('id')
            ->paginate(10);
        $formRecord = $request->filled('record')
            ? $this->formRecords($request, 'waste_moving_permits')->find($request->integer('record'))
            : null;
        abort_if($request->filled('record') && ! $formRecord, 404);

        return view('forms.waste-moving-permit.index', [
            'records' => $records,
            'formRecord' => $formRecord,
            'formValues' => $formRecord ? $this->formValues($formRecord) : [],
        ]);
    }

    public function store(Request $request)
    {
        return $this->save($request);
    }

    public function update(Request $request, int $record)
    {
        abort_unless($this->formRecords($request, 'waste_moving_permits')->where('id', $record)->exists(), 404);

        return $this->save($request, $record);
    }

    private function save(Request $request, ?int $record = null)
    {
        $data = $request->validate([
            'requester_unit' => 'required|string|max:150',
            'contact_no' => 'nullable|string|max:50',
            'activities' => 'required|array|min:1',
            'activities.*' => 'in:bulky_disposal,furniture_delivery,moving,construction_debris',
            'requested_from' => 'nullable|date',
            'requested_to' => 'nullable|date',
            'route_lift_requested' => 'nullable|string|max:200',
            'items_quantity' => 'nullable|string|max:1000',
            'hauler_company_plate' => 'nullable|string|max:300',
            'control_checks' => 'nullable|array',
            'control_checks.*' => 'in:schedule_approved,route_assigned,protection_arranged,exits_clear,waste_segregated,hazardous_excluded,hauler_arranged,crew_briefed,condition_checked',
            'deposit_fee' => 'nullable|numeric|min:0',
            'reference_receipt_no' => 'nullable|string|max:100',
            'pre_check_conditions' => 'nullable|array',
            'pre_check_conditions.*' => 'in:acceptable,existing_damage',
            'post_check_conditions' => 'nullable|array',
            'post_check_conditions.*' => 'in:acceptable,damage_noted',
            'damage_work_order_no' => 'nullable|string|max:100',
            'closed_by' => 'nullable|string|max:150',
            'closed_at' => 'nullable|date',
            'remarks' => 'nullable|string|max:3000',
            'applicant_name' => 'nullable|string|max:150',
            'applicant_signature' => 'nullable|string|max:150',
            'applicant_signed_at' => 'nullable|date',
            'pmo_security_name' => 'nullable|string|max:150',
            'pmo_security_signature' => 'nullable|string|max:150',
            'pmo_security_signed_at' => 'nullable|date',
            'custodian_name' => 'nullable|string|max:150',
            'custodian_signature' => 'nullable|string|max:150',
            'custodian_signed_at' => 'nullable|date',
        ]);

        foreach (['activities', 'control_checks', 'pre_check_conditions', 'post_check_conditions'] as $field) {
            $data[$field] = json_encode($data[$field] ?? []);
        }
        $data['updated_at'] = now();

        if ($record) {
            $this->formRecords($request, 'waste_moving_permits')->where('id', $record)->update($data);
        } else {
            $nextId = (int) DB::table('waste_moving_permits')->max('id') + 1;
            $data['control_no'] = 'WMP-'.str_pad((string) $nextId, 5, '0', STR_PAD_LEFT);
            DB::table('waste_moving_permits')->insert($data + [
                'created_by' => $request->user()->id,
                'created_at' => now(),
            ]);
        }

        return redirect()->route('forms.waste-moving-permit.index', $record ? ['record' => $record] : [])
            ->with('success', $record ? 'Waste / moving permit updated.' : 'Waste / moving permit saved.');
    }

    private function formValues(object $record): array
    {
        $values = (array) $record;
        foreach (['activities', 'control_checks', 'pre_check_conditions', 'post_check_conditions'] as $field) {
            $values[$field.'[]'] = json_decode($record->{$field} ?? '[]', true) ?: [];
        }

        return $values;
    }
}

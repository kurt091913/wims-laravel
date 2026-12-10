<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AccessCardKeyController extends RequestFormController
{
    public function index(Request $request)
    {
        $records = $this->formRecords($request, 'access_card_key_requests')
            ->select('id', 'control_no', 'requester_unit', 'request_types', 'checked_at', 'created_at')
            ->latest('id')
            ->paginate(10);
        $formRecord = $request->filled('record')
            ? $this->formRecords($request, 'access_card_key_requests')->find($request->integer('record'))
            : null;
        abort_if($request->filled('record') && ! $formRecord, 404);

        return view('forms.access-card-key.index', [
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
        abort_unless($this->formRecords($request, 'access_card_key_requests')->where('id', $record)->exists(), 404);

        return $this->save($request, $record);
    }

    private function save(Request $request, ?int $record = null)
    {
        $data = $request->validate([
            'requester_unit' => 'required|string|max:150',
            'contact_no' => 'nullable|string|max:50',
            'request_types' => 'required|array|min:1',
            'request_types.*' => 'in:new,replacement,temporary,return,deactivate',
            'reason_details' => 'nullable|string|max:3000',
            'id_checked_by' => 'nullable|string|max:150',
            'checked_at' => 'nullable|date',
            'credentials' => 'nullable|array',
            'credentials.*.type' => 'nullable|string|max:100',
            'credentials.*.card_key_id' => 'nullable|string|max:100',
            'credentials.*.issued_returned_at' => 'nullable|date',
            'credentials.*.status' => 'nullable|string|max:100',
            'credentials.*.staff_remarks' => 'nullable|string|max:500',
            'deactivation_completed_by' => 'nullable|string|max:150',
            'deactivation_completed_at' => 'nullable|date',
            'system_time' => 'nullable|date',
            'replacement_fee' => 'nullable|numeric|min:0',
            'reference_no' => 'nullable|string|max:100',
            'requester_name' => 'nullable|string|max:150',
            'requester_signature' => 'nullable|string|max:150',
            'requester_signed_at' => 'nullable|date',
            'issuing_staff_name' => 'nullable|string|max:150',
            'issuing_staff_signature' => 'nullable|string|max:150',
            'issuing_staff_signed_at' => 'nullable|date',
            'approving_officer_name' => 'nullable|string|max:150',
            'approving_officer_signature' => 'nullable|string|max:150',
            'approving_officer_signed_at' => 'nullable|date',
        ]);

        $data['request_types'] = json_encode($data['request_types']);
        $data['credentials'] = json_encode(collect($data['credentials'] ?? [])
            ->filter(fn ($credential) => collect($credential)->filter()->isNotEmpty())
            ->values()
            ->all());
        $data['updated_at'] = now();

        if ($record) {
            $this->formRecords($request, 'access_card_key_requests')->where('id', $record)->update($data);
        } else {
            $nextId = (int) DB::table('access_card_key_requests')->max('id') + 1;
            $data['control_no'] = 'ACK-'.str_pad((string) $nextId, 5, '0', STR_PAD_LEFT);
            DB::table('access_card_key_requests')->insert($data + [
                'created_by' => $request->user()->id,
                'created_at' => now(),
            ]);
        }

        return redirect()->route('forms.access-card-key.index', $record ? ['record' => $record] : [])
            ->with('success', $record ? 'Access credential request updated.' : 'Access credential request saved.');
    }

    private function formValues(object $record): array
    {
        $values = (array) $record;
        $values['request_types[]'] = json_decode($record->request_types ?? '[]', true) ?: [];
        $values['credentials'] = json_decode($record->credentials ?? '[]', true) ?: [];

        return $values;
    }
}

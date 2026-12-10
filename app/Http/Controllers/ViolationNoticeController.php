<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ViolationNoticeController extends RequestFormController
{
    public function index(Request $request)
    {
        $records = $this->formRecords($request, 'violation_notices')
            ->select('id', 'control_no', 'notice_no', 'recipient_unit', 'issued_at', 'compliance_status', 'created_at')
            ->latest('id')
            ->paginate(10);
        $formRecord = $request->filled('record')
            ? $this->formRecords($request, 'violation_notices')->find($request->integer('record'))
            : null;
        abort_if($request->filled('record') && ! $formRecord, 404);

        return view('forms.violation-notice.index', [
            'records' => $records,
            'formRecord' => $formRecord,
            'formValues' => $formRecord ? (array) $formRecord : [],
        ]);
    }

    public function store(Request $request)
    {
        return $this->save($request);
    }

    public function update(Request $request, int $record)
    {
        abort_unless($this->formRecords($request, 'violation_notices')->where('id', $record)->exists(), 404);

        return $this->save($request, $record);
    }

    private function save(Request $request, ?int $record = null)
    {
        $data = $request->validate([
            'notice_no' => 'nullable|string|max:100',
            'issued_at' => 'required|date',
            'recipient_unit' => 'required|string|max:150',
            'issued_by' => 'required|string|max:150',
            'rule_provision_reference' => 'nullable|string|max:1000',
            'alleged_at' => 'nullable|date',
            'alleged_location' => 'nullable|string|max:200',
            'observed_facts' => 'required|string|max:5000',
            'required_corrective_action' => 'required|string|max:3000',
            'compliance_deadline' => 'nullable|date',
            'reinspection_date' => 'nullable|date',
            'enforcement_step_fee' => 'nullable|string|max:1000',
            'recipient_response' => 'nullable|string|max:5000',
            'response_received_at' => 'nullable|date',
            'compliance_status' => ['nullable', Rule::in(['complied', 'pending', 'disputed'])],
            'verification_closure_notes' => 'nullable|string|max:3000',
            'issuing_officer_name' => 'nullable|string|max:150',
            'issuing_officer_signature' => 'nullable|string|max:150',
            'issuing_officer_signed_at' => 'nullable|date',
            'recipient_witness_name' => 'nullable|string|max:150',
            'recipient_witness_signature' => 'nullable|string|max:150',
            'recipient_witness_signed_at' => 'nullable|date',
            'reviewer_name' => 'nullable|string|max:150',
            'reviewer_signature' => 'nullable|string|max:150',
            'reviewer_signed_at' => 'nullable|date',
        ]);
        $data['updated_at'] = now();

        if ($record) {
            $this->formRecords($request, 'violation_notices')->where('id', $record)->update($data);
        } else {
            $nextId = (int) DB::table('violation_notices')->max('id') + 1;
            $data['control_no'] = 'NVC-'.str_pad((string) $nextId, 5, '0', STR_PAD_LEFT);
            DB::table('violation_notices')->insert($data + [
                'created_by' => $request->user()->id,
                'created_at' => now(),
            ]);
        }

        return redirect()->route('forms.violation-notice.index', $record ? ['record' => $record] : [])
            ->with('success', $record ? 'Notice of violation updated.' : 'Notice of violation saved.');
    }
}

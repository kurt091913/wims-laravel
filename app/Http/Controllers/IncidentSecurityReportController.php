<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class IncidentSecurityReportController extends RequestFormController
{
    public function index(Request $request)
    {
        $records = $this->formRecords($request, 'incident_accident_security_reports')
            ->select('id', 'incident_no', 'occurred_at', 'exact_location', 'reported_by', 'status', 'created_at')
            ->latest('id')->paginate(10);
        $formRecord = $request->filled('record') ? $this->formRecords($request, 'incident_accident_security_reports')->find($request->integer('record')) : null;
        abort_if($request->filled('record') && ! $formRecord, 404);
        $formValues = $formRecord ? $this->formValues($formRecord) : [];

        return view('forms.incident-security-report.index', compact('records', 'formRecord', 'formValues'));
    }

    public function store(Request $request) { return $this->save($request); }

    public function update(Request $request, int $record)
    {
        abort_unless($this->formRecords($request, 'incident_accident_security_reports')->where('id', $record)->exists(), 404);
        return $this->save($request, $record);
    }

    private function save(Request $request, ?int $record = null)
    {
        $data = $request->validate([
            'incident_no' => ['nullable', 'string', 'max:50'], 'occurred_at' => ['required', 'date'], 'exact_location' => ['required', 'string', 'max:255'], 'reported_by' => ['required', 'string', 'max:150'],
            'incident_types' => ['required', 'array', 'min:1'], 'incident_types.*' => ['string', Rule::in(['injury','property_damage','security','fire','utility','other'])], 'incident_type_other' => ['nullable', 'string', 'max:100'],
            'persons_involved' => ['nullable', 'string', 'max:1500'], 'witnesses_contact' => ['nullable', 'string', 'max:1500'],
            'immediate_responses' => ['nullable', 'array'], 'immediate_responses.*' => ['string'], 'response_at' => ['nullable', 'date'], 'responders' => ['nullable', 'string', 'max:255'], 'injury_damage_extent' => ['nullable', 'string', 'max:1500'], 'reference_no' => ['nullable', 'string', 'max:100'],
            'factual_narrative' => ['required', 'string', 'max:5000'], 'corrective_action' => ['nullable', 'string', 'max:1500'], 'follow_up_owner' => ['nullable', 'string', 'max:150'], 'follow_up_due_date' => ['nullable', 'date'], 'status' => ['nullable', Rule::in(['open','monitoring','closed'])],
            'reporting_person_name' => ['nullable', 'string', 'max:150'], 'reporting_person_signature' => ['nullable', 'string', 'max:150'], 'reporting_person_signed_at' => ['nullable', 'date'],
            'supervisor_name' => ['nullable', 'string', 'max:150'], 'supervisor_signature' => ['nullable', 'string', 'max:150'], 'supervisor_signed_at' => ['nullable', 'date'],
            'management_reviewer_name' => ['nullable', 'string', 'max:150'], 'management_reviewer_signature' => ['nullable', 'string', 'max:150'], 'management_reviewer_signed_at' => ['nullable', 'date'],
        ]);
        $data['incident_types'] = json_encode($data['incident_types']);
        $data['immediate_responses'] = json_encode($data['immediate_responses'] ?? []);
        $data['updated_at'] = now();
        if ($record) $this->formRecords($request, 'incident_accident_security_reports')->where('id', $record)->update($data);
        else DB::table('incident_accident_security_reports')->insert($data + ['created_by' => $request->user()->id, 'created_at' => now()]);

        return redirect()->route('forms.incident-security-report.index', $record ? ['record' => $record] : [])->with('success', $record ? 'Incident report updated.' : 'Incident report saved.');
    }

    private function formValues(object $record): array
    {
        $values = (array) $record;
        $values['incident_types[]'] = json_decode($record->incident_types ?? '[]', true) ?: [];
        $values['immediate_responses[]'] = json_decode($record->immediate_responses ?? '[]', true) ?: [];
        return $values;
    }
}

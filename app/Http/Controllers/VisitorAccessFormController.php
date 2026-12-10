<?php

namespace App\Http\Controllers;

use App\Support\FilledFormPdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class VisitorAccessFormController extends RequestFormController
{
    public function index(Request $request)
    {
        $records = $this->formRecords($request, 'visitor_pre_authorizations')
            ->select('id', 'expected_arrival_at', 'visitor_full_name', 'unit_to_visit', 'resident_host', 'created_at')
            ->latest('id')
            ->paginate(10);

        $formRecord = $request->filled('record')
            ? $this->formRecords($request, 'visitor_pre_authorizations')->find($request->integer('record'))
            : null;
        abort_if($request->filled('record') && ! $formRecord, 404);
        $formValues = $formRecord ? $this->formValues($formRecord) : [];

        return view('forms.visitor-access.index', compact('records', 'formRecord', 'formValues'));
    }

    public function store(Request $request)
    {
        return $this->save($request);
    }

    public function update(Request $request, int $record)
    {
        abort_unless($this->formRecords($request, 'visitor_pre_authorizations')->where('id', $record)->exists(), 404);

        return $this->save($request, $record);
    }

    public function export(int $record)
    {
        $entry = DB::table('visitor_pre_authorizations')->find($record);
        abort_unless($entry, 404);

        return FilledFormPdf::visitor($entry);
    }

    private function save(Request $request, ?int $record = null)
    {
        $data = $request->validate([
            'expected_arrival_at' => ['required', 'date'],
            'expected_departure_at' => ['nullable', 'date', 'after_or_equal:expected_arrival_at'],
            'visitor_full_name' => ['required', 'string', 'max:150'],
            'visitor_count' => ['required', 'integer', 'min:1', 'max:100'],
            'unit_to_visit' => ['required', 'string', 'max:50'],
            'resident_host' => ['required', 'string', 'max:150'],
            'host_contact' => ['nullable', 'string', 'max:50'],
            'purpose_of_visit' => ['required', 'string', 'max:255'],
            'vehicle_plate_no' => ['nullable', 'string', 'max:50'],
            'pre_authorized_by' => ['required', 'string', 'max:150'],
            'access_log' => ['nullable', 'array', 'max:4'],
            'access_log.*.visitor_name' => ['nullable', 'string', 'max:150'],
            'access_log.*.id_checked' => ['nullable', 'boolean'],
            'access_log.*.time_in' => ['nullable', 'date_format:H:i'],
            'access_log.*.time_out' => ['nullable', 'date_format:H:i'],
            'access_log.*.pass_no' => ['nullable', 'string', 'max:50'],
            'access_log.*.guard_remarks' => ['nullable', 'string', 'max:255'],
            'exception_reason' => ['nullable', 'string', 'max:1000'],
            'supervisor_notified_at' => ['nullable', 'date'],
            'action_taken' => ['nullable', 'string', 'max:1000'],
            'security_supervisor_name' => ['nullable', 'string', 'max:150'],
            'security_supervisor_signature' => ['nullable', 'string', 'max:150'],
            'security_supervisor_signed_at' => ['nullable', 'date'],
            'pmo_reviewer_name' => ['nullable', 'string', 'max:150'],
            'pmo_reviewer_signature' => ['nullable', 'string', 'max:150'],
            'pmo_reviewed_at' => ['nullable', 'date'],
        ]);

        $accessLog = collect($data['access_log'] ?? [])
            ->filter(fn (array $row) => collect($row)->filter(fn ($value) => $value !== null && $value !== '')->isNotEmpty())
            ->values()->all();
        unset($data['access_log']);

        $data['access_log'] = json_encode($accessLog);
        $data['updated_at'] = now();
        if ($record) {
            $this->formRecords($request, 'visitor_pre_authorizations')->where('id', $record)->update($data);
        } else {
            $data['created_by'] = $request->user()->id;
            $data['created_at'] = now();
            DB::table('visitor_pre_authorizations')->insert($data);
        }

        return redirect()->route('forms.visitor-access.index', $record ? ['record' => $record] : [])->with('success', $record ? 'Visitor access log updated.' : 'Visitor pre-authorization and access log saved.');
    }

    private function formValues(object $record): array
    {
        $values = (array) $record;
        $accessLog = json_decode($record->access_log ?? '[]', true) ?: [];
        foreach ($accessLog as $rowIndex => $row) {
            foreach ($row as $field => $value) {
                $values["access_log[{$rowIndex}][{$field}]"] = $value;
            }
        }

        return $values;
    }
}

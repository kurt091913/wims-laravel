<?php

namespace App\Http\Controllers;

use App\Support\FilledFormPdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RepairWorkPermitController extends RequestFormController
{
    public function index(Request $request)
    {
        $records = $this->formRecords($request, 'repair_work_permits')
            ->select('id', 'unit_tower', 'applicant_name', 'contractor_company', 'proposed_start_on', 'permit_no', 'created_at')
            ->latest('id')->paginate(10);

        $formRecord = $request->filled('record')
            ? $this->formRecords($request, 'repair_work_permits')->find($request->integer('record'))
            : null;
        abort_if($request->filled('record') && ! $formRecord, 404);
        $formValues = $formRecord ? $this->formValues($formRecord) : [];

        return view('forms.repair-work-permit.index', compact('records', 'formRecord', 'formValues'));
    }

    public function store(Request $request)
    {
        return $this->save($request);
    }

    public function update(Request $request, int $record)
    {
        abort_unless($this->formRecords($request, 'repair_work_permits')->where('id', $record)->exists(), 404);

        return $this->save($request, $record);
    }

    public function export(int $record)
    {
        $entry = DB::table('repair_work_permits')->find($record);
        abort_unless($entry, 404);

        return FilledFormPdf::repairPermit($entry);
    }

    private function save(Request $request, ?int $record = null)
    {
        $data = $request->validate([
            'unit_tower' => ['required', 'string', 'max:80'],
            'applicant_name' => ['required', 'string', 'max:150'],
            'contractor_company' => ['required', 'string', 'max:150'],
            'mobile_email' => ['nullable', 'string', 'max:150'],
            'proposed_start_on' => ['required', 'date'],
            'proposed_end_on' => ['required', 'date', 'after_or_equal:proposed_start_on'],
            'working_hours_requested' => ['required', 'string', 'max:100'],
            'nature_of_work' => ['required', 'array', 'min:1'],
            'nature_of_work.*' => ['string', 'in:civil,electrical,plumbing,ac,painting,other'],
            'nature_of_work_other' => ['nullable', 'string', 'max:100'],
            'detailed_scope' => ['required', 'string', 'max:3000'],
            'documents_submitted' => ['nullable', 'array'],
            'documents_submitted.*' => ['string'],
            'site_conditions' => ['nullable', 'array'],
            'site_conditions.*' => ['string'],
            'permit_valid_from' => ['nullable', 'date'],
            'permit_valid_to' => ['nullable', 'date', 'after_or_equal:permit_valid_from'],
            'permit_no' => ['nullable', 'string', 'max:50'],
            'deposit_fee' => ['nullable', 'numeric', 'min:0'],
            'receipt_ref' => ['nullable', 'string', 'max:100'],
            'inspection_date' => ['nullable', 'date'],
            'conditions_restrictions' => ['nullable', 'string', 'max:3000'],
            'applicant_signatory_name' => ['nullable', 'string', 'max:150'],
            'applicant_signature' => ['nullable', 'string', 'max:150'],
            'applicant_signed_at' => ['nullable', 'date'],
            'engineer_signatory_name' => ['nullable', 'string', 'max:150'],
            'engineer_signature' => ['nullable', 'string', 'max:150'],
            'engineer_signed_at' => ['nullable', 'date'],
            'approver_signatory_name' => ['nullable', 'string', 'max:150'],
            'approver_signature' => ['nullable', 'string', 'max:150'],
            'approver_signed_at' => ['nullable', 'date'],
        ]);

        $data['nature_of_work'] = json_encode($data['nature_of_work']);
        $data['documents_submitted'] = json_encode($data['documents_submitted'] ?? []);
        $data['site_conditions'] = json_encode($data['site_conditions'] ?? []);
        $data['updated_at'] = now();
        if ($record) {
            $this->formRecords($request, 'repair_work_permits')->where('id', $record)->update($data);
        } else {
            $data['created_by'] = $request->user()->id;
            $data['created_at'] = now();
            DB::table('repair_work_permits')->insert($data);
        }

        return redirect()->route('forms.repair-work-permit.index', $record ? ['record' => $record] : [])->with('success', $record ? 'Work permit updated.' : 'Renovation / fit-out / repair work permit saved.');
    }

    private function formValues(object $record): array
    {
        $values = (array) $record;
        foreach (['nature_of_work', 'documents_submitted', 'site_conditions'] as $field) {
            $values[$field.'[]'] = json_decode($record->{$field} ?? '[]', true) ?: [];
        }

        return $values;
    }
}

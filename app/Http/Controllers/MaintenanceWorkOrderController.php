<?php

namespace App\Http\Controllers;

use App\Support\FilledFormPdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class MaintenanceWorkOrderController extends RequestFormController
{
    public function index(Request $request)
    {
        $records = $this->formRecords($request, 'maintenance_request_work_orders')
            ->select('id', 'request_no', 'request_date', 'requester_unit', 'priority', 'status', 'created_at')
            ->latest('id')->paginate(10);

        $formRecord = $request->filled('record')
            ? $this->formRecords($request, 'maintenance_request_work_orders')->find($request->integer('record'))
            : null;
        abort_if($request->filled('record') && ! $formRecord, 404);
        $formValues = $formRecord ? $this->formValues($formRecord) : [];

        return view('forms.maintenance-work-order.index', compact('records', 'formRecord', 'formValues'));
    }

    public function store(Request $request)
    {
        return $this->save($request);
    }

    public function update(Request $request, int $record)
    {
        abort_unless($this->formRecords($request, 'maintenance_request_work_orders')->where('id', $record)->exists(), 404);

        return $this->save($request, $record);
    }

    public function export(int $record)
    {
        $entry = DB::table('maintenance_request_work_orders')->find($record);
        abort_unless($entry, 404);

        return FilledFormPdf::maintenanceWorkOrder($entry);
    }

    private function save(Request $request, ?int $record = null)
    {
        $data = $request->validate([
            'request_no' => ['nullable', 'string', 'max:50'],
            'request_date' => ['required', 'date'],
            'priority' => ['required', Rule::in(['emergency', 'urgent', 'routine'])],
            'requester_unit' => ['required', 'string', 'max:150'],
            'contact_no' => ['nullable', 'string', 'max:50'],
            'location_asset' => ['required', 'string', 'max:255'],
            'categories' => ['required', 'array', 'min:1'],
            'categories.*' => ['string', 'in:plumbing,electrical,hvac,civil,other'],
            'category_other' => ['nullable', 'string', 'max:100'],
            'issue_first_observed_at' => ['nullable', 'date'],
            'access_availability' => ['nullable', 'string', 'max:255'],
            'problem_description' => ['required', 'string', 'max:3000'],
            'assigned_to_vendor' => ['nullable', 'string', 'max:150'],
            'target_at' => ['nullable', 'date'],
            'work_order_no' => ['nullable', 'string', 'max:50'],
            'charge_classification' => ['nullable', Rule::in(['common_area', 'unit_owner', 'to_be_assessed'])],
            'access_approval' => ['nullable', 'string', 'max:255'],
            'parts_purchase_approval' => ['nullable', 'string', 'max:255'],
            'technician_completion' => ['nullable', 'string', 'max:4000'],
            'started_at' => ['nullable', 'date'],
            'finished_at' => ['nullable', 'date', 'after_or_equal:started_at'],
            'status' => ['nullable', Rule::in(['completed', 'pending', 'referred'])],
            'follow_up_required' => ['nullable', 'boolean'],
            'follow_up_date' => ['nullable', 'date'],
            'technician_name' => ['nullable', 'string', 'max:150'], 'technician_signature' => ['nullable', 'string', 'max:150'], 'technician_signed_at' => ['nullable', 'date'],
            'requester_signatory_name' => ['nullable', 'string', 'max:150'], 'requester_signature' => ['nullable', 'string', 'max:150'], 'requester_signed_at' => ['nullable', 'date'],
            'pmo_verifier_name' => ['nullable', 'string', 'max:150'], 'pmo_verifier_signature' => ['nullable', 'string', 'max:150'], 'pmo_verifier_signed_at' => ['nullable', 'date'],
        ]);
        $data['categories'] = json_encode($data['categories']);
        $data['updated_at'] = now();
        if ($record) {
            $this->formRecords($request, 'maintenance_request_work_orders')->where('id', $record)->update($data);
        } else {
            $data['created_by'] = $request->user()->id;
            $data['created_at'] = now();
            DB::table('maintenance_request_work_orders')->insert($data);
        }

        return redirect()->route('forms.maintenance-work-order.index', $record ? ['record' => $record] : [])->with('success', $record ? 'Maintenance work order updated.' : 'Maintenance request and work order saved.');
    }

    private function formValues(object $record): array
    {
        $values = (array) $record;
        $values['categories[]'] = json_decode($record->categories ?? '[]', true) ?: [];

        return $values;
    }
}

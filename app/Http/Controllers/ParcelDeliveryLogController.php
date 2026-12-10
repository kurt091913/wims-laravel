<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ParcelDeliveryLogController extends RequestFormController
{
    public function index(Request $request)
    {
        $records = $this->formRecords($request, 'parcel_delivery_logs')
            ->select('id', 'control_no', 'shift_date', 'log_checked_by', 'created_at')
            ->latest('id')
            ->paginate(10);
        $formRecord = $request->filled('record')
            ? $this->formRecords($request, 'parcel_delivery_logs')->find($request->integer('record'))
            : null;
        abort_if($request->filled('record') && ! $formRecord, 404);

        return view('forms.parcel-delivery-log.index', [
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
        abort_unless($this->formRecords($request, 'parcel_delivery_logs')->where('id', $record)->exists(), 404);

        return $this->save($request, $record);
    }

    private function save(Request $request, ?int $record = null)
    {
        $data = $request->validate([
            'parcels' => 'nullable|array',
            'parcels.*.received_at' => 'nullable|date',
            'parcels.*.unit' => 'nullable|string|max:100',
            'parcels.*.courier_sender' => 'nullable|string|max:200',
            'parcels.*.description' => 'nullable|string|max:500',
            'parcels.*.released_at' => 'nullable|date',
            'parcels.*.received_by_signature' => 'nullable|string|max:200',
            'exceptions' => 'nullable|array',
            'exceptions.*' => 'in:resident_notified,authority_verified,item_refused,damaged_noted,unclaimed_escalated',
            'exception_details' => 'nullable|string|max:3000',
            'shift_date' => 'nullable|string|max:100',
            'log_checked_by' => 'nullable|string|max:150',
        ]);

        $data['parcels'] = json_encode(collect($data['parcels'] ?? [])
            ->filter(fn ($parcel) => collect($parcel)->filter()->isNotEmpty())
            ->values()
            ->all());
        $data['exceptions'] = json_encode($data['exceptions'] ?? []);
        $data['updated_at'] = now();

        if ($record) {
            $this->formRecords($request, 'parcel_delivery_logs')->where('id', $record)->update($data);
        } else {
            $nextId = (int) DB::table('parcel_delivery_logs')->max('id') + 1;
            $data['control_no'] = 'PDL-'.str_pad((string) $nextId, 5, '0', STR_PAD_LEFT);
            DB::table('parcel_delivery_logs')->insert($data + [
                'created_by' => $request->user()->id,
                'created_at' => now(),
            ]);
        }

        return redirect()->route('forms.parcel-delivery-log.index', $record ? ['record' => $record] : [])
            ->with('success', $record ? 'Parcel delivery log updated.' : 'Parcel delivery log saved.');
    }

    private function formValues(object $record): array
    {
        $values = (array) $record;
        $values['parcels'] = json_decode($record->parcels ?? '[]', true) ?: [];
        $values['exceptions[]'] = json_decode($record->exceptions ?? '[]', true) ?: [];

        return $values;
    }
}

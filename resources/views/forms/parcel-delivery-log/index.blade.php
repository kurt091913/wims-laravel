@extends('layouts.app')
@section('title', 'Parcel / Delivery Acceptance & Release Log')
@section('content')
<div class="mb-3 no-print"><a class="btn btn-outline-secondary btn-sm" href="{{ route('forms.index') }}">Back</a></div>
@php($exceptionOptions = ['resident_notified' => 'Resident notified', 'authority_verified' => 'Recipient identity / authority verified per policy', 'item_refused' => 'Item refused / redirected', 'damaged_noted' => 'Damaged package noted before release', 'unclaimed_escalated' => 'Unclaimed item escalated per retention policy'])
@php($selectedExceptions = old('exceptions', []))
<div class="visitor-form-shell printable-form" id="filledForm">
    <div class="visitor-form-heading text-center"><div class="fw-semibold">VALLEY VIEW TOWNSHIP - BUILDING 1</div><h2>PARCEL / DELIVERY ACCEPTANCE &amp; RELEASE LOG</h2><p>Use only if the property offers parcel holding. PMO/security is not to accept restricted, hazardous, perishable, or oversized items contrary to policy.</p></div>
    <form method="post" action="{{ $formRecord ? route('forms.parcel-delivery-log.update', $formRecord->id) : route('forms.parcel-delivery-log.store') }}">
        @csrf @if($formRecord) @method('PATCH') @endif
        <div class="visitor-document-meta"><span><strong>FORM CODE:</strong> PMO-13</span><span><strong>REVISION:</strong> 00</span><span><strong>EFFECTIVE DATE:</strong> {{ now()->format('M d, Y') }}</span><span><strong>CONTROL NO.:</strong> {{ $formRecord->control_no ?? 'Generated on save' }}</span></div>

        <section class="visitor-section">
            <h3>A. PARCEL REGISTER</h3>
            <div class="table-responsive"><table class="table table-bordered visitor-log-table parcel-register-table mb-0"><thead><tr><th>Date / time received</th><th>Unit</th><th>Courier / sender</th><th>Parcel description</th><th>Time released</th><th>Received by / claimant signature</th></tr></thead><tbody>@for($row = 0; $row < 6; $row++)<tr><td><input class="form-control" type="datetime-local" name="parcels[{{ $row }}][received_at]" value="{{ old("parcels.$row.received_at") }}"></td><td><input class="form-control" name="parcels[{{ $row }}][unit]" maxlength="100" value="{{ old("parcels.$row.unit") }}"></td><td><input class="form-control" name="parcels[{{ $row }}][courier_sender]" maxlength="200" value="{{ old("parcels.$row.courier_sender") }}"></td><td><input class="form-control" name="parcels[{{ $row }}][description]" maxlength="500" value="{{ old("parcels.$row.description") }}"></td><td><input class="form-control" type="datetime-local" name="parcels[{{ $row }}][released_at]" value="{{ old("parcels.$row.released_at") }}"></td><td><input class="form-control" name="parcels[{{ $row }}][received_by_signature]" maxlength="200" value="{{ old("parcels.$row.received_by_signature") }}"></td></tr>@endfor</tbody></table></div>
        </section>

        <section class="visitor-section">
            <h3>B. EXCEPTIONS</h3>
            <div class="permit-check-grid parcel-exception-grid">@foreach($exceptionOptions as $value => $label)<label class="form-check"><input class="form-check-input" type="checkbox" name="exceptions[]" value="{{ $value }}" @checked(in_array($value, $selectedExceptions))><span>{{ $label }}</span></label>@endforeach</div>
            <div class="visitor-detail-grid visitor-exception-grid mt-4"><label class="visitor-wide">Exception / escalation details<textarea name="exception_details" rows="2" maxlength="3000">{{ old('exception_details') }}</textarea></label><label>Shift / date<input name="shift_date" maxlength="100" value="{{ old('shift_date') }}"></label><label>Log checked by<input name="log_checked_by" maxlength="150" value="{{ old('log_checked_by') }}"></label></div>
            <p class="visitor-note mt-4">Keep parcel records only for the approved operational retention period. Avoid storing photos of labels/IDs unless necessary and authorized.</p>
        </section>
        <div class="d-flex justify-content-end mt-3 no-print"><button class="btn btn-success px-4"><x-button-icon name="save" />{{ $formRecord ? 'Save changes' : 'Save parcel log' }}</button></div>
    </form>
</div>

<div class="card shadow-sm mt-4 no-print"><div class="card-header bg-white fw-semibold">Saved parcel / delivery logs</div><div class="table-responsive"><table class="table table-hover align-middle mb-0"><thead class="table-light"><tr><th>#</th><th>Control no.</th><th>Shift / date</th><th>Log checked by</th><th>Created</th><th>Action</th></tr></thead><tbody>@forelse($records as $record)<tr><td>{{ $records->firstItem() + $loop->index }}</td><td>{{ $record->control_no ?: '—' }}</td><td>{{ $record->shift_date ?: '—' }}</td><td>{{ $record->log_checked_by ?: '—' }}</td><td>{{ \Illuminate\Support\Carbon::parse($record->created_at)->format('M j, Y') }}</td><td><a class="btn btn-sm btn-outline-success" href="{{ route('forms.parcel-delivery-log.index', ['record' => $record->id]) }}#filledForm"><x-button-icon name="view" />View</a></td></tr>@empty<tr><td colspan="6" class="text-center text-muted py-4">No parcel / delivery logs have been saved yet.</td></tr>@endforelse</tbody></table></div>@if($records->hasPages())<div class="card-body border-top">{{ $records->links() }}</div>@endif</div>

@if($formRecord)<script>document.addEventListener('DOMContentLoaded',()=>{const values=@json($formValues);for(const[name,value]of Object.entries(values)){if(name==='parcels')continue;for(const input of document.getElementsByName(name)){if(['checkbox','radio'].includes(input.type)){input.checked=Array.isArray(value)?value.map(String).includes(input.value):String(value)===input.value;}else if(value!==null&&value!==undefined){input.value=input.type==='datetime-local'?String(value).replace(' ','T').slice(0,16):value;}}}for(const[row,parcel]of (values.parcels||[]).entries()){for(const[field,value]of Object.entries(parcel)){const input=document.querySelector(`[name="parcels[${row}][${field}]"]`);if(input&&value!==null&&value!==undefined)input.value=input.type==='datetime-local'?String(value).replace(' ','T').slice(0,16):value;}}});</script>@endif
@endsection

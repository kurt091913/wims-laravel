@extends('layouts.app')
@section('title', 'Access Card / Key Issuance & Deactivation')
@section('content')
<div class="mb-3 no-print"><a class="btn btn-outline-secondary btn-sm" href="{{ route('forms.index') }}">Back</a></div>
@php($requestTypes = ['new' => 'New', 'replacement' => 'Replacement', 'temporary' => 'Temporary', 'return' => 'Return', 'deactivate' => 'Deactivate'])
@php($selectedTypes = old('request_types', []))
<div class="visitor-form-shell printable-form" id="filledForm">
    <div class="visitor-form-heading text-center"><div class="fw-semibold">VALLEY VIEW TOWNSHIP - BUILDING 1</div><h2>ACCESS CARD / KEY ISSUANCE &amp; DEACTIVATION</h2><p>All keys and credentials remain subject to the building’s access-control and key-control policy.</p></div>
    <form method="post" action="{{ $formRecord ? route('forms.access-card-key.update', $formRecord->id) : route('forms.access-card-key.store') }}">
        @csrf @if($formRecord) @method('PATCH') @endif
        <div class="visitor-document-meta"><span><strong>FORM CODE:</strong> PMO-12</span><span><strong>REVISION:</strong> 00</span><span><strong>EFFECTIVE DATE:</strong> {{ now()->format('M d, Y') }}</span><span><strong>CONTROL NO.:</strong> {{ $formRecord->control_no ?? 'Generated on save' }}</span></div>

        <section class="visitor-section">
            <h3>A. REQUEST AND VERIFICATION</h3>
            <div class="visitor-detail-grid access-card-grid">
                <label>Requester / unit<input name="requester_unit" maxlength="150" value="{{ old('requester_unit') }}" required></label>
                <label>Contact no.<input name="contact_no" maxlength="50" value="{{ old('contact_no') }}"></label>
                <div class="access-card-wide"><span class="access-card-label">Request type</span><div class="permit-nature-options">@foreach($requestTypes as $value => $label)<label class="permit-choice"><input type="checkbox" name="request_types[]" value="{{ $value }}" @checked(in_array($value, $selectedTypes))>{{ $label }}</label>@endforeach</div></div>
                <label class="access-card-wide">Reason / lost credential details<textarea name="reason_details" rows="2" maxlength="3000">{{ old('reason_details') }}</textarea></label>
                <label>ID / authority checked by<input name="id_checked_by" maxlength="150" value="{{ old('id_checked_by') }}"></label>
                <label>Date / time<input type="datetime-local" name="checked_at" value="{{ old('checked_at') }}"></label>
            </div>
        </section>

        <section class="visitor-section">
            <h3>B. CREDENTIAL ISSUE / RETURN REGISTER</h3>
            <div class="table-responsive"><table class="table table-bordered visitor-log-table access-credential-table mb-0"><thead><tr><th>Type</th><th>Card / key ID</th><th>Issued / returned</th><th>Status</th><th>Staff initials / remarks</th></tr></thead><tbody>@for($row = 0; $row < 4; $row++)<tr><td><input class="form-control" name="credentials[{{ $row }}][type]" maxlength="100" value="{{ old("credentials.$row.type") }}"></td><td><input class="form-control" name="credentials[{{ $row }}][card_key_id]" maxlength="100" value="{{ old("credentials.$row.card_key_id") }}"></td><td><input class="form-control" type="datetime-local" name="credentials[{{ $row }}][issued_returned_at]" value="{{ old("credentials.$row.issued_returned_at") }}"></td><td><input class="form-control" name="credentials[{{ $row }}][status]" maxlength="100" value="{{ old("credentials.$row.status") }}"></td><td><input class="form-control" name="credentials[{{ $row }}][staff_remarks]" maxlength="500" value="{{ old("credentials.$row.staff_remarks") }}"></td></tr>@endfor</tbody></table></div>
        </section>

        <section class="visitor-section">
            <h3>C. ACKNOWLEDGEMENT</h3>
            <p class="visitor-note text-center">I acknowledge receipt of the credential(s) listed above, will not lend or duplicate them without authorization, will report loss immediately, and will return them when required or upon move-out/termination of authorization. Applicable replacement charges must be supported by the approved schedule of fees.</p>
            <div class="visitor-detail-grid access-card-grid"><label>Deactivation completed by<input name="deactivation_completed_by" maxlength="150" value="{{ old('deactivation_completed_by') }}"></label><label>System / time<input type="datetime-local" name="system_time" value="{{ old('system_time') }}"></label><label>Replacement fee, if any<input type="number" min="0" step=".01" name="replacement_fee" value="{{ old('replacement_fee') }}"></label><label>Reference no.<input name="reference_no" maxlength="100" value="{{ old('reference_no') }}"></label></div>
        </section>

        <div class="permit-signatures">@foreach(['requester' => 'REQUESTING RESIDENT / AUTHORIZED USER', 'issuing_staff' => 'ISSUING STAFF', 'approving_officer' => 'APPROVING OFFICER'] as $role => $title)<fieldset><legend>{{ $title }}</legend><label>Printed name<input name="{{ $role }}_name" maxlength="150" value="{{ old($role.'_name') }}"></label><label>Signature<input name="{{ $role }}_signature" maxlength="150" value="{{ old($role.'_signature') }}"></label><label>Date/Time<input type="datetime-local" name="{{ $role }}_signed_at" value="{{ old($role.'_signed_at') }}"></label></fieldset>@endforeach</div>
        <div class="d-flex justify-content-end mt-3 no-print"><button class="btn btn-success px-4"><x-button-icon name="save" />{{ $formRecord ? 'Save changes' : 'Save request' }}</button></div>
    </form>
</div>

<div class="card shadow-sm mt-4 no-print"><div class="card-header bg-white fw-semibold">Saved access credential requests</div><div class="table-responsive"><table class="table table-hover align-middle mb-0"><thead class="table-light"><tr><th>#</th><th>Control no.</th><th>Requester / unit</th><th>Request type</th><th>Checked date</th><th>Action</th></tr></thead><tbody>@forelse($records as $record)<tr><td>{{ $records->firstItem() + $loop->index }}</td><td>{{ $record->control_no ?: '—' }}</td><td>{{ $record->requester_unit }}</td><td>{{ collect(json_decode($record->request_types, true) ?: [])->map(fn($type) => str($type)->replace('_', ' ')->title())->join(', ') }}</td><td>{{ $record->checked_at ? \Illuminate\Support\Carbon::parse($record->checked_at)->format('M j, Y g:i A') : '—' }}</td><td><a class="btn btn-sm btn-outline-success" href="{{ route('forms.access-card-key.index', ['record' => $record->id]) }}#filledForm"><x-button-icon name="view" />View</a></td></tr>@empty<tr><td colspan="6" class="text-center text-muted py-4">No access credential requests have been saved yet.</td></tr>@endforelse</tbody></table></div>@if($records->hasPages())<div class="card-body border-top">{{ $records->links() }}</div>@endif</div>

@if($formRecord)<script>document.addEventListener('DOMContentLoaded',()=>{const values=@json($formValues);for(const[name,value]of Object.entries(values)){if(name==='credentials')continue;for(const input of document.getElementsByName(name)){if(['checkbox','radio'].includes(input.type)){input.checked=Array.isArray(value)?value.map(String).includes(input.value):String(value)===input.value;}else if(value!==null&&value!==undefined){input.value=input.type==='datetime-local'?String(value).replace(' ','T').slice(0,16):value;}}}for(const[row,credential]of (values.credentials||[]).entries()){for(const[field,value]of Object.entries(credential)){const input=document.querySelector(`[name="credentials[${row}][${field}]"]`);if(input&&value!==null&&value!==undefined)input.value=input.type==='datetime-local'?String(value).replace(' ','T').slice(0,16):value;}}});</script>@endif
@endsection

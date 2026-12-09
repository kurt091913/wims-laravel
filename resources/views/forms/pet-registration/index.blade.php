@extends('layouts.app')
@section('title', 'Pet Registration & Owner Undertaking')
@section('content')
<div class="mb-3 no-print"><a class="btn btn-outline-secondary btn-sm" href="{{ route('forms.index') }}">Back</a></div>
@php($acknowledgements = ['health_record' => 'Required vaccination / health record submitted', 'license' => 'License / registration submitted if required', 'leash_carrier' => 'Leash / carrier and common-area rules explained', 'waste_cleanup' => 'Waste cleanup obligation acknowledged', 'nuisance_damage' => 'Noise / nuisance and damage responsibility explained', 'restricted_areas' => 'Restricted areas and elevator rules explained', 'emergency_reporting' => 'Emergency / bite / escape reporting procedure explained'])
@php($selectedAcknowledgements = old('acknowledgements', []))
@php($selectedUnitNumber = old('unit_no', $defaultUnitNo))
<div class="visitor-form-shell printable-form" id="filledForm">
    <div class="visitor-form-heading text-center"><div class="fw-semibold">VALLEY VIEW TOWNSHIP - BUILDING 1</div><h2>PET REGISTRATION &amp; OWNER UNDERTAKING</h2><p>Subject to the condominium’s approved pet policy, applicable laws, and any restrictions in governing documents.</p></div>
    <form method="post" action="{{ $formRecord ? route('forms.pet-registration.update', $formRecord->id) : route('forms.pet-registration.store') }}">
        @csrf @if($formRecord) @method('PATCH') @endif
        <div class="visitor-document-meta"><span><strong>FORM CODE:</strong> PMO-17</span><span><strong>REVISION:</strong> 00</span><span><strong>EFFECTIVE DATE:</strong> {{ now()->format('M d, Y') }}</span><span><strong>CONTROL NO.:</strong> {{ $formRecord->registration_no ?? 'Generated on save' }}</span></div>

        <section class="visitor-section">
            <h3>A. OWNER AND PET DETAILS</h3>
            <div class="visitor-detail-grid">
                <label>Unit no.<select name="unit_no" required><option value="">Select unit</option>@foreach($unitNumbers as $unitNumber)<option value="{{ $unitNumber }}" @selected((string) $selectedUnitNumber === (string) $unitNumber)>{{ $unitNumber }}</option>@endforeach</select></label><label>Owner name<input name="unit_owner_name" maxlength="150" value="{{ old('unit_owner_name') }}" required></label>
                <label>Contact no.<input name="contact_no" maxlength="50" value="{{ old('contact_no') }}"></label>
                <label>Pet name<input name="pet_name" maxlength="150" value="{{ old('pet_name') }}" required></label><label>Species / breed<input name="species_breed" maxlength="150" value="{{ old('species_breed') }}" required></label>
                <label>Color / identifying features<input name="color_features" maxlength="500" value="{{ old('color_features') }}"></label><label>Approx. weight / size<input name="weight_size" maxlength="100" value="{{ old('weight_size') }}"></label>
                <label>Age / sex<input name="age_sex" maxlength="100" value="{{ old('age_sex') }}"></label><label>Microchip / tag no.<input name="microchip_tag_no" maxlength="100" value="{{ old('microchip_tag_no') }}"></label>
                <label>Vaccination record date<input type="date" name="vaccination_record_date" value="{{ old('vaccination_record_date') }}"></label><label>Veterinarian / clinic<input name="veterinarian_clinic" maxlength="200" value="{{ old('veterinarian_clinic') }}"></label>
                <label>Emergency caretaker / phone<input name="emergency_caretaker_phone" maxlength="200" value="{{ old('emergency_caretaker_phone') }}"></label>
            </div>
        </section>

        <section class="visitor-section">
            <h3>B. REQUIRED DOCUMENTS / ACKNOWLEDGMENTS</h3>
            <div class="permit-check-grid">@foreach($acknowledgements as $value => $label)<label class="form-check"><input class="form-check-input" type="checkbox" name="acknowledgements[]" value="{{ $value }}" @checked(in_array($value, $selectedAcknowledgements))><span>{{ $label }}</span></label>@endforeach</div>
            <p class="visitor-note text-center my-4">I will keep the pet under control, promptly clean up waste, prevent unreasonable disturbance or danger, maintain required health records, and comply with the approved pet policy. This registration does not waive any restriction or create rights beyond the governing documents.</p>
            <div class="visitor-detail-grid pet-approval-grid"><label>Registration no.<input value="{{ $formRecord->registration_no ?? 'Generated on save' }}" readonly></label><div class="permit-nature"><span class="permit-nature-label">Status</span><div class="permit-nature-options">@foreach(['approved' => 'Approved', 'conditional' => 'Conditional', 'rejected' => 'Rejected'] as $value => $label)<label class="permit-choice"><input type="radio" name="status" value="{{ $value }}" @checked(old('status') === $value)>{{ $label }}</label>@endforeach</div></div><label class="visitor-wide">Conditions / renewal date<textarea name="conditions_renewal_date" rows="2" maxlength="1000">{{ old('conditions_renewal_date') }}</textarea></label></div>
        </section>

        <div class="visitor-signatures"><fieldset><legend>PET OWNER / UNIT REPRESENTATIVE</legend><label>Printed name<input name="owner_name" maxlength="150" value="{{ old('owner_name') }}"></label><label>Signature<input name="owner_signature" maxlength="150" value="{{ old('owner_signature') }}"></label><label>Date/Time<input type="datetime-local" name="owner_signed_at" value="{{ old('owner_signed_at') }}"></label></fieldset><fieldset><legend>PMO REVIEWER / APPROVER</legend><label>Printed name<input name="reviewer_name" maxlength="150" value="{{ old('reviewer_name') }}"></label><label>Signature<input name="reviewer_signature" maxlength="150" value="{{ old('reviewer_signature') }}"></label><label>Date/Time<input type="datetime-local" name="reviewer_signed_at" value="{{ old('reviewer_signed_at') }}"></label></fieldset></div>
        <div class="d-flex justify-content-end mt-3 no-print"><button class="btn btn-success px-4"><x-button-icon name="save" />{{ $formRecord ? 'Save changes' : 'Save pet registration' }}</button></div>
    </form>
</div>

<div class="card shadow-sm mt-4 no-print"><div class="card-header bg-white fw-semibold">Saved pet registrations</div><div class="table-responsive"><table class="table table-hover align-middle mb-0"><thead class="table-light"><tr><th>#</th><th>Registration no.</th><th>Owner / unit</th><th>Pet</th><th>Species / breed</th><th>Status</th><th>Action</th></tr></thead><tbody>@forelse($records as $record)<tr><td>{{ $records->firstItem() + $loop->index }}</td><td>{{ $record->registration_no ?: '—' }}</td><td>{{ $record->unit_owner_name }}<small class="d-block text-muted">{{ $record->unit_no ?: 'Unit not recorded' }}</small></td><td>{{ $record->pet_name }}</td><td>{{ $record->species_breed }}</td><td>{{ $record->status ? str($record->status)->title() : '—' }}</td><td><a class="btn btn-sm btn-outline-success" href="{{ route('forms.pet-registration.index', ['record' => $record->id]) }}#filledForm"><x-button-icon name="view" />View</a></td></tr>@empty<tr><td colspan="7" class="text-center text-muted py-4">No pet registrations have been saved yet.</td></tr>@endforelse</tbody></table></div>@if($records->hasPages())<div class="card-body border-top">{{ $records->links() }}</div>@endif</div>

@if($formRecord)<script>document.addEventListener('DOMContentLoaded',()=>{const values=@json($formValues);for(const[name,value]of Object.entries(values)){for(const input of document.getElementsByName(name)){if(['checkbox','radio'].includes(input.type)){input.checked=Array.isArray(value)?value.map(String).includes(input.value):String(value)===input.value;}else if(value!==null&&value!==undefined){input.value=input.type==='datetime-local'?String(value).replace(' ','T').slice(0,16):value;}}}});</script>@endif
@endsection

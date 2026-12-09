@extends('layouts.app')
@section('title', $formTypeLabel)
@section('content')
<style>
.approved-form { max-width: 960px; margin: 0 auto; background: #fff; border: 1px solid #cbd5e1; padding: 2rem; }
.approved-form .form-heading { border-bottom: 2px solid #14532d; margin-bottom: 1.5rem; padding-bottom: 1rem; }
@media print { .side, header, .no-print { display: none !important; } body, main { height: auto !important; overflow: visible !important; background: #fff !important; } main { padding: 0 !important; } .approved-form { max-width: none; border: 0; padding: 0; } }
</style>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 no-print"><a class="btn btn-light border" href="{{ route('forms.requests.show', $record->id) }}"><x-button-icon name="close" />Back</a><div class="d-flex gap-2"><button type="submit" form="approvedRequestForm" class="btn btn-success"><x-button-icon name="save" />Save form</button>@if($filledForm)<button type="button" class="btn btn-outline-success" onclick="window.print()"><x-button-icon name="view" />Print</button>@endif</div></div>
<section class="approved-form shadow-sm">
    <div class="form-heading text-center"><div class="fw-semibold">VALLEY VIEW TOWNSHIP - BUILDING 1</div><h1 class="h3 mb-1">{{ $formTypeLabel }}</h1><div class="text-muted">Approved request · {{ $record->reference_no }}</div></div>
    <div class="row mb-4"><div class="col-md-6"><strong>Request subject:</strong><br>{{ $record->subject }}</div><div class="col-md-6"><strong>Approved on:</strong><br>{{ $record->reviewed_at ? date('F j, Y', strtotime($record->reviewed_at)) : '—' }}</div><div class="col-12 mt-3"><strong>Request details:</strong><div class="border rounded p-3 mt-1" style="white-space:pre-wrap">{{ $record->details }}</div></div></div>
    <form id="approvedRequestForm" method="post" action="{{ route('forms.requests.fill.save', $record->id) }}">@csrf
        <div class="row g-3"><div class="col-md-6"><label class="form-label" for="applicantName">Applicant / homeowner</label><input class="form-control" id="applicantName" name="applicant_name" maxlength="150" value="{{ old('applicant_name', $formValues['applicant_name'] ?? $record->requester_name) }}" required></div><div class="col-md-6"><label class="form-label" for="unitNo">Unit</label><input class="form-control" id="unitNo" name="unit_no" maxlength="50" value="{{ old('unit_no', $formValues['unit_no'] ?? $record->requester_unit) }}"></div><div class="col-12"><label class="form-label" for="formDetails">Form details</label><textarea class="form-control" id="formDetails" name="form_details" rows="12" maxlength="10000" required placeholder="Complete the details required for this approved form.">{{ old('form_details', $formValues['form_details'] ?? '') }}</textarea></div><div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" id="acknowledged" name="acknowledged" value="1" @checked(old('acknowledged', $formValues['acknowledged'] ?? false)) required><label class="form-check-label" for="acknowledged">I confirm that the information in this completed form is correct.</label></div></div></div>
    </form>
    @if($filledForm)<div class="mt-4 pt-3 border-top text-muted small">Last saved {{ date('M j, Y g:i A', strtotime($filledForm->completed_at)) }}.</div>@endif
</section>
@endsection

@extends('layouts.app')
@section('title', 'Request Forms')
@section('content')
@php($statusLabels = ['submitted' => 'Submitted', 'under_review' => 'Under review', 'needs_information' => 'Needs information', 'approved' => 'Approved', 'rejected' => 'Rejected', 'cancelled' => 'Cancelled'])
@php($statusClasses = ['submitted' => 'text-bg-primary', 'under_review' => 'text-bg-warning', 'needs_information' => 'text-bg-info', 'approved' => 'text-bg-success', 'rejected' => 'text-bg-danger', 'cancelled' => 'text-bg-secondary'])
<div class="row g-4 mb-4">
    <div class="col-xl-7">
        <div class="card shadow-sm h-100">
            <div class="card-header bg-white"><h2 class="h5 mb-0">Submit a request</h2></div>
            <div class="card-body">
                <p class="text-muted small">Choose the request type, describe what you need, and attach any supporting document. The admin will review it and update you here.</p>
                <form method="post" action="{{ route('forms.requests.store') }}" enctype="multipart/form-data" class="row g-3">
                    @csrf
                    <div class="col-md-6"><label class="form-label" for="form_type">Request type</label><select class="form-select" id="form_type" name="form_type" required><option value="">Choose a form…</option>@foreach($formTypes as $value => $label)<option value="{{ $value }}" @selected(old('form_type') === $value)>{{ $label }}</option>@endforeach</select></div>
                    <div class="col-md-6"><label class="form-label" for="requested_for">Requested date <span class="text-muted">(optional)</span></label><input class="form-control" id="requested_for" type="date" name="requested_for" min="{{ today()->toDateString() }}" value="{{ old('requested_for') }}"></div>
                    <div class="col-12"><label class="form-label" for="subject">Subject</label><input class="form-control" id="subject" name="subject" maxlength="180" value="{{ old('subject') }}" placeholder="Example: Function room booking for a birthday" required></div>
                    <div class="col-12"><label class="form-label" for="details">Request details</label><textarea class="form-control" id="details" name="details" rows="5" maxlength="5000" required placeholder="Include the information the admin needs to assess your request.">{{ old('details') }}</textarea></div>
                    <div class="col-12"><label class="form-label" for="attachment">Supporting file <span class="text-muted">(optional: PDF, JPG, PNG; max 5 MB)</span></label><input class="form-control" id="attachment" type="file" name="attachment" accept=".pdf,image/jpeg,image/png"></div>
                    <div class="col-12 d-flex justify-content-end"><button class="btn btn-success px-4">Submit request</button></div>
                </form>
            </div>
        </div>
    </div>
    <div class="col-xl-5"><div class="card shadow-sm h-100"><div class="card-body"><h2 class="h5">What happens next?</h2><ol class="mb-0 text-muted"><li class="mb-2">Your request receives a reference number.</li><li class="mb-2">The admin reviews it and may ask for more details.</li><li class="mb-2">You will see the approval or rejection reason in <strong>My requests</strong>.</li><li>Approved requests keep their history for your reference.</li></ol></div></div></div>
</div>
<div class="card shadow-sm">
    <div class="card-header bg-white d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2"><h2 class="h5 mb-0">My requests</h2><div class="d-flex flex-wrap gap-1"><a class="btn btn-sm {{ !$status ? 'btn-primary' : 'btn-outline-primary' }}" href="{{ route('forms.index') }}">All</a>@foreach($statusLabels as $value => $label)<a class="btn btn-sm {{ $status === $value ? 'btn-primary' : 'btn-outline-secondary' }}" href="{{ route('forms.index', ['status' => $value]) }}">{{ $label }}</a>@endforeach</div></div>
    <div class="table-responsive"><table class="table table-hover align-middle mb-0"><thead class="table-light"><tr><th>Reference</th><th>Request</th><th>Requested date</th><th>Submitted</th><th>Status</th><th></th></tr></thead><tbody>@forelse($requests as $formRequest)<tr><td class="fw-semibold">{{ $formRequest->reference_no }}</td><td><div>{{ $formTypes[$formRequest->form_type] ?? $formRequest->form_type }}</div><small class="text-muted">{{ $formRequest->subject }}</small></td><td>{{ $formRequest->requested_for ? \Illuminate\Support\Carbon::parse($formRequest->requested_for)->format('M j, Y') : '—' }}</td><td>{{ \Illuminate\Support\Carbon::parse($formRequest->created_at)->format('M j, Y') }}</td><td><span class="badge {{ $statusClasses[$formRequest->status] ?? 'text-bg-secondary' }}">{{ $statusLabels[$formRequest->status] ?? $formRequest->status }}</span></td><td><a class="btn btn-sm btn-outline-primary" href="{{ route('forms.requests.show', $formRequest->id) }}">View</a></td></tr>@empty<tr><td colspan="6" class="text-center text-muted py-4">No requests found.</td></tr>@endforelse</tbody></table></div>
    @if($requests->hasPages())<div class="card-body border-top">{{ $requests->links() }}</div>@endif
</div>
@endsection

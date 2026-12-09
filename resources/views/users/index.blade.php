@extends('layouts.app')
@section('title', auth()->user()->hasRole('president') ? 'Homeowners Management' : 'User Management')
@section('content')
@if(auth()->user()->hasRole('admin'))
<div class="d-flex justify-content-end mb-3"><a class="btn btn-success" href="{{ route('users.create') }}"><x-button-icon name="plus" />Add New Account</a></div>
@endif
<div class="card shadow-sm">
    <div class="card-header bg-white fw-semibold">{{ auth()->user()->hasRole('president') ? 'Homeowners Management' : 'List of Users' }}</div>
    <div class="table-responsive"><table data-table-tools class="table table-bordered table-hover align-middle mb-0 user-list-table">
        <thead><tr><th>#</th><th>Name</th><th>Email</th><th>Role</th><th>Phone</th><th>Assigned Building</th><th>{{ auth()->user()->hasRole('president') ? 'Payment Status' : 'Account Status' }}</th>@if(auth()->user()->hasRole('admin'))<th>Action</th>@endif</tr></thead>
        <tbody>@forelse($users as $u)<tr>
            <td>{{ $loop->iteration }}</td><td class="fw-semibold">{{ $u->name }}</td><td>{{ $u->email }}</td><td>{{ ucfirst($u->role) }}</td><td>{{ $u->phone ?: '—' }}</td><td>{{ $u->assigned_building ?: '—' }}</td>
            @if(auth()->user()->hasRole('president'))
                @php($history = $paymentHistory->get($u->id, collect()))
                <td><button type="button" class="btn btn-sm {{ $history->contains(fn ($payment) => in_array($payment['status'], ['Unpaid', 'Overdue'])) ? 'btn-outline-warning' : 'btn-outline-success' }} payment-history-button" data-bs-toggle="modal" data-bs-target="#paymentHistoryModal" data-homeowner="{{ $u->name }}" data-history='@json($history)'>{{ $history->contains(fn ($payment) => in_array($payment['status'], ['Unpaid', 'Overdue'])) ? 'View unpaid payment' : 'View payment history' }}</button></td>
            @else
                <td><span class="badge {{ $u->is_active ? 'badge-status-completed' : 'badge-status-cancelled' }}">{{ $u->is_active ? 'Active' : 'Disabled' }}</span></td>
            @endif
            @if(auth()->user()->hasRole('admin'))<td><div class="d-flex flex-wrap gap-1"><a class="btn btn-sm btn-outline-success d-inline-flex align-items-center gap-1" href="{{ route('users.edit', $u) }}" aria-label="Edit {{ $u->name }}"><x-button-icon name="view" /><span>Edit</span></a>@if(auth()->id() !== $u->id)<form method="post" action="{{ route('users.status.toggle', $u) }}" onsubmit="return confirm('Are you sure you want to {{ $u->is_active ? 'disable' : 'enable' }} this account?')">@csrf @method('PATCH')<button class="btn btn-sm btn-outline-{{ $u->is_active ? 'danger' : 'success' }}">{{ $u->is_active ? 'Disable' : 'Enable' }}</button></form>@endif</div></td>@endif
        </tr>@empty<tr><td colspan="{{ auth()->user()->hasRole('admin') ? 8 : 7 }}" class="text-center text-muted py-4">No users found.</td></tr>@endforelse</tbody>
    </table></div>
</div>
@if(auth()->user()->hasRole('president'))
<div class="modal fade" id="paymentHistoryModal" tabindex="-1" aria-labelledby="paymentHistoryTitle" aria-hidden="true"><div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">
    <div class="modal-header"><div><h2 class="modal-title fs-5" id="paymentHistoryTitle">Payment History</h2><p class="small text-muted mb-0" id="paymentHistoryHomeowner"></p></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
    <div class="modal-body p-0"><div class="table-responsive"><table class="table align-middle mb-0"><thead class="table-light"><tr><th>Month</th><th>Category</th><th>Amount</th><th>Due</th><th>Payment Status</th><th>Paid At</th><th>Recorded By</th></tr></thead><tbody id="paymentHistoryRows"></tbody></table></div></div>
    <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button></div>
</div></div></div>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const rows = document.getElementById('paymentHistoryRows');
    const escapeHtml = value => { const element = document.createElement('div'); element.textContent = value ?? ''; return element.innerHTML; };
    document.querySelectorAll('.payment-history-button').forEach(button => button.addEventListener('click', () => {
        const history = JSON.parse(button.dataset.history || '[]');
        document.getElementById('paymentHistoryHomeowner').textContent = button.dataset.homeowner;
        rows.innerHTML = history.length ? history.map(payment => `<tr><td>${escapeHtml(payment.month)}</td><td>${escapeHtml(payment.category)}</td><td>₱${escapeHtml(payment.amount)}</td><td>${escapeHtml(payment.due_date)}</td><td><span class="badge ${payment.status === 'Overdue' ? 'text-bg-danger' : (payment.status === 'Unpaid' ? 'badge-status-review' : 'badge-status-completed')}">${escapeHtml(payment.status)}</span></td><td>${escapeHtml(payment.paid_at || '—')}</td><td>${escapeHtml(payment.recorded_by || '—')}</td></tr>`).join('') : '<tr><td colspan="7" class="text-center text-muted py-4">No payment history found.</td></tr>';
    }));
});
</script>
@endif
@endsection

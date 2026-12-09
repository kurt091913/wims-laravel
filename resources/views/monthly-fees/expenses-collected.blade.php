@extends('layouts.app')
@section('title','Expenses Report')
@section('content')
@php
    $formLines = old('lines', array_fill(0, 5, ['description' => '', 'amount' => '']));
    $purposeLabels = ['janitorial' => 'Janitorial', 'activity' => 'Activity', 'event' => 'Event', 'other' => 'Other'];
@endphp
<style>
.cash-flow-report { max-width: 900px; margin: 0 auto; border: 2px solid #334155; background: #fff; padding: 2rem; }
.cash-flow-report .report-heading { letter-spacing: .08em; }
.cash-flow-report .signature-line { min-height: 4.5rem; border-bottom: 1px solid #334155; }
.report-signatures { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 2rem; margin-top: 3rem; }
.expenses-report-modal-header { position: relative; }
.expenses-report-close { position: absolute; top: .9rem; right: 1rem; }
.expense-total { font-size: 1.35rem; font-weight: 700; }
@media print {
    .side, header, .no-print, main > .d-flex, main > .card, main > .alert { display: none !important; }
    body, main { height: auto !important; overflow: visible !important; background: #fff !important; }
    main { padding: 0 !important; }
    .cash-flow-report { max-width: none; border: 0; padding: 0; box-shadow: none; }
    .modal.printable-form { position: static !important; display: block !important; overflow: visible !important; }
    .modal.printable-form .modal-dialog { max-width: none !important; margin: 0 !important; }
    .modal.printable-form .modal-content { border: 0 !important; box-shadow: none !important; }
    .modal-backdrop { display: none !important; }
    .report-signatures { grid-template-columns: repeat(2, minmax(0, 1fr)) !important; }
}
</style>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 no-print">
    <a class="btn btn-light border" href="{{ route('monthly-fees.index') }}"><x-button-icon name="close" />Back</a>
</div>

@if($canManageExpenses)
<div class="card shadow-sm mb-4 no-print">
    <div class="card-header bg-white fw-semibold">Create Expenses Collected Report</div>
    <div class="card-body">
        <div class="alert alert-light border small"><div class="row g-2"><div class="col-md-4">Total Amount Fund Collected: <strong>₱{{ number_format($collectedFunds, 2) }}</strong></div><div class="col-md-4">Activity Expenses: <strong>−₱{{ number_format($totalExpenses, 2) }}</strong></div><div class="col-md-4">Available Funds: <strong>₱{{ number_format(max(0, $availableFunds), 2) }}</strong></div></div><div class="mt-2">This available community fund is the budget for the expense report. The total of all expense lines is deducted immediately when saved.</div></div>
        <form method="post" action="{{ route('monthly-fees.expenses-collected.store') }}" id="expensesCollectedForm">@csrf
            <div class="row g-3 mb-3">
                <div class="col-md-4"><label class="form-label" for="expenseDate">Date</label><input class="form-control" id="expenseDate" type="date" name="expense_date" value="{{ old('expense_date', now()->toDateString()) }}" required></div>
                <div class="col-md-4"><label class="form-label" for="expensePurpose">Purpose</label><select class="form-select" id="expensePurpose" name="purpose" required>@foreach($purposeLabels as $value => $label)<option value="{{ $value }}" @selected(old('purpose') === $value)>{{ $label }}</option>@endforeach</select></div>
                <div class="col-md-4 d-none" id="otherPurposeField"><label class="form-label" for="otherPurpose">Other purpose</label><input class="form-control" id="otherPurpose" name="other_purpose" maxlength="120" value="{{ old('other_purpose') }}"></div>
                <div class="col-md-6"><label class="form-label">Prepared by / Transacted by</label><div class="form-control bg-light">{{ auth()->user()->name }}</div></div>
            </div>
            <div class="table-responsive"><table class="table table-bordered align-middle mb-2" id="expenseLinesTable"><thead class="table-light"><tr><th>Description</th><th class="text-end" style="width: 220px">Amount</th><th class="text-center" style="width: 72px">Action</th></tr></thead><tbody>
                @foreach($formLines as $index => $line)<tr><td><input class="form-control" name="lines[{{ $index }}][description]" value="{{ $line['description'] ?? '' }}" maxlength="255"></td><td><input class="form-control expense-line-amount text-end" name="lines[{{ $index }}][amount]" type="number" min="0.01" step="0.01" value="{{ $line['amount'] ?? '' }}"></td><td class="text-center"><button type="button" class="btn btn-sm btn-outline-danger remove-expense-line" title="Remove line" aria-label="Remove line"><x-button-icon name="close" /></button></td></tr>@endforeach
            </tbody></table></div>
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3"><button type="button" class="btn btn-outline-success" id="addExpenseLine"><x-button-icon name="plus" />Add Line</button><div class="text-end"><div class="small text-muted text-uppercase">Total Amount</div><output class="expense-total" id="expenseTotal">₱0.00</output></div></div>
            <div class="mt-3"><button class="btn btn-success"><x-button-icon name="save" />Save Expenses Collected Report</button></div>
        </form>
    </div>
</div>
@endif

@if($report)
<div class="modal fade printable-form" id="expensesCollectedModal" tabindex="-1" aria-labelledby="expensesCollectedModalTitle" aria-hidden="true"><div class="modal-dialog modal-xl modal-dialog-scrollable"><div class="modal-content"><div class="modal-header expenses-report-modal-header no-print"><h2 class="modal-title fs-5" id="expensesCollectedModalTitle">Expenses Collected Report</h2><button type="button" class="btn btn-sm btn-success ms-auto me-4" onclick="window.print()"><x-button-icon name="view" />Print</button><button type="button" class="btn-close expenses-report-close" data-bs-dismiss="modal" aria-label="Close"></button></div><div class="modal-body">
<section class="cash-flow-report shadow-sm">
    <div class="text-center mb-4"><div class="small fw-semibold">VALLEY VIEW TOWNSHIP</div><h1 class="h3 report-heading mb-1">CASH FLOW</h1><div class="text-muted">EXPENSES COLLECTED REPORT</div></div>
    <div class="row g-3 mb-4"><div class="col-md-4"><div class="small text-uppercase text-muted">Date</div><strong>{{ \Illuminate\Support\Carbon::parse($report->expense_date)->format('F j, Y') }}</strong></div><div class="col-md-5"><div class="small text-uppercase text-muted">Purpose</div><strong>{{ $report->purpose === 'other' ? $report->other_purpose : $purposeLabels[$report->purpose] }}</strong></div><div class="col-md-3 text-md-end"><div class="small text-uppercase text-muted">Total Amount</div><strong class="expense-total">₱{{ number_format($report->total_amount, 2) }}</strong></div></div>
    <div class="row g-2 small border-top border-bottom py-2 mb-4"><div class="col-md-4">Fund collected: <strong>₱{{ number_format($collectedFunds, 2) }}</strong></div><div class="col-md-4">Activity expenses: <strong>−₱{{ number_format($totalExpenses, 2) }}</strong></div><div class="col-md-4 text-md-end">Available funds: <strong>₱{{ number_format(max(0, $availableFunds), 2) }}</strong></div></div>
    <div class="table-responsive"><table class="table table-bordered align-middle"><thead class="table-light"><tr><th>Description</th><th class="text-end">Amount</th></tr></thead><tbody>@foreach($lines as $line)<tr><td>{{ $line->description }}</td><td class="text-end">₱{{ number_format($line->amount, 2) }}</td></tr>@endforeach</tbody><tfoot><tr><th class="text-end">Total Amount</th><th class="text-end">₱{{ number_format($report->total_amount, 2) }}</th></tr></tfoot></table></div>
    <div class="report-signatures"><div><div class="signature-line"></div><div class="small mt-2">Prepared by / Transacted by: <strong>{{ $report->prepared_by }}</strong></div></div><div><div class="signature-line"></div><div class="small mt-2">Attested by: Treasurer</div></div><div><div class="signature-line"></div><div class="small mt-2">Approved by: President</div></div></div>
</section>
</div></div></div></div>
@endif

<div class="card shadow-sm mt-4 no-print">
    <div class="card-header bg-white fw-semibold">Saved Expenses Reports</div>
    <div class="table-responsive"><table class="table align-middle mb-0">
        <thead><tr><th>#</th><th>Date</th><th>Purpose</th><th>Prepared by</th><th class="text-end">Total Amount</th><th>Signed Form</th><th class="text-end">Action</th></tr></thead>
        <tbody>
            @forelse($reports as $item)
            <tr>
                <td data-row-number>{{ $reports->firstItem() + $loop->index }}</td>
                <td>{{ \Illuminate\Support\Carbon::parse($item->expense_date)->format('M j, Y') }}</td>
                <td>{{ $item->purpose === 'other' ? $item->other_purpose : $purposeLabels[$item->purpose] }}</td>
                <td>{{ $item->prepared_by }}</td>
                <td class="text-end">₱{{ number_format($item->total_amount, 2) }}</td>
                <td><div class="d-flex flex-wrap align-items-center gap-1">
                    @if($item->photo_id)
                    <button type="button" class="btn btn-sm btn-outline-success expense-photo-button" data-bs-toggle="modal" data-bs-target="#expensePhotoModal" data-image-url="{{ route('evidence.show', $item->photo_id) }}" data-image-title="Expense report photo"><x-button-icon name="view" />View</button>
                    @else
                    <span class="text-muted">—</span>
                    @endif
                    @if($canManageExpenses)
                    <form method="post" action="{{ route('monthly-fees.expenses-collected.photo.store', $item->id) }}" enctype="multipart/form-data" class="d-inline-flex align-items-center gap-1">
                        @csrf
                        <input class="form-control form-control-sm" type="file" name="photo" accept="image/jpeg,image/png,image/webp" aria-label="{{ $item->photo_id ? 'Replace' : 'Attach' }} expense report photo" required>
                        <button class="btn btn-sm btn-outline-secondary" title="{{ $item->photo_id ? 'Replace photo' : 'Attach photo' }}"><x-button-icon name="photo" />{{ $item->photo_id ? 'Replace' : 'Attach' }}</button>
                    </form>
                    @endif
                </div></td>
                <td class="text-end"><a class="btn btn-sm btn-outline-success" href="{{ route('monthly-fees.expenses-collected', ['expense' => $item->id]) }}"><x-button-icon name="view" />View / Print</a></td>
            </tr>
            @empty
            <tr><td colspan="7" class="text-center text-muted py-4">No expense reports recorded.</td></tr>
            @endforelse
        </tbody>
    </table></div>
    @if($reports->hasPages())
    <div class="card-body border-top">{{ $reports->links() }}</div>
    @endif
</div>

<div class="modal fade" id="expensePhotoModal" tabindex="-1" aria-labelledby="expensePhotoModalTitle" aria-hidden="true"><div class="modal-dialog modal-lg modal-dialog-centered"><div class="modal-content"><div class="modal-header"><h2 class="modal-title fs-5" id="expensePhotoModalTitle">Expense Report Photo</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div><div class="modal-body text-center"><img id="expensePhotoImage" class="img-fluid rounded" alt=""></div></div></div></div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const purpose = document.getElementById('expensePurpose');
    if (purpose) {
        const otherPurpose = document.getElementById('otherPurposeField');
        const linesBody = document.querySelector('#expenseLinesTable tbody');
        const total = document.getElementById('expenseTotal');
        const updatePurpose = () => { const other = purpose.value === 'other'; otherPurpose.classList.toggle('d-none', !other); otherPurpose.querySelector('input').required = other; };
        const updateTotal = () => { const value = [...document.querySelectorAll('.expense-line-amount')].reduce((sum, input) => sum + (Number.parseFloat(input.value) || 0), 0); total.textContent = `₱${value.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`; };
        const lineTemplate = index => `<tr><td><input class="form-control" name="lines[${index}][description]" maxlength="255"></td><td><input class="form-control expense-line-amount text-end" name="lines[${index}][amount]" type="number" min="0.01" step="0.01"></td><td class="text-center"><button type="button" class="btn btn-sm btn-outline-danger remove-expense-line" title="Remove line" aria-label="Remove line">×</button></td></tr>`;
        purpose.addEventListener('change', updatePurpose);
        document.getElementById('addExpenseLine').addEventListener('click', () => { linesBody.insertAdjacentHTML('beforeend', lineTemplate(linesBody.rows.length)); updateTotal(); });
        linesBody.addEventListener('input', updateTotal);
        linesBody.addEventListener('click', event => { if (event.target.closest('.remove-expense-line') && linesBody.rows.length > 1) { event.target.closest('tr').remove(); updateTotal(); } });
        updatePurpose(); updateTotal();
    }
    const reportModal = document.getElementById('expensesCollectedModal');
    if (reportModal) bootstrap.Modal.getOrCreateInstance(reportModal).show();
    document.querySelectorAll('.expense-photo-button').forEach(button => button.addEventListener('click', () => { const image = document.getElementById('expensePhotoImage'); image.src = button.dataset.imageUrl; image.alt = button.dataset.imageTitle; document.getElementById('expensePhotoModalTitle').textContent = button.dataset.imageTitle; }));
    document.getElementById('expensePhotoModal').addEventListener('hidden.bs.modal', () => document.getElementById('expensePhotoImage').removeAttribute('src'));
});
</script>
@endsection

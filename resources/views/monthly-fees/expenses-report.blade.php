@extends('layouts.app')
@section('title','Monthly Expenses Report')
@section('content')
<style>
.expense-report { max-width: 920px; margin: 0 auto; border: 2px solid #334155; background: #fff; padding: 2rem; }
.expense-report .report-title { letter-spacing: .08em; }
.expense-report .report-total { min-width: 12rem; border-bottom: 2px solid #334155; font-size: 1.5rem; font-weight: 700; }
.expense-report .signature-line { min-height: 5rem; border-bottom: 1px solid #334155; }
@media print { .side, header, .no-print { display: none !important; } body, main { height: auto !important; overflow: visible !important; background: #fff !important; } main { padding: 0 !important; } .expense-report { max-width: none; border: 0; padding: 0; box-shadow: none; } }
</style>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 no-print"><a class="btn btn-light border" href="{{ route('monthly-fees.index') }}"><x-button-icon name="close" />Back</a><div class="d-flex gap-2"><form method="get" class="d-flex gap-2"><label class="visually-hidden" for="reportMonth">Month</label><input class="form-control" id="reportMonth" type="month" name="month" value="{{ $month }}"><button class="btn btn-outline-success">View</button></form><button class="btn btn-success" onclick="window.print()"><x-button-icon name="view" />Print Report</button></div></div>
<section class="expense-report shadow-sm">
    <div class="text-center mb-4"><div class="small fw-semibold">VALLEY VIEW TOWNSHIP - BUILDING 1</div><h1 class="h3 report-title mb-1">MONTHLY EXPENSES REPORT</h1><div class="text-muted">Cash Flow · {{ $monthLabel }}</div></div>
    <div class="row align-items-end mb-4"><div class="col-md-7"><div class="text-uppercase small text-muted">Expenses Breakdown</div><div class="fw-semibold">Community activities and operating expenses</div></div><div class="col-md-5 text-md-end"><div class="text-uppercase small text-muted">Total Amount</div><div class="report-total ms-md-auto">₱{{ number_format($totalExpenses, 2) }}</div></div></div>
    <div class="table-responsive"><table class="table table-bordered align-middle"><thead class="table-light"><tr><th>Date</th><th>Purpose</th><th>Expenses Breakdown</th><th class="text-end">Amount</th></tr></thead><tbody>@forelse($expenses as $expense)<tr><td>{{ date('M j, Y', strtotime($expense->activity_date)) }}</td><td>{{ $expense->title }}</td><td>{{ $expense->description ?: '—' }}</td><td class="text-end">₱{{ number_format($expense->cost, 2) }}</td></tr>@empty<tr><td colspan="4" class="text-center text-muted py-4">No expenses recorded for this month.</td></tr>@endforelse</tbody><tfoot><tr><th colspan="3" class="text-end">Total Expenses</th><th class="text-end">₱{{ number_format($totalExpenses, 2) }}</th></tr></tfoot></table></div>
    <div class="row g-4 mt-4"><div class="col-md-4"><div class="signature-line"></div><div class="small mt-2">Prepared by: Secretary</div></div><div class="col-md-4"><div class="signature-line"></div><div class="small mt-2">Attested by: Treasurer</div></div><div class="col-md-4"><div class="signature-line"></div><div class="small mt-2">Approved by: President</div></div></div>
</section>
@endsection

@extends('layouts.admin')

@section('content')
@php($canDeleteDirectPayments = auth()->user()->canAdmin('direct-payments.delete'))
<div class="mx-auto max-w-7xl space-y-5">
    <header>
        <p class="kicker">Finance</p>
        <h1 class="section-title">Direct payment report</h1>
        <p class="mt-1 text-sm text-ink/55">Auction entry-fee payments made with Direct Pay &amp; Place Bid. These are not wallet deposits.</p>
    </header>

    <form method="GET" action="{{ route('admin.direct-payments.index') }}" class="card grid gap-3 p-4 sm:grid-cols-2 lg:grid-cols-5">
        <div>
            <label class="label" for="direct-from">From</label>
            <input class="field" id="direct-from" type="date" name="from" value="{{ $filters['from'] }}">
        </div>
        <div>
            <label class="label" for="direct-to">To</label>
            <input class="field" id="direct-to" type="date" name="to" value="{{ $filters['to'] }}">
        </div>
        <div>
            <label class="label" for="direct-customer">Customer</label>
            <input class="field" id="direct-customer" name="customer" value="{{ $filters['customer'] }}" placeholder="Name, phone, or email">
        </div>
        <div>
            <label class="label" for="direct-auction">Auction</label>
            <input class="field" id="direct-auction" name="auction" value="{{ $filters['auction'] }}" placeholder="Auction name or reference">
        </div>
        <div>
            <label class="label" for="direct-status">Status</label>
            <select class="field" id="direct-status" name="status">
                <option value="">All statuses</option>
                <option value="pending" @selected($filters['status'] === 'pending')>Pending</option>
                <option value="delivered" @selected($filters['status'] === 'delivered')>Bid delivered</option>
                <option value="failed" @selected($filters['status'] === 'failed')>Failed or discrepancy</option>
                <option value="refund_review" @selected($filters['status'] === 'refund_review')>Refund review</option>
            </select>
        </div>
        <div class="flex gap-2 sm:col-span-2 lg:col-span-5">
            <button class="btn btn-primary" type="submit">Filter</button>
            <a class="btn btn-ghost" href="{{ route('admin.direct-payments.index') }}">Clear</a>
        </div>
    </form>

    @if ($canDeleteDirectPayments)
        <form method="POST" action="{{ route('admin.direct-payments.bulk-delete') }}" onsubmit="return confirm('Permanently delete the selected resolved direct-payment records? This removes their payment details from the report. Pending, disputed, and refund-review payments cannot be deleted. An audit entry will remain.');">
            @csrf
            <div class="flex flex-wrap items-center gap-3 rounded-2xl border border-rose-200 bg-rose-50 p-3 text-sm text-rose-900">
                <label class="inline-flex items-center gap-2 font-semibold">
                    <input type="checkbox" @change="document.querySelectorAll('[data-direct-payment-row]:not(:disabled)').forEach((box) => { box.checked = $event.target.checked; })">
                    Select all resolved rows
                </label>
                <button class="btn btn-danger" type="submit">Permanently delete selected</button>
                <span class="text-xs">Pending, disputed and refund-review rows are protected.</span>
            </div>
            <div class="mt-3 table-wrap overflow-x-auto rounded-2xl border border-line bg-white">
                @include('admin.finance.partials.direct-payment-table', ['payments' => $payments, 'canDeleteDirectPayments' => true])
            </div>
            <div class="mt-4">{{ $payments->links() }}</div>
        </form>
    @else
        <div class="table-wrap overflow-x-auto rounded-2xl border border-line bg-white">
            @include('admin.finance.partials.direct-payment-table', ['payments' => $payments, 'canDeleteDirectPayments' => false])
        </div>
        <div class="mt-4">{{ $payments->links() }}</div>
    @endif
</div>
@endsection

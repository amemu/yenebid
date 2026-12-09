@extends('layouts.admin')
@section('content')
<div class="mx-auto max-w-6xl">
    <a class="text-sm font-semibold text-brand" href="{{ route('admin.payments.index') }}">← Deposits</a>
    <div class="mt-3 flex flex-wrap items-start justify-between gap-4">
        <div>
            <p class="kicker">Payment reference</p>
            <h1 class="section-title font-mono">{{ $payment->reference }}</h1>
            <div class="mt-2">@include('partials.status', ['status' => $payment->status])</div>
        </div>
        <div class="flex flex-wrap gap-2">
            @if ($payment->status === 'pending_review' && $payment->method?->driver === 'manual')
                <form method="POST" action="{{ route('admin.payments.approve', $payment) }}">@csrf<button class="btn btn-mint" type="submit">Verify and credit</button></form>
                <form method="POST" action="{{ route('admin.payments.reject', $payment) }}" class="flex gap-2">@csrf<input class="field" name="reason" placeholder="Rejection reason" required><button class="btn btn-danger" type="submit">Reject</button></form>
            @endif
            @if ($payment->status !== 'deleted' && ($payment->payload['purpose'] ?? '') !== 'auction_entry_fee')
                <form method="POST" action="{{ route('admin.payments.delete', $payment) }}" onsubmit="return confirm('Mark this deposit deleted? A credited amount will be reversed from available funds; audit history remains.');">
                    @csrf @method('DELETE')<button class="btn btn-danger" type="submit">Delete deposit</button>
                </form>
            @endif
        </div>
    </div>

    <div class="mt-6 grid gap-5 lg:grid-cols-2">
        <section class="card space-y-4 p-5">
            <h2 class="text-lg font-bold">Payment information</h2>
            @if (($payment->payload['purpose'] ?? '') === 'auction_entry_fee')
                <p class="rounded-xl bg-brand-soft p-3 text-sm font-semibold text-brand">Direct auction entry fee — no wallet credit or debit.</p>
                <p class="text-sm">Auction: {{ $payment->payload['auction_reference'] ?? '—' }} · Sealed bid: {{ $payment->payload['bid_amount'] ?? '—' }} ETB · Bid reference: {{ $payment->payload['bid_reference'] ?? 'Not recorded yet' }}</p>
                @if (! empty($payment->payload['refund_required']))
                    <p class="rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm font-bold text-amber-900" role="alert">Refund review required: payment was confirmed but no bid was recorded. {{ $payment->payload['bid_error'] ?? '' }}</p>
                @endif
            @endif
            <dl class="grid gap-3 sm:grid-cols-2">
                <div><dt class="label">Amount</dt><dd class="font-semibold">{{ money($payment->amount) }} {{ $payment->currency }}</dd></div>
                <div><dt class="label">Charged amount</dt><dd>{{ money($payment->charged_amount) }}</dd></div>
                <div><dt class="label">Method</dt><dd>{{ $payment->method?->name ?? 'DELETED' }}</dd></div>
                <div><dt class="label">Provider reference</dt><dd class="break-all">{{ $payment->provider_reference ?? '—' }}</dd></div>
                <div><dt class="label">Initiated</dt><dd>{{ $payment->created_at?->format('d M Y H:i:s') }}</dd></div>
                <div><dt class="label">Verified / credited</dt><dd>{{ $payment->verified_at?->format('d M Y H:i:s') ?? '—' }}</dd></div>
                <div><dt class="label">Verified by admin ID</dt><dd>{{ $payment->verified_by ?? '—' }}</dd></div>
                <div><dt class="label">Last updated</dt><dd>{{ $payment->updated_at?->format('d M Y H:i:s') }}</dd></div>
            </dl>
            <div><dt class="label">Processing / failure details</dt><dd class="whitespace-pre-wrap">{{ $payment->failure_reason ?: 'No error recorded.' }}</dd></div>
            @if (filled($payment->payload['deleted_from_status'] ?? null))
                <p class="rounded-xl bg-paper p-3 text-sm">Original status: {{ $payment->payload['deleted_from_status'] }}. Deleted at {{ $payment->payload['deleted_at'] ?? '—' }}.</p>
            @endif
        </section>
        <section class="card space-y-4 p-5">
            <h2 class="text-lg font-bold">Participant</h2>
            <dl class="grid gap-3 sm:grid-cols-2">
                <div><dt class="label">Full name</dt><dd>{{ $payment->user?->name ?? 'DELETED' }}</dd></div>
                <div><dt class="label">Participant ID</dt><dd>{{ $payment->user_id }}</dd></div>
                <div><dt class="label">Username</dt><dd>{{ $payment->user?->username ?? '—' }}</dd></div>
                <div><dt class="label">Email</dt><dd>{{ $payment->user?->email ?? '—' }}</dd></div>
                <div><dt class="label">Phone</dt><dd>{{ $payment->user?->phone ?? '—' }}</dd></div>
            </dl>
        </section>
    </div>

    <section class="card mt-5 p-5">
        <h2 class="text-lg font-bold">Wallet credit and reversal history</h2>
        <div class="table-wrap mt-3 overflow-x-auto"><table class="data-table">
            <thead><tr><th>Wallet reference</th><th>Type</th><th>Direction</th><th>Amount</th><th>Balance after</th><th>Initiated</th></tr></thead>
            <tbody>
                @forelse ($walletTransactions as $transaction)
                    <tr><td class="font-mono text-xs">{{ $transaction->reference }}</td><td>{{ str_replace('_', ' ', ucfirst($transaction->type)) }}</td><td>{{ ucfirst($transaction->direction) }}</td><td>{{ money($transaction->amount) }} {{ $transaction->currency }}</td><td>{{ money($transaction->balance_after) }}</td><td>{{ $transaction->created_at?->format('d M Y H:i:s') }}</td></tr>
                @empty
                    <tr><td colspan="6" class="text-ink/50">No wallet transaction is linked to this payment.</td></tr>
                @endforelse
            </tbody>
        </table></div>
    </section>
</div>
@endsection

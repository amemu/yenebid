@extends('layouts.app')
@section('content')
<div class="mx-auto max-w-xl px-4 py-10">
    <div class="card p-6">
        <p class="kicker">{{ $payment->reference }}</p>
        <h1 class="mt-2 font-display text-3xl">{{ ($payment->payload['purpose'] ?? '') === 'auction_entry_fee' ? 'Auction entry fee' : 'Deposit' }} {{ money($payment->amount) }}</h1>
        @if (($payment->payload['purpose'] ?? '') === 'auction_entry_fee')
            <p class="mt-3 text-sm text-ink/60">This payment goes directly to the auction entry fee. It does not add or deduct wallet funds.</p>
            <p class="mt-2 text-sm font-semibold">{{ $payment->payload['bid_reference'] ?? 'Bid not recorded yet' }}</p>
            @if (filled($payment->payload['bid_error'] ?? null))
                <p class="mt-2 text-sm text-rose-700">Payment confirmed; bid not placed. Contact support for refund review. {{ $payment->payload['bid_error'] }}</p>
            @endif
        @endif
        @include('partials.status', ['status' => $payment->status])
        <dl class="mt-4 space-y-2 text-sm">
            <div class="flex justify-between"><dt>Method</dt><dd>{{ $payment->method->name }}</dd></div>
            <div class="flex justify-between"><dt>Fee</dt><dd>{{ money($payment->fee) }}</dd></div>
            <div class="flex justify-between"><dt>Charged amount</dt><dd>{{ money($payment->charged_amount) }}</dd></div>
            <div class="flex justify-between"><dt>Provider reference</dt><dd>{{ $payment->provider_reference ?: 'Pending' }}</dd></div>
        </dl>
        @if ($payment->failure_reason)<p class="mt-4 text-sm text-rose-700">{{ $payment->failure_reason }}</p>@endif
        <a class="btn btn-ghost mt-6" href="{{ route('wallet.index') }}">Back to wallet</a>
    </div>
</div>
@endsection

@extends('layouts.app')
@section('content')
<div class="mx-auto max-w-xl px-4 py-10">
    <div class="card p-6">
        <h1 class="font-display text-3xl">Bank transfer instructions</h1>
        <p class="mt-3 text-sm text-stone-600">{{ $bank }}</p>
        <p class="mt-4">Transfer <strong>{{ money($payment->charged_amount) }}</strong> and keep reference <strong>{{ $payment->provider_reference }}</strong>.</p>
        <p class="mt-2 text-sm">Your wallet will show {{ money($payment->amount) }} only after an administrator verifies this transfer. Deposit {{ $payment->reference }}.</p>
        <a class="btn btn-primary mt-6" href="{{ route('wallet.deposits.show', $payment) }}">View status</a>
    </div>
</div>
@endsection

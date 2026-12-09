@extends('layouts.app')
@section('content')
<div class="mx-auto max-w-xl px-4 py-10">
    <form class="card space-y-4 p-6" method="POST" action="{{ route('payments.sandbox.confirm', $payment) }}">
        @csrf
        <input type="hidden" name="checkout_token" value="{{ $payment->checkout_token }}">
        <p class="kicker">Sandbox checkout</p>
        <h1 class="font-display text-3xl">Confirm a test payment</h1>
        <p class="text-sm text-stone-600">This screen is available only while the application environment is local or testing. Choosing Pay asks the server to verify the stored amount. The wallet is credited by that server check, not by this page claiming success on its own.</p>
        <dl class="text-sm">
            <div class="flex justify-between"><dt>Wallet credit</dt><dd>{{ money($payment->amount) }}</dd></div>
            <div class="flex justify-between"><dt>Fee</dt><dd>{{ money($payment->fee) }}</dd></div>
            <div class="flex justify-between"><dt>Charged</dt><dd>{{ money($payment->charged_amount) }}</dd></div>
        </dl>
        <button class="btn btn-mint w-full" name="decision" value="pay" type="submit">Pay {{ money($payment->charged_amount) }}</button>
        <button class="btn btn-ghost w-full" name="decision" value="cancel" type="submit">Cancel</button>
    </form>
</div>
@endsection

@extends('layouts.app')
@section('content')
<div class="page-shell">
    <div class="mb-6">
        <p class="kicker">Wallet</p>
        <h1 class="section-title">Fund wallet</h1>
        <p class="mt-2 max-w-2xl text-sm text-ink/60">Enter the amount to credit. Any method fee is shown before you continue and is not added to your wallet. A deposit stays pending until the server verifies it.</p>
    </div>
    @include('partials.account-pills')

    <div class="mt-8 grid gap-6 lg:grid-cols-[1fr_0.85fr]">
        <form class="card space-y-4 p-6" method="POST" action="{{ route('wallet.deposit.store') }}">
            @csrf
            <input type="hidden" name="idempotency_key" value="{{ old('idempotency_key', (string) \Illuminate\Support\Str::uuid()) }}">
            <input type="hidden" name="return_to" value="{{ old('return_to', request('return')) }}">
            <div><label class="label">Amount to credit (ETB)</label><input class="field" name="amount" value="{{ old('amount') }}" inputmode="decimal" required></div>
            <div>
                <label class="label">Payment method</label>
                <select class="field" name="method" required>
                    @forelse ($methods as $method)
                        <option value="{{ $method->code }}" @selected(old('method', request('method')) === $method->code)>{{ $method->name }} @if((float)$method->fee_percent > 0 || (float)$method->fee_flat > 0)({{ $method->fee_percent }}% + {{ money($method->fee_flat) }})@endif</option>
                    @empty
                        <option value="">No payment method is enabled</option>
                    @endforelse
                </select>
            </div>
            <div><label class="label">Bank reference, for transfers</label><input class="field" name="bank_reference" value="{{ old('bank_reference') }}"></div>
            <p class="text-sm text-ink/55">{{ $bank }}</p>
            <button class="btn btn-accent w-full" type="submit">Continue to payment</button>
        </form>
        <div class="hero-banner min-h-72 overflow-hidden">
            <img src="https://images.unsplash.com/photo-1563013544-824ae1b704d3?auto=format&fit=crop&w=1000&q=80" alt="Secure payment" class="absolute inset-0 h-full w-full object-cover opacity-50">
            <div class="relative z-10 flex h-full flex-col justify-end p-8 text-white">
                <p class="kicker text-accent">Secure funding</p>
                <h2 class="mt-2 text-3xl font-extrabold">Verified deposits only.</h2>
                <p class="mt-2 text-sm text-indigo-100">Frontend success messages never credit your balance. YeneBid waits for server verification.</p>
            </div>
        </div>
    </div>
</div>
@endsection

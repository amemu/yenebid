@extends('layouts.admin')
@section('content')
<div class="mx-auto max-w-5xl space-y-6">
    <div>
        <a class="text-sm font-semibold text-brand" href="{{ route('admin.wallets.index') }}">← Wallets</a>
        <h1 class="section-title mt-2">{{ $wallet->user->name }}</h1>
        <p class="mt-2 text-sm text-ink/60">{{ $wallet->user->phone }} · Cash {{ money($wallet->available_balance) }} / ledger {{ money($reconciliation['ledger_balance']) }} · Bonus {{ money($wallet->bonus_balance) }} / ledger {{ money($reconciliation['ledger_bonus_balance']) }}. {{ $reconciliation['balanced'] ? 'Balanced.' : 'One or more balances do not match the ledger.' }}</p>
    </div>

    @if (auth()->user()->hasPermission('wallets.adjust'))
        <form class="card grid gap-3 p-4 md:grid-cols-4" method="POST" action="{{ route('admin.wallets.adjust', $wallet) }}">
            @csrf
            <input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
            <select class="field" name="direction"><option value="credit">Credit</option><option value="debit">Debit</option></select>
            <input class="field" name="amount" placeholder="Amount" required>
            <input class="field" name="reason" placeholder="Reason for the audit log" required>
            <button class="btn btn-primary" type="submit">Post adjustment</button>
        </form>
    @endif

    <form class="card grid gap-3 p-4 md:grid-cols-6 md:items-end" method="GET" action="{{ route('admin.wallets.show', $wallet) }}">
        <div class="md:col-span-2">
            <label class="label">Search reference, note, or type</label>
            <input class="field" name="q" value="{{ $filters['q'] }}" placeholder="Search wallet history">
        </div>
        <div>
            <label class="label">Min amount</label>
            <input class="field" type="number" step="0.01" min="0" name="amount_min" value="{{ $filters['amount_min'] }}">
        </div>
        <div>
            <label class="label">Max amount</label>
            <input class="field" type="number" step="0.01" min="0" name="amount_max" value="{{ $filters['amount_max'] }}">
        </div>
        <div>
            <label class="label">From</label>
            <input class="field" type="date" name="from" value="{{ $filters['from'] }}">
        </div>
        <div>
            <label class="label">To</label>
            <input class="field" type="date" name="to" value="{{ $filters['to'] }}">
        </div>
        <div>
            <label class="label">Type</label>
            <select class="field" name="type">
                <option value="">All types</option>
                @foreach (['deposit','participation_fee','bid_fee','winning_payment','adjustment_credit','adjustment_debit','refund','promotional_credit','bonus_expiry','bonus_reversal'] as $type)
                    <option value="{{ $type }}" @selected(($filters['type'] ?? '') === $type)>{{ str_replace('_', ' ', $type) }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="label">Direction</label>
            <select class="field" name="direction">
                <option value="">Credit or debit</option>
                <option value="credit" @selected(($filters['direction'] ?? '') === 'credit')>Credit</option>
                <option value="debit" @selected(($filters['direction'] ?? '') === 'debit')>Debit</option>
            </select>
        </div>
        <div class="flex gap-2 md:col-span-6">
            <button class="btn btn-primary" type="submit">Search transactions</button>
            <a class="btn btn-ghost" href="{{ route('admin.wallets.show', $wallet) }}">Reset</a>
        </div>
    </form>

    <div class="table-wrap overflow-x-auto">
        <table class="data-table">
            <thead><tr><th>Date</th><th>Reference / details</th><th>Type</th><th>Direction</th><th>Amount</th><th>Previous balance</th><th>Balance after</th></tr></thead>
            <tbody>
                @forelse ($transactions as $transaction)
                    @php
                        $after = \Brick\Math\BigDecimal::of((string) ($transaction->combined_balance_after ?? $transaction->balance_after));
                        $movement = \Brick\Math\BigDecimal::of((string) $transaction->amount);
                        $before = $transaction->direction === 'credit' ? $after->minus($movement) : $after->plus($movement);
                    @endphp
                    <tr>
                        <td class="whitespace-nowrap">{{ $transaction->created_at?->timezone(config('app.timezone'))->format('d M Y H:i') }}</td>
                        <td><span class="font-mono text-xs font-semibold">{{ $transaction->reference }}</span><span class="block text-xs text-ink/50">{{ $transaction->description }}</span></td>
                        <td class="capitalize">{{ str_replace('_', ' ', $transaction->type) }}</td>
                        <td class="capitalize font-semibold {{ $transaction->direction === 'credit' ? 'text-emerald-700' : 'text-rose-700' }}">{{ $transaction->direction }}</td>
                        <td class="font-semibold">{{ $transaction->direction === 'credit' ? '+' : '−' }}{{ money($transaction->amount) }}</td>
                        <td>{{ money((string) $before) }}</td>
                        <td class="font-bold">{{ money((string) $after) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-ink/50">No transactions match this search.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div>{{ $transactions->links() }}</div>
</div>
@endsection

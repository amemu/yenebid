@extends('layouts.admin')
@section('content')
<div class="mx-auto max-w-6xl space-y-6">
    <div>
        <p class="kicker">Finance</p>
        <h1 class="section-title">Wallets</h1>
        <p class="mt-2 text-sm text-ink/55">Customer funds held: {{ money($customerFunds) }}. This is a liability, not revenue.</p>
    </div>

    <form class="card grid gap-3 p-4 md:grid-cols-6 md:items-end" method="GET" action="{{ route('admin.wallets.index') }}">
        <div class="md:col-span-2">
            <label class="label">Participant name</label>
            <input class="field" name="q" value="{{ $filters['q'] }}" placeholder="First or last name">
        </div>
        <div>
            <label class="label">Min balance</label>
            <input class="field" type="number" step="0.01" min="0" name="amount_min" value="{{ $filters['amount_min'] }}" placeholder="0.00">
        </div>
        <div>
            <label class="label">Max balance</label>
            <input class="field" type="number" step="0.01" min="0" name="amount_max" value="{{ $filters['amount_max'] }}" placeholder="5000">
        </div>
        <div>
            <label class="label">Updated from</label>
            <input class="field" type="date" name="from" value="{{ $filters['from'] }}">
        </div>
        <div>
            <label class="label">Updated to</label>
            <input class="field" type="date" name="to" value="{{ $filters['to'] }}">
        </div>
        <div class="flex gap-2 md:col-span-6">
            <button class="btn btn-primary" type="submit">Search</button>
            <a class="btn btn-ghost" href="{{ route('admin.wallets.index') }}">Reset</a>
            <a class="btn btn-soft" href="{{ route('admin.exports.wallets', request()->query()) }}">Download Excel</a>
        </div>
    </form>

    <div class="card overflow-hidden">
        <div class="table-wrap border-0">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Participant</th>
                        <th>Phone</th>
                        <th>Available</th>
                        <th>Updated</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($wallets as $wallet)
                        <tr>
                            <td>
                                <span class="font-semibold">{{ $wallet->user->name }}</span>
                                <span class="mt-0.5 block text-xs text-ink/45">{{ $wallet->user->first_name }} {{ $wallet->user->last_name }}</span>
                            </td>
                            <td class="font-mono text-xs">{{ $wallet->user->phone }}</td>
                            <td class="font-bold text-brand">{{ money($wallet->available_balance) }}</td>
                            <td class="text-ink/55">{{ $wallet->updated_at?->timezone(config('app.timezone'))->format('d M Y H:i') }}</td>
                            <td><a class="btn btn-ghost" href="{{ route('admin.wallets.show', $wallet) }}">Open</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-ink/50">No wallets match this search.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div>{{ $wallets->links() }}</div>
</div>
@endsection

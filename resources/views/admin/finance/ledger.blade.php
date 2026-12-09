@extends('layouts.admin')
@section('content')
<div class="mx-auto max-w-6xl space-y-6">
    <div>
        <p class="kicker">Finance</p>
        <h1 class="font-display text-4xl">Ledger</h1>
        <p class="mt-2 text-sm text-ink/55">
            Full double-entry log. Use <span class="font-semibold text-ink">Profit (fees)</span> to exclude customer wallet liability. New bids charge only the entry fee; old sealed-bid wallet charges remain in the historical ledger.
            Detailed charts also live under <a class="font-semibold text-brand" href="{{ route('admin.reports', ['report' => 'wallet']) }}">Reports → Wallet</a>.
        </p>
    </div>

    <div class="grid gap-3 sm:grid-cols-2">
        <article class="stat-card">
            <p class="text-xs font-semibold text-ink/50">Entry fees (filtered range)</p>
            <p class="mt-2 text-2xl font-extrabold text-brand">{{ money($profitTotals['entry_fees']) }}</p>
        </article>
        <article class="stat-card">
            <p class="text-xs font-semibold text-ink/50">Legacy sealed-bid charges (historical)</p>
            <p class="mt-2 text-2xl font-extrabold text-brand">{{ money($profitTotals['bid_payments']) }}</p>
        </article>
    </div>

    <form class="card grid gap-3 p-4 md:grid-cols-6 md:items-end" method="GET" action="{{ route('admin.ledger') }}">
        <div class="md:col-span-2">
            <label class="label">Search</label>
            <input class="field" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Name, phone, item, or transaction">
        </div>
        <div>
            <label class="label">View</label>
            <select class="field" name="view">
                <option value="all" @selected(($filters['view'] ?? $view ?? 'all') === 'all')>All accounts</option>
                <option value="profit" @selected(($filters['view'] ?? $view ?? '') === 'profit')>Profit (fees only)</option>
                <option value="wallet" @selected(($filters['view'] ?? $view ?? '') === 'wallet')>Customer wallet only</option>
            </select>
        </div>
        <div>
            <label class="label">From date</label>
            <input class="field" type="date" name="from" value="{{ $filters['from'] ?? '' }}">
        </div>
        <div>
            <label class="label">To date</label>
            <input class="field" type="date" name="to" value="{{ $filters['to'] ?? '' }}">
        </div>
        <div class="flex flex-wrap gap-2 md:col-span-6">
            <button class="btn btn-primary" type="submit">Search</button>
            <a class="btn btn-ghost" href="{{ route('admin.ledger') }}">Reset</a>
        </div>
    </form>

    <div class="table-wrap overflow-x-auto">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Date & time</th>
                    <th>User / phone</th>
                    <th>Auction</th>
                    <th>Type</th>
                    <th>Account</th>
                    <th>Debit</th>
                    <th>Credit</th>
                    <th>Reference</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($entries as $entry)
                    @php
                        $tx = $entry->transaction;
                        $user = $tx?->user;
                        $auction = $tx?->auction;
                    @endphp
                    <tr class="hover:bg-brand-soft/40 align-top">
                        <td class="whitespace-nowrap text-sm">
                            {{ $entry->created_at?->timezone(config('app.timezone'))->format('d M Y') }}
                            <p class="text-xs text-ink/45">{{ $entry->created_at?->timezone(config('app.timezone'))->format('H:i:s') }}</p>
                        </td>
                        <td>
                            <p class="font-semibold">{{ $user?->name ?: '—' }}</p>
                            <p class="font-mono text-xs text-ink/55">{{ $user?->phone ?: '—' }}</p>
                        </td>
                        <td>
                            @if ($auction)
                                <p class="font-semibold">{{ $auction->title ?? 'DELETED' }}</p>
                                <p class="font-mono text-xs text-ink/45">{{ $auction->reference ?? 'DELETED' }}</p>
                            @else
                                <span class="text-ink/40">—</span>
                            @endif
                        </td>
                        <td>
                            <p class="capitalize">{{ str_replace('_', ' ', $tx?->type ?? '—') }}</p>
                            <p class="mt-1 text-xs text-ink/50">{{ $tx?->description }}</p>
                        </td>
                        <td>
                            <p>{{ $entry->account->name }}</p>
                            <p class="font-mono text-xs text-ink/45">{{ $entry->account->code }}</p>
                        </td>
                        <td>{{ money($entry->debit) }}</td>
                        <td>{{ money($entry->credit) }}</td>
                        <td class="font-mono text-xs">{{ $tx?->reference }}</td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-ink/50">No ledger entries match this search.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $entries->links() }}</div>
</div>
@endsection

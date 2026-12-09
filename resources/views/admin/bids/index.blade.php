@extends('layouts.admin')
@section('content')
<div class="mx-auto max-w-6xl">
    <div>
        <p class="kicker">Auctions</p>
        <h1 class="section-title">Bid records</h1>
        <p class="mt-1 text-sm text-ink/55">Each sealed bid has a unique Bid ID. Amounts stay hidden from other participants until results are published.</p>
    </div>

    <div class="mt-6">
        @include('admin.partials.list-filters', [
            'action' => route('admin.bids.index'),
            'filters' => $filters,
            'exportRoute' => 'admin.exports.bids',
            'placeholder' => 'Name, phone, item, or Bid ID',
        ])
    </div>

    <div class="table-wrap mt-4 overflow-x-auto">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Bid ID</th>
                    <th>Item ID</th>
                    <th>Auction</th>
                    <th>User</th>
                    <th>Amount</th>
                    <th>Status</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($bids as $bid)
                    <tr class="hover:bg-brand-soft/40">
                        <td class="font-mono text-xs font-semibold">{{ $bid->reference }}</td>
                        <td class="font-mono text-xs text-ink/60">{{ $bid->auction?->reference ?? 'DELETED' }}</td>
                        <td>
                            @if ($bid->auction)
                                @if ($bid->auction)<a class="font-semibold text-brand" href="{{ route('admin.auctions.show', $bid->auction) }}">{{ $bid->auction->title }}</a>@else<span class="text-ink/50">Auction is NULL (DELETED)</span>@endif
                            @else
                                <span class="text-ink/50">Auction is NULL (DELETED)</span>
                            @endif
                        </td>
                        <td>{{ $bid->user?->phone ?? $bid->user?->name ?? 'DELETED' }}</td>
                        <td>{{ money($bid->amount) }}</td>
                        <td>
                            @include('partials.status', ['status' => $bid->status])
                            @if ($bid->retention_archived_at)<span class="mt-1 block text-xs text-ink/45">Archived {{ $bid->retention_archived_at->format('d M Y') }}</span>@endif
                        </td>
                        <td>
                            @if ($bid->status === 'accepted' && auth()->user()->hasPermission('bids.invalidate'))
                                <form method="POST" action="{{ route('admin.bids.invalidate', $bid) }}" class="flex gap-2">@csrf<input class="field" name="reason" placeholder="Reason" required><button class="btn btn-danger" type="submit">Invalidate</button></form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-ink/50">No bids match this search.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $bids->links() }}</div>
</div>
@endsection

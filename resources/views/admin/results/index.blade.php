@extends('layouts.admin')
@section('content')
<div class="mx-auto max-w-6xl">
    <p class="kicker">Auction oversight</p>
    <h1 class="section-title">Results and winners</h1>
    <p class="mt-1 text-sm text-ink/55">Search and filter calculations, then sort by auction, item, winner, amount, participant count, or status.</p>

    <div class="mt-6">
        @include('admin.partials.list-filters', [
            'action' => route('admin.results.index'),
            'filters' => $filters,
            'statuses' => $statuses,
            'exportRoute' => 'admin.exports.results',
            'placeholder' => 'Auction, item ID, winner name, or phone',
        ])
    </div>

    @php
        $sortUrl = fn (string $key) => request()->fullUrlWithQuery([
            'sort' => $key,
            'direction' => $sort === $key && $direction === 'asc' ? 'desc' : 'asc',
            'page' => 1,
        ]);
        $sortMark = fn (string $key) => $sort === $key ? ($direction === 'asc' ? ' ↑' : ' ↓') : '';
    @endphp
    <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-ink/55">Showing {{ $results->firstItem() ?? 0 }}–{{ $results->lastItem() ?? 0 }} of {{ $results->total() }} result(s)</p>
        <a class="btn btn-ghost" href="{{ route('admin.results.index') }}">Clear filters</a>
    </div>
    <div class="table-wrap mt-3 overflow-x-auto">
        <table class="data-table min-w-[76rem]">
            <thead>
                <tr>
                    <th><a href="{{ $sortUrl('auction') }}">Auction{{ $sortMark('auction') }}</a></th>
                    <th><a href="{{ $sortUrl('item') }}">Item ID{{ $sortMark('item') }}</a></th>
                    <th><a href="{{ $sortUrl('winner') }}">Winner{{ $sortMark('winner') }}</a></th>
                    <th><a href="{{ $sortUrl('amount') }}">Winning amount{{ $sortMark('amount') }}</a></th>
                    <th><a href="{{ $sortUrl('participants') }}">Eligible bids{{ $sortMark('participants') }}</a></th>
                    <th><a href="{{ $sortUrl('date') }}">Calculated{{ $sortMark('date') }}</a></th>
                    <th><a href="{{ $sortUrl('status') }}">Status{{ $sortMark('status') }}</a></th>
                    <th>Winning bid ID</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($results as $result)
                    <tr class="hover:bg-brand-soft/30">
                        <td>
                            <a class="font-semibold text-brand hover:underline" href="{{ route('admin.results.show', $result) }}">{{ $result->auction?->title ?? 'Deleted auction' }}</a>
                            <p class="mt-1 text-xs text-ink/45">{{ $result->algorithm_version }}</p>
                        </td>
                        <td class="font-mono text-xs">{{ $result->auction?->reference ?? '—' }}</td>
                        <td>
                            @if ($result->winner)
                                <p class="font-semibold">{{ $result->winner->name }}</p>
                                <p class="font-mono text-xs text-ink/50">{{ $result->winner->phone }}</p>
                            @else
                                <span class="text-ink/45">No winner</span>
                            @endif
                        </td>
                        <td class="font-semibold">{{ $result->winning_amount !== null ? money($result->winning_amount) : '—' }}</td>
                        <td>{{ number_format($result->eligible_bid_count) }}</td>
                        <td class="whitespace-nowrap">
                            {{ $result->calculated_at?->timezone(config('app.timezone'))->format('d M Y') ?? '—' }}
                            <p class="text-xs text-ink/45">{{ $result->calculated_at?->timezone(config('app.timezone'))->format('H:i') }}</p>
                            @if ($result->published_at)
                                <p class="mt-1 text-xs text-emerald-700">Published {{ $result->published_at->timezone(config('app.timezone'))->format('d M Y H:i') }}</p>
                            @endif
                        </td>
                        <td>@include('partials.status', ['status' => $result->status])</td>
                        <td class="font-mono text-xs">{{ $result->winningBid?->reference ?? '—' }}</td>
                        <td><a class="btn btn-ghost whitespace-nowrap" href="{{ route('admin.results.show', $result) }}">View details</a></td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="p-5 text-center text-sm text-ink/50">No results match these filters.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $results->links() }}</div>
</div>
@endsection

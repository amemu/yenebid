@extends('layouts.admin')
@section('content')
@php
    $tz = config('app.timezone');
    $winner = $result->winner;
    $winningBid = $result->winningBid;
    $auction = $result->auction;
@endphp
<div class="mx-auto max-w-5xl">
    <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <div>
            <a class="text-sm font-semibold text-brand" href="{{ route('admin.results.index') }}">← All calculations</a>
            <p class="kicker mt-3">Result #{{ $result->id }}</p>
            <h1 class="section-title mt-1">{{ $auction?->title ?? 'DELETED' }}</h1>
            <p class="mt-2 font-mono text-sm text-ink/50">Item {{ $auction?->reference ?? 'Auction is NULL' }}</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @include('partials.status', ['status' => $result->status])
            <a class="btn btn-soft" href="{{ route('admin.exports.result', $result) }}">Download Excel</a>
            @if ($auction)<a class="btn btn-ghost" href="{{ route('admin.auctions.show', $auction) }}">Open auction</a>@else<span class="text-sm text-ink/50">Original auction record is no longer available.</span>@endif
        </div>
    </div>

    @if ($winner)
        <section class="overflow-hidden rounded-[1.75rem] border border-emerald-200 bg-gradient-to-br from-emerald-50 via-white to-brand-soft/40 shadow-sm">
            <div class="grid gap-0 lg:grid-cols-[1.2fr_0.8fr]">
                <div class="p-6 md:p-8">
                    <p class="text-xs font-bold tracking-[0.16em] text-emerald-700 uppercase">Lowest unique bid</p>
                    <p class="mt-3 font-display text-5xl font-extrabold text-emerald-800">{{ money($result->winning_amount) }}</p>
                    <div class="mt-6 flex items-center gap-4">
                        <div class="avatar-lg">{{ strtoupper(substr($winner->name, 0, 1)) }}</div>
                        <div>
                            <p class="text-xl font-bold text-ink">{{ $winner->name }}</p>
                            <p class="mt-0.5 text-sm text-ink/55">{{ $winner->phone }}</p>
                            @if ($winningBid)
                                <p class="mt-1 font-mono text-xs font-semibold text-brand">Bid ID {{ $winningBid->reference }}</p>
                            @endif
                        </div>
                    </div>
                    @if ($auction && ($auction->pickup_location || $auction->pickup_instructions))
                        <div class="mt-6 rounded-2xl border border-line bg-white/80 px-4 py-3 text-sm">
                            <p class="font-semibold text-ink">Pickup place</p>
                            @if ($auction->pickup_location)
                                <p class="mt-1 text-ink/80">{{ $auction->pickup_location }}</p>
                            @endif
                            @if ($auction->pickup_instructions)
                                <p class="mt-1 text-ink/55">{{ $auction->pickup_instructions }}</p>
                            @endif
                        </div>
                    @endif
                </div>
                <div class="border-t border-emerald-100 bg-white/50 p-6 md:border-t-0 md:border-l lg:p-8">
                    <dl class="space-y-4 text-sm">
                        <div>
                            <dt class="text-ink/45">Status</dt>
                            <dd class="mt-1 font-semibold">{{ str_replace('_', ' ', ucfirst($result->status)) }}</dd>
                        </div>
                        <div>
                            <dt class="text-ink/45">Calculated</dt>
                            <dd class="mt-1 font-semibold">{{ $result->calculated_at?->timezone($tz)->format('d M Y H:i') }}</dd>
                        </div>
                        <div>
                            <dt class="text-ink/45">Published</dt>
                            <dd class="mt-1 font-semibold">{{ $result->published_at?->timezone($tz)->format('d M Y H:i') ?: 'Not yet' }}</dd>
                        </div>
                        <div>
                            <dt class="text-ink/45">Eligible bids</dt>
                            <dd class="mt-1 font-semibold">{{ $result->eligible_bid_count }}</dd>
                        </div>
                        <div>
                            <dt class="text-ink/45">Algorithm</dt>
                            <dd class="mt-1 font-mono text-xs font-semibold">{{ $result->algorithm_version }}</dd>
                        </div>
                    </dl>
                    @if (! $result->published_at)
                        <form class="mt-6" method="POST" action="{{ route('admin.results.publish', $result) }}">
                            @csrf
                            <button class="btn btn-mint w-full" type="submit">Approve and publish</button>
                        </form>
                    @endif
                </div>
            </div>
        </section>
    @else
        <section class="card p-8 text-center">
            <p class="text-xs font-bold tracking-[0.16em] text-ink/40 uppercase">No winner</p>
            <h2 class="mt-3 text-2xl font-bold">No unique bid was found</h2>
            <p class="mx-auto mt-2 max-w-md text-sm text-ink/55">Every submitted amount appeared more than once, so no lowest unique bid could be selected.</p>
            @if (! $result->published_at)
                <form class="mt-6" method="POST" action="{{ route('admin.results.publish', $result) }}">
                    @csrf
                    <button class="btn btn-mint" type="submit">Approve and publish</button>
                </form>
            @endif
        </section>
    @endif

    <section class="mt-8">
        <div class="mb-3 flex items-end justify-between gap-3">
            <div>
                <h2 class="text-lg font-bold">Bid frequency sheet</h2>
                <p class="text-sm text-ink/50">Unique amounts only reveal a participant. Winning row is highlighted.</p>
            </div>
        </div>
        <div class="table-wrap overflow-x-auto">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Amount</th>
                        <th>Frequency</th>
                        <th>Unique</th>
                        <th>Participant</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($result->details as $detail)
                        <tr @class(['bg-emerald-50/80' => $detail->is_winning])>
                            <td class="font-semibold">{{ money($detail->amount) }}</td>
                            <td>{{ $detail->frequency }}</td>
                            <td>
                                @if ($detail->is_unique)
                                    <span class="badge badge-ok">Yes</span>
                                @else
                                    <span class="badge">No</span>
                                @endif
                            </td>
                            <td>
                                @if ($detail->user)
                                    <span class="font-semibold">{{ $detail->user->name }}</span>
                                    <span class="mt-0.5 block text-xs text-ink/45">{{ $detail->user->phone }}</span>
                                @else
                                    <span class="text-ink/40">Hidden (duplicated)</span>
                                @endif
                            </td>
                            <td>
                                @if ($detail->is_winning)
                                    <span class="text-xs font-bold tracking-wide text-emerald-700 uppercase">Winner</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <p class="mt-3 break-all font-mono text-[11px] text-ink/35">Dataset {{ $result->dataset_hash }}</p>
    </section>
</div>
@endsection

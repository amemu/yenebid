@extends('layouts.app')
@section('content')
<div class="page-shell">
    <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
        <div>
            <p class="kicker">Participation</p>
            <h1 class="section-title">My auctions</h1>
            <p class="mt-2 text-sm text-ink/55">All auctions you joined, except archived auctions.</p>
        </div>
    </div>
    @include('partials.account-pills')

    <form class="card mt-6 p-4 sm:p-5" method="GET" action="{{ route('my.auctions') }}">
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <div class="sm:col-span-2">
                <label class="label" for="auction-search">Search auctions</label>
                <input id="auction-search" class="field" type="search" name="q" value="{{ $filters['q'] }}" placeholder="Name, item ID, category, location, or details">
            </div>
            <div>
                <label class="label" for="auction-status">Auction status</label>
                <select id="auction-status" class="field" name="auction_status">
                    @foreach ([
                        'all' => 'All statuses',
                        'live' => 'Live',
                        'paused' => 'Paused',
                        'scheduled' => 'Upcoming',
                        'awaiting_approval' => 'Awaiting approval',
                        'completed' => 'Completed',
                        'completed_no_winner' => 'Completed · no winner',
                        'cancelled' => 'Cancelled',
                        'draft' => 'Draft',
                    ] as $value => $label)
                        <option value="{{ $value }}" @selected($filters['auction_status'] === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="label" for="auction-category">Category</label>
                <select id="auction-category" class="field" name="category_id">
                    <option value="">All categories</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category->id }}" @selected($filters['category_id'] === (string) $category->id)>{{ $category->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="label" for="auction-condition">Item condition</label>
                <select id="auction-condition" class="field" name="condition">
                    <option value="all" @selected($filters['condition'] === 'all')>Any condition</option>
                    <option value="new" @selected($filters['condition'] === 'new')>New</option>
                    <option value="used" @selected($filters['condition'] === 'used')>Used</option>
                    <option value="refurbished" @selected($filters['condition'] === 'refurbished')>Refurbished</option>
                </select>
            </div>
            <div>
                <label class="label" for="auction-outcome">Result</label>
                <select id="auction-outcome" class="field" name="outcome">
                    <option value="all" @selected($filters['outcome'] === 'all')>Any result</option>
                    <option value="won" @selected($filters['outcome'] === 'won')>Auctions I won</option>
                    <option value="not_won" @selected($filters['outcome'] === 'not_won')>Other participations</option>
                </select>
            </div>
            <div>
                <label class="label" for="auction-sort">Sort by</label>
                <select id="auction-sort" class="field" name="sort">
                    @foreach ([
                        'joined_newest' => 'Joined recently',
                        'joined_oldest' => 'Joined earliest',
                        'title_az' => 'Auction name · A to Z',
                        'title_za' => 'Auction name · Z to A',
                        'category_az' => 'Category · A to Z',
                        'status_az' => 'Auction status',
                        'fee_low' => 'Entry fee · low to high',
                        'fee_high' => 'Entry fee · high to low',
                        'closing_soon' => 'Closing soonest',
                        'closing_latest' => 'Closing latest',
                        'bid_low' => 'Minimum bid · low to high',
                        'bid_high' => 'Maximum bid · high to low',
                        'estimated_low' => 'Estimated value · low to high',
                        'estimated_high' => 'Estimated value · high to low',
                    ] as $value => $label)
                        <option value="{{ $value }}" @selected($filters['sort'] === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <details class="mt-4 rounded-2xl border border-line bg-paper/60 px-4 py-3">
            <summary class="cursor-pointer text-sm font-bold text-brand">More filters: dates, entry fee, and bid range</summary>
            <div class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <div>
                    <label class="label" for="joined-from">Joined from</label>
                    <input id="joined-from" class="field" type="date" name="joined_from" value="{{ $filters['joined_from'] }}">
                </div>
                <div>
                    <label class="label" for="joined-to">Joined through</label>
                    <input id="joined-to" class="field" type="date" name="joined_to" value="{{ $filters['joined_to'] }}">
                </div>
                <div>
                    <label class="label" for="closes-from">Auction closes from</label>
                    <input id="closes-from" class="field" type="date" name="closes_from" value="{{ $filters['closes_from'] }}">
                </div>
                <div>
                    <label class="label" for="closes-to">Auction closes through</label>
                    <input id="closes-to" class="field" type="date" name="closes_to" value="{{ $filters['closes_to'] }}">
                </div>
                <div>
                    <label class="label" for="entry-fee-min">Entry fee from (ETB)</label>
                    <input id="entry-fee-min" class="field" type="number" name="entry_fee_min" min="0" step="0.01" value="{{ $filters['entry_fee_min'] }}">
                </div>
                <div>
                    <label class="label" for="entry-fee-max">Entry fee up to (ETB)</label>
                    <input id="entry-fee-max" class="field" type="number" name="entry_fee_max" min="0" step="0.01" value="{{ $filters['entry_fee_max'] }}">
                </div>
                <div>
                    <label class="label" for="min-bid-from">Minimum bid at least (ETB)</label>
                    <input id="min-bid-from" class="field" type="number" name="min_bid_from" min="0" step="0.01" value="{{ $filters['min_bid_from'] }}">
                </div>
                <div>
                    <label class="label" for="max-bid-to">Maximum bid up to (ETB)</label>
                    <input id="max-bid-to" class="field" type="number" name="max_bid_to" min="0" step="0.01" value="{{ $filters['max_bid_to'] }}">
                </div>
            </div>
        </details>

        <div class="mt-4 flex flex-wrap items-center gap-2">
            <button class="btn btn-primary" type="submit">Apply filters</button>
            <a class="btn btn-ghost" href="{{ route('my.auctions') }}">Clear filters</a>
            <span class="text-xs text-ink/50">Archived auctions are always hidden.</span>
        </div>
    </form>

    <div
        class="mt-6"
        x-data="loadMore(@js(request()->fullUrlWithoutQuery(['page', 'ajax'])), {{ $participations->hasMorePages() ? 'true' : 'false' }})"
    >
        <div class="grid grid-cols-2 gap-3 sm:gap-5 lg:grid-cols-4" x-ref="list">
            @include('account.partials.auction-items', ['participations' => $participations])
        </div>
        @if ($participations->isEmpty())
            <div class="card p-8 text-ink/60">No joined auctions match these filters. <a class="font-semibold text-brand" href="{{ route('auctions.index') }}">Browse auctions</a>.</div>
        @endif
        <div class="mt-6" x-show="hasMore" x-cloak>
            <button type="button" class="btn btn-ghost" @click="more()" :disabled="loading">
                <span x-text="loading ? 'Loading…' : 'Load more'"></span>
            </button>
        </div>
    </div>
</div>
@endsection

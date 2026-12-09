@extends('layouts.app')
@section('content')
<div class="page-shell">
    <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
        <div>
            <p class="kicker">Sealed bids</p>
            <h1 class="section-title">My bids</h1>
        </div>
        <div class="pill-nav">
            <a class="pill-link {{ $filter === 'active' ? 'pill-link-active' : '' }}" href="{{ route('my.bids', array_filter(['filter' => 'active', 'q' => $q ?: null])) }}">Active</a>
            <a class="pill-link {{ $filter === 'expired' ? 'pill-link-active' : '' }}" href="{{ route('my.bids', array_filter(['filter' => 'expired', 'q' => $q ?: null])) }}">Expired</a>
        </div>
    </div>
    @include('partials.account-pills')

    <form class="card mt-6 grid gap-3 p-4 sm:grid-cols-[1fr_auto] sm:items-end" method="GET" action="{{ route('my.bids') }}">
        <input type="hidden" name="filter" value="{{ $filter }}">
        <div>
            <label class="label">Search auction or bid</label>
            <input class="field" type="search" name="q" value="{{ $q }}" placeholder="Auction title, item ID, or bid ID">
        </div>
        <div class="flex flex-wrap gap-2">
            <button class="btn btn-primary" type="submit">Search</button>
            <a class="btn btn-ghost" href="{{ route('my.bids', ['filter' => $filter]) }}">Reset</a>
        </div>
    </form>

    <div
        class="mt-6"
        x-data="loadMore(@js(request()->fullUrlWithoutQuery(['page', 'ajax'])), {{ $bids->hasMorePages() ? 'true' : 'false' }})"
    >
        <div class="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4" x-ref="list">
            @include('account.partials.bid-items', ['bids' => $bids])
        </div>
        @if ($bids->isEmpty())
            <div class="card p-8 text-ink/60">No {{ $filter }} bids{{ $q !== '' ? ' match this search' : ' yet' }}.</div>
        @endif
        <div class="mt-6" x-show="hasMore" x-cloak>
            <button type="button" class="btn btn-ghost" @click="more()" :disabled="loading">
                <span x-text="loading ? 'Loading…' : 'See more'"></span>
            </button>
        </div>
    </div>
</div>
@endsection

@extends('layouts.app')
@section('content')
@php($am = app()->getLocale() === 'am')
<div class="page-shell" data-auction-listing>
    <div id="auction-hero-region" class="hidden md:block">
        @include('site.partials.auction-index-hero', ['pageContent' => $pageContent, 'heroImageUrl' => $heroImageUrl])
    </div>
    <div class="flex flex-wrap items-start justify-between gap-3 md:items-end md:gap-4">
        <div class="pill-nav auction-status-tabs">
            @foreach (['live' => 'Live', 'upcoming' => 'Upcoming', 'completed' => 'Completed'] as $key => $label)
                <a class="pill-link {{ $status === $key ? 'pill-link-active' : '' }}" data-auction-status-link="{{ $key }}" href="{{ route('auctions.index', ['status' => $key]) }}" @if ($status === $key) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </div>
        <div class="auction-listing-controls" x-data="{ filtersOpen: false }" data-auction-search-accordion>
            <button
                type="button"
                class="auction-listing-filter-toggle"
                aria-controls="auction-listing-filter-panel"
                :aria-expanded="filtersOpen.toString()"
                @click="filtersOpen = !filtersOpen"
            >
                <span class="inline-flex items-center gap-2">
                    <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/></svg>
                    Search &amp; filters
                </span>
                <svg class="auction-listing-filter-chevron" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"/></svg>
            </button>
            <div
                id="auction-listing-filter-panel"
                class="auction-listing-filter-panel md:!block"
                x-show="filtersOpen"
                x-cloak
                x-transition:enter="transition ease-out duration-200 origin-top"
                x-transition:enter-start="opacity-0 -translate-y-2 scale-y-95"
                x-transition:enter-end="opacity-100 translate-y-0 scale-y-100"
                x-transition:leave="transition ease-in duration-150 origin-top"
                x-transition:leave-start="opacity-100 translate-y-0 scale-y-100"
                x-transition:leave-end="opacity-0 -translate-y-2 scale-y-95"
            >
                <div class="auction-listing-filter-row">
                    <form class="flex flex-wrap gap-2" method="GET" id="auction-filters" data-auction-filter-form>
                        <input type="hidden" name="status" value="{{ $status }}">
                        <input type="hidden" name="sort" value="{{ $sort }}">
                        <select class="field w-auto" name="category" aria-label="Category">
                            <option value="">All categories</option>
                            @foreach ($categories as $category)
                                <option value="{{ $category->id }}" @selected(request('category') == $category->id)>{{ $category->name }}</option>
                            @endforeach
                        </select>
                        <input class="field w-auto" name="q" value="{{ request('q') }}" placeholder="Search items" aria-label="Search items">
                        <button class="btn btn-primary" type="submit">Filter</button>
                    </form>
                    <form method="GET" id="auction-sort" data-auction-filter-form>
                        <input type="hidden" name="status" value="{{ $status }}">
                        <input type="hidden" name="category" value="{{ request('category') }}">
                        <input type="hidden" name="q" value="{{ request('q') }}">
                        <label class="label mb-1 auction-listing-filter-sort-label">Sort</label>
                        <select class="field w-auto" name="sort" data-auto-submit="1" aria-label="Sort auctions">
                            <option value="expiry" @selected(($sort ?? 'expiry') === 'expiry')>Expiry date</option>
                            <option value="release" @selected(($sort ?? '') === 'release')>Release date</option>
                            <option value="fee" @selected(($sort ?? '') === 'fee')>Participation fee</option>
                            <option value="alpha" @selected(($sort ?? '') === 'alpha')>Alphabet</option>
                        </select>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <div id="auction-results" data-auction-results aria-busy="false">
        @include('site.partials.auction-results', ['auctions' => $auctions])
    </div>
    <p class="sr-only" data-auction-list-status role="status" aria-live="polite"></p>
</div>
<script>
document.querySelectorAll('select[data-auto-submit]').forEach((select) => {
    select.addEventListener('change', () => {
        if (typeof select.form?.requestSubmit === 'function') {
            select.form.requestSubmit();
        } else {
            select.form?.submit();
        }
    });
});
</script>
@endsection

@extends('layouts.app')
@section('content')
@php($am = app()->getLocale() === 'am')
<div class="mx-auto max-w-6xl px-4 py-10">
    @if ($heroImageUrl)
        <div class="relative mb-8 overflow-hidden rounded-3xl bg-brand text-white">
            <img src="{{ $heroImageUrl }}" alt="" class="absolute inset-0 h-full w-full object-cover">
            <div class="absolute inset-0 bg-gradient-to-br from-brand/90 via-brand/75 to-[#1a1230]/90"></div>
            <div class="relative z-10 p-8 md:p-12">
                <p class="kicker text-accent">Results</p>
                <h1 class="section-title text-white">{{ $pageContent?->localized('title') ?: ($am ? 'የታተሙ አሸናፊዎች' : 'Published winners') }}</h1>
                @if ($pageContent?->localized('body'))
                    <p class="mt-2 max-w-2xl text-indigo-100">{{ $pageContent->localized('body') }}</p>
                @endif
            </div>
        </div>
    @else
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <p class="kicker">Results</p>
            <h1 class="section-title">{{ $pageContent?->localized('title') ?: ($am ? 'የታተሙ አሸናፊዎች' : 'Published winners') }}</h1>
            @if ($pageContent?->localized('body'))
                <p class="mt-2 text-sm text-ink/60">{{ $pageContent->localized('body') }}</p>
            @endif
        </div>
    </div>
    @endif

    <form class="mt-8 overflow-hidden rounded-[1.75rem] border border-line bg-white shadow-[0_18px_50px_-36px_rgba(31,22,53,0.45)]" method="GET" action="{{ route('winners') }}">
        <div class="grid gap-4 p-4 sm:p-5 lg:grid-cols-[minmax(220px,1.2fr)_minmax(320px,1fr)_auto] lg:items-end">
            <label class="block min-w-0">
                <span class="label">Auction name</span>
                <span class="relative mt-1 block">
                    <svg class="pointer-events-none absolute top-1/2 left-3.5 -translate-y-1/2 text-ink/35" xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
                    <input class="field h-12 pl-10" type="search" name="q" value="{{ $filters['q'] }}" placeholder="Search auction titles" autocomplete="off" list="winners-auction-titles">
                </span>
                <datalist id="winners-auction-titles">
                    @foreach ($auctionSuggestions as $title)
                        <option value="{{ $title }}"></option>
                    @endforeach
                </datalist>
            </label>
            <fieldset class="min-w-0" data-winners-date-range>
                <legend class="label mb-1">Published date range</legend>
                <div class="grid gap-2 sm:grid-cols-2">
                    <label class="winner-date-card">
                        <span class="winner-date-card__label">From</span>
                        <span class="winner-date-card__control">
                            <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/></svg>
                            <input class="field winner-date-input" type="date" name="from" value="{{ $filters['from'] }}" max="{{ $filters['to'] }}" aria-label="Published from">
                        </span>
                    </label>
                    <label class="winner-date-card">
                        <span class="winner-date-card__label">To</span>
                        <span class="winner-date-card__control">
                            <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/></svg>
                            <input class="field winner-date-input" type="date" name="to" value="{{ $filters['to'] }}" min="{{ $filters['from'] }}" aria-label="Published to">
                        </span>
                    </label>
                </div>
            </fieldset>
            <div class="flex flex-wrap gap-2 lg:justify-end">
                <button class="btn btn-primary h-12 px-5" type="submit">Filter winners</button>
                @if (($filters['q'] ?? '') !== '' || ($filters['from'] ?? '') !== '' || ($filters['to'] ?? '') !== '')
                    <a class="btn btn-ghost h-12" href="{{ route('winners') }}">Clear</a>
                @endif
            </div>
        </div>
        <div class="flex flex-wrap items-center justify-between gap-2 border-t border-line bg-paper/60 px-4 py-3 text-xs text-ink/55 sm:px-5">
            <span>Search by auction name and filter by published date.</span>
            <span>Showing {{ $results->firstItem() ?? 0 }}–{{ $results->lastItem() ?? 0 }} of {{ $results->total() }} results</span>
        </div>
    </form>

    <div class="mt-8 grid grid-cols-2 gap-3 sm:gap-5 lg:grid-cols-4">
        @forelse ($results as $result)
            @if ($result->auction)
            <a class="card group overflow-hidden hover:border-brand" href="{{ route('auctions.show', $result->auction) }}">
            @else
            <div class="card group overflow-hidden opacity-75">
            @endif
                <div class="relative aspect-[4/3] overflow-hidden bg-brand-soft">
                    @if ($result->auction)
                        <img src="{{ $result->auction->imageUrl() }}" alt="" class="h-full w-full object-cover transition duration-500 group-hover:scale-105">
                    @else
                        <div class="flex h-full items-center justify-center bg-paper text-sm text-ink/50">Auction is NULL (DELETED)</div>
                    @endif
                    <div class="absolute inset-x-0 bottom-0 bg-gradient-to-t from-ink/70 to-transparent p-3 pt-10">
                        <p class="text-sm font-semibold text-white">{{ money($result->winning_amount) }}</p>
                    </div>
                </div>
                <div class="p-4">
                    <p class="text-xs font-semibold tracking-wide text-ink/45 uppercase">{{ $result->published_at?->timezone(config('app.timezone'))->format('d M Y') }}</p>
                    <p class="mt-1 text-xs uppercase text-ink/45">{{ $result->auction?->category?->name ?? 'Auction' }}</p>
                    <p class="mt-2 font-bold leading-snug">{{ $result->auction?->title ?? 'DELETED' }}</p>
                    <div class="mt-4 flex items-center gap-3 border-t border-line pt-3">
                        @if ($result->winner?->avatarUrl())
                            <img src="{{ $result->winner->avatarUrl() }}" alt="" class="h-9 w-9 rounded-full object-cover">
                        @else
                            <span class="inline-flex h-9 w-9 items-center justify-center rounded-full bg-brand text-xs font-bold text-white">{{ $result->winner?->initials() ?: '?' }}</span>
                        @endif
                        <div class="min-w-0">
                            <p class="text-xs text-ink/45">Winner</p>
                            <p class="truncate text-sm font-semibold">{{ mask_name($result->winner?->name) }}</p>
                            <p class="truncate font-mono text-xs text-ink/45">{{ mask_phone($result->winner?->phone) }}</p>
                        </div>
                    </div>
                </div>
            @if ($result->auction)</a>@else</div>@endif
        @empty
            <div class="card col-span-full p-8 text-ink/60">No winning result matches this date range.</div>
        @endforelse
    </div>
    <div class="mt-6">{{ $results->links() }}</div>
</div>
@endsection

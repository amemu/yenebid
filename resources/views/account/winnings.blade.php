@extends('layouts.app')
@section('content')
@php($am = app()->getLocale() === 'am')
<section class="page-shell space-y-6">
    <header>
        <p class="kicker">{{ $am ? 'የጨረታ መዝገብ' : 'Auction record' }}</p>
        <h1 class="section-title">{{ $am ? 'የእኔ አሸናፊነቶች' : 'My Winnings' }}</h1>
        <p class="mt-2 text-sm text-ink/60">{{ $am ? 'ያሸነፏቸውን የታተሙ ጨረታዎች እና የርክክብ ማስታወሻዎችን ይመልከቱ።' : 'See published wins. A pickup note is available while delivery is pending, preparing, ready, or shipped.' }}</p>
    </header>

    <form method="GET" action="{{ route('my.winnings') }}" class="card flex flex-wrap items-end gap-3 p-4">
        <div class="min-w-52 flex-1">
            <label class="label" for="winnings-sort">{{ $am ? 'አደራደር' : 'Sort winnings' }}</label>
            <select id="winnings-sort" class="field" name="sort">
                <option value="date_newest" @selected($sort === 'date_newest')>{{ $am ? 'አዲስ ቀን መጀመሪያ' : 'Newest win date' }}</option>
                <option value="date_oldest" @selected($sort === 'date_oldest')>{{ $am ? 'አሮጌ ቀን መጀመሪያ' : 'Oldest win date' }}</option>
                <option value="amount_high" @selected($sort === 'amount_high')>{{ $am ? 'ከፍተኛ የማሸነፊያ ጨረታ' : 'Highest winning bid' }}</option>
                <option value="amount_low" @selected($sort === 'amount_low')>{{ $am ? 'ዝቅተኛ የማሸነፊያ ጨረታ' : 'Lowest winning bid' }}</option>
                <option value="auction_az" @selected($sort === 'auction_az')>{{ $am ? 'የጨረታ ስም A–Z' : 'Auction name A–Z' }}</option>
            </select>
        </div>
        <button class="btn btn-primary" type="submit">{{ $am ? 'አደራድር' : 'Apply sort' }}</button>
    </form>

    <div class="space-y-4">
        @forelse ($results as $result)
            <article class="card grid gap-4 p-4 sm:grid-cols-[9rem_1fr_auto] sm:items-center sm:p-5">
                <a href="{{ route('auctions.show', $result->auction) }}" class="block overflow-hidden rounded-2xl">
                    <img src="{{ $result->auction->imageUrl() }}" alt="" class="h-32 w-full object-cover sm:h-24 sm:w-36">
                </a>
                <div class="min-w-0">
                    <p class="text-xs font-bold uppercase tracking-wide text-brand">{{ $am ? 'የታተመ አሸናፊ' : 'Published win' }} · {{ $result->published_at?->timezone(config('app.timezone'))->format('d M Y') }}</p>
                    <h2 class="mt-1 truncate text-lg font-bold">{{ $result->auction->title }}</h2>
                    <p class="mt-1 text-sm text-ink/60">{{ $am ? 'የአሸናፊ ጨረታ' : 'Winning bid' }}: {{ money($result->winning_amount) }} · {{ $am ? 'የጨረታ መለያ' : 'Bid ID' }}: {{ $result->winningBid?->reference ?? '—' }}</p>
                    <p class="mt-1 text-xs text-ink/50">{{ $am ? 'የክፍያ ሁኔታ' : 'Payment status' }}: {{ ucfirst($result->settlement?->status ?? 'pending') }}</p>
                </div>
                <div class="flex flex-col gap-2 sm:items-end">
                    <a class="btn btn-ghost" href="{{ route('auctions.show', $result->auction) }}">{{ $am ? 'የጨረታ ዝርዝር' : 'Auction details' }}</a>
                    @if ($result->settlement?->delivery && in_array($result->settlement->delivery->status, ['pending', 'preparing', 'ready', 'shipped'], true))
                        <a class="btn btn-primary" href="{{ route('my.winnings.receiving-note', $result) }}">{{ $am ? 'ለዕቃ ርክክብ ማስታወሻ አውርድ' : 'Download pickup note' }}</a>
                    @endif
                    <span class="text-right text-xs text-ink/50">{{ $am ? 'የማሸነፊያ ጨረታውን በዕቃ ሲረከቡ ይክፈሉ።' : 'Pay the winning amount to the administrator at pickup.' }}</span>
                </div>
            </article>
        @empty
            <div class="card p-8 text-center">
                <p class="font-semibold">{{ $am ? 'ገና ያሸነፉት ጨረታ የለም።' : 'You have no published wins yet.' }}</p>
                <a class="btn btn-primary mt-4" href="{{ route('auctions.index') }}">{{ $am ? 'ጨረታዎችን ይመልከቱ' : 'Browse auctions' }}</a>
            </div>
        @endforelse
    </div>
    {{ $results->links() }}
</section>
@endsection

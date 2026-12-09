@php
    $conditionLabel = match ($auction->condition) {
        'used' => 'Used',
        'refurbished' => 'Refurbished',
        default => 'New',
    };
    $conditionTone = match ($auction->condition) {
        'used' => 'bg-ink text-white',
        'refurbished' => 'bg-brand text-white',
        default => 'bg-accent text-ink',
    };
    $publicStatus = $auction->publicStatus();
    $countdownTarget = $publicStatus === 'scheduled' ? $auction->opens_at : $auction->closes_at;
@endphp
<article class="card relative overflow-hidden transition hover:-translate-y-0.5 hover:shadow-[0_24px_60px_-30px_rgba(62,45,105,0.55)]">
    <a href="{{ route('auctions.show', $auction) }}" class="absolute inset-0 z-0 rounded-[1.75rem]" aria-label="View {{ $auction->title }}"></a>
    <div class="relative z-10 pointer-events-none">
    <div class="relative block aspect-[4/3] overflow-hidden bg-brand-soft">
        <img src="{{ $auction->imageUrl() }}" alt="{{ $auction->title }}" class="h-full w-full object-cover" loading="lazy" decoding="async">
    </div>
    <div class="space-y-3 p-3 sm:space-y-4 sm:p-5">
        <div class="min-w-0">
            <div class="flex min-w-0 items-center justify-between gap-2">
                <p class="min-w-0 truncate text-[10px] font-bold tracking-[0.14em] text-ink/45 uppercase sm:text-xs">{{ $auction->category->name ?? 'Auction' }}</p>
                <span class="shrink-0 drop-shadow-sm">
                    @include('partials.status', ['status' => $publicStatus])
                </span>
            </div>
            <h3 class="mt-1 text-sm font-bold text-ink sm:text-xl"><a class="pointer-events-auto" href="{{ route('auctions.show', $auction) }}">{{ $auction->title }}</a></h3>
            <p class="mt-1 font-mono text-[10px] text-ink/45 sm:text-xs">{{ $auction->reference }}</p>
            <p class="mt-1 inline-flex rounded-md border border-accent/25 bg-accent/10 px-2 py-0.5 text-[10px] font-bold text-accent shadow-sm sm:text-xs">Item Condition : {{ $conditionLabel }}</p>
        </div>
        <dl class="grid grid-cols-1 gap-1 text-[11px] sm:gap-1.5 sm:text-xs">
            <div class="flex items-baseline gap-1.5">
                <dt class="inline-flex items-center gap-1.5 text-ink/45">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-3.5 w-3.5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"></rect><path d="M3 10h18M7 15h3"></path></svg>
                    Fee:
                </dt>
                <dd class="font-bold text-ink">{{ money($auction->participation_fee) }}</dd>
            </div>
            <div class="flex items-baseline gap-1.5">
                <dt class="inline-flex items-center gap-1.5 text-ink/45">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-3.5 w-3.5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M8 7.5a3.5 3.5 0 1 0 7 0 3.5 3.5 0 0 0-7 0Z"></path><path d="M4 20a7.5 7.5 0 0 1 15 0M18 5.5a3 3 0 0 1 0 5.8M20 15a6 6 0 0 1 2 4"></path></svg>
                    Bids:
                </dt>
                <dd class="font-bold text-ink">{{ number_format((int) $auction->submitted_bids_count) }} {{ (int) $auction->submitted_bids_count === 1 ? 'bid' : 'bids' }}</dd>
            </div>
            <div class="flex items-baseline gap-1.5">
                <dt class="inline-flex items-center gap-1.5 text-ink/45">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-3.5 w-3.5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="12" cy="12" r="9"></circle><path d="M12 7v5l3 2"></path></svg>
                    {{ $publicStatus === 'scheduled' ? 'Opens' : 'Closes' }}
                </dt>
                <dd class="font-semibold" x-data="countdown('{{ $countdownTarget->toIso8601String() }}', '{{ $publicStatus === 'scheduled' ? 'Open now' : 'Closed' }}')">
                    <span x-text="label"></span>
                </dd>
            </div>
        </dl>
        <div class="flex flex-col items-stretch gap-2 sm:flex-row sm:items-center sm:justify-between">
            <a class="btn btn-ghost pointer-events-auto hidden md:inline-flex w-full sm:w-auto sm:flex-1 sm:px-3" href="{{ route('auctions.show', $auction) }}">View</a>
            @if ($auction->isOpenForBids())
                <a class="btn btn-primary pointer-events-auto w-full sm:w-auto sm:flex-1 sm:px-3" href="{{ route('auctions.show', $auction) }}#participate">Bid Now</a>
            @endif
        </div>
    </div>
    </div>
</article>

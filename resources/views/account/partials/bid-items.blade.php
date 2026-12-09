@foreach ($bids as $bid)
    <article class="card overflow-hidden p-4 text-sm">
        @if ($bid->auction)
            <img src="{{ $bid->auction->imageUrl() }}" alt="" class="aspect-[4/3] w-full rounded-2xl object-cover">
        @else
            <div class="flex aspect-[4/3] items-center justify-center rounded-2xl bg-paper text-sm text-ink/50">Auction is NULL (DELETED)</div>
        @endif
        <div class="mt-3">
            <p class="line-clamp-2 font-bold">{{ $bid->auction?->title ?? 'DELETED' }}</p>
            <p class="mt-1 font-mono text-[11px] font-semibold text-brand">{{ $bid->reference }}</p>
            <p class="mt-2 text-lg font-extrabold text-brand">{{ money($bid->amount) }}</p>
            <div class="mt-2 flex items-center justify-between gap-2">
                @include('partials.status', ['status' => $bid->status])
                @if ($bid->auction)<a class="text-xs font-semibold text-brand" href="{{ route('auctions.show', $bid->auction) }}">View</a>@endif
            </div>
        </div>
    </article>
@endforeach

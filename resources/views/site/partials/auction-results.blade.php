<div class="mt-8 grid grid-cols-2 gap-3 sm:gap-5 lg:grid-cols-4" data-auction-grid>
    @forelse ($auctions as $auction)
        @include('partials.auction-card', ['auction' => $auction])
    @empty
        <div class="card p-8 text-ink/60 sm:col-span-2 lg:col-span-4" data-auction-empty-state>No auctions match this view.</div>
    @endforelse
</div>
<div class="mt-8" data-auction-pagination>{{ $auctions->links() }}</div>
<div
    data-auction-load-more
    data-has-more="{{ $auctions->hasMorePages() ? '1' : '0' }}"
    data-next-page-url="{{ $auctions->nextPageUrl() ?? '' }}"
    aria-hidden="true"
></div>
<p class="auction-load-status" data-auction-load-status role="status" aria-live="polite" hidden></p>
<button class="btn btn-ghost auction-load-retry" type="button" data-auction-load-retry hidden>Retry loading auctions</button>

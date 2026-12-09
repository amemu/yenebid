<div id="featured-auctions-list" class="grid grid-cols-2 gap-3 sm:gap-5 lg:grid-cols-4" aria-live="polite">
    @include('site.partials.featured-auction-cards', ['auctions' => $auctions])
</div>
<p id="featured-auctions-status" class="mt-2 min-h-4 text-xs text-ink/55" role="status" aria-live="polite"></p>

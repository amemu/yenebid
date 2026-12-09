@php($am = app()->getLocale() === 'am')
@forelse ($auctions as $auction)
    @include('partials.auction-card', ['auction' => $auction])
@empty
    <div class="card p-8 text-ink/60 sm:col-span-2 lg:col-span-4">
        {{ $am ? 'በአሁኑ ጊዜ የታተመ የቀጥታ ጨረታ የለም።' : 'No live auctions are published right now.' }}
    </div>
@endforelse

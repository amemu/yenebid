@php($am = app()->getLocale() === 'am')
<div class="hero-banner mb-8 overflow-hidden">
    <div class="grid lg:grid-cols-2">
        <div class="relative z-10 p-8 md:p-10">
            <p class="kicker text-accent">Catalog</p>
            <h1 class="mt-3 text-4xl font-extrabold md:text-5xl">{{ $pageContent?->localized('title') ?: ($am ? 'ቀጥታ፣ የሚመጡ እና የተጠናቀቁ ጨረታዎች' : 'Auctions listing') }}</h1>
            <p class="mt-3 max-w-lg text-indigo-100">{{ $pageContent?->localized('body') ?: ($am ? 'ከመሳተፍዎ በፊት የጨረታ መጠን ክልሉን፣ የመግቢያ ክፍያውን እና የመዝጊያ ሰዓቱን ይመልከቱ።' : 'Browse active, upcoming, and completed auctions. Open a listing to review the item, bid range, and entry fee before you join.') }}</p>
        </div>
        <div class="relative min-h-56">
            <img src="{{ $heroImageUrl ?: 'https://images.unsplash.com/photo-1441986300917-64674bd600d8?auto=format&fit=crop&w=1200&q=80' }}" alt="Auction gallery" class="absolute inset-0 h-full w-full object-cover" loading="lazy" decoding="async">
        </div>
    </div>
</div>

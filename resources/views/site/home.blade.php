@extends('layouts.app')
@section('content')
@php
    $am = app()->getLocale() === 'am';
    $homeHeroImage = $heroImageUrl ?: 'https://images.unsplash.com/photo-1607083206968-13611e3d76db?auto=format&fit=crop&w=2000&q=80';
@endphp
<section class="relative isolate min-h-0 overflow-hidden bg-[#2a1b4a] text-white md:min-h-[90vh]">
    <img
        data-home-hero-desktop
        src="{{ $homeHeroImage }}"
        alt=""
        class="absolute inset-0 hidden h-full w-full object-cover object-right md:block"
    >
    <div data-home-hero-mobile-frame class="aspect-[1.4/1] w-full overflow-hidden md:hidden">
        <img data-home-hero-mobile src="{{ $homeHeroImage }}" alt="" class="h-full w-full object-cover object-right">
    </div>
    <div class="home-hero-orbit pointer-events-none absolute -top-24 -right-16 hidden h-[28rem] w-[28rem] rounded-full border border-accent/30 opacity-70 md:block"></div>
    <div class="pointer-events-none absolute bottom-[-8rem] left-[-6rem] hidden h-80 w-80 rounded-[3rem] border border-white/10 bg-white/5 rotate-12 backdrop-blur-sm md:block"></div>
    <div class="pointer-events-none absolute top-1/3 right-[8%] hidden h-40 w-40 rounded-3xl border border-white/15 bg-accent/10 rotate-6 lg:block"></div>

    <div class="relative mx-auto flex min-h-0 max-w-6xl flex-col justify-start px-5 pb-10 sm:px-4 sm:py-16 md:min-h-[90vh] md:justify-center md:py-24">
        <h1 class="mt-0 max-w-full font-display text-[clamp(1.75rem,7.2vw,2.35rem)] font-extrabold leading-[1.03] tracking-tight md:mt-6 md:max-w-3xl md:text-[clamp(1.15rem,calc(0.55rem+4.6vw),4.5rem)] md:leading-[1.08]">
            <span class="bg-gradient-to-r from-accent via-[#ffd27a] to-accent bg-clip-text text-transparent">{{ $homePage?->localized('title') ?: ($am ? 'በልዩ ዝቅተኛ ጨረታ ያሸንፉ' : 'Win with the lowest unique bid') }}</span>
        </h1>
        <p class="mt-2 max-w-xl text-xs leading-5 text-indigo-100/90 sm:text-sm md:mt-4 md:text-base lg:text-lg">
            {{ $homePage?->localized('body') ?: ($am ? 'የመግቢያ ክፍያውን ብቻ ይክፈሉ። የማሸነፊያ ጨረታው ከተለየ በኋላ ክፍያውን በዕቃ ርክክብ ጊዜ ያጠናቅቁ።' : 'Pay only the entry fee to submit a sealed bid. If you win, pay the winning amount at item handover.') }}
        </p>

        <form
            class="mt-4 w-full max-w-2xl rounded-2xl border-0 bg-transparent p-0 shadow-none md:mt-6 md:rounded-[1.5rem] md:border md:border-white/20 md:bg-white/12 md:p-2 md:shadow-[0_24px_60px_-40px_rgba(0,0,0,0.55)] md:backdrop-blur-xl"
            action="{{ route('auctions.index') }}"
            method="GET"
        >
            <input type="hidden" name="status" value="live">
            <div class="flex items-stretch gap-2">
                <label
                    class="relative min-w-0 flex-1"
                    x-data="auctionSearchSuggest(@js(route('api.auctions.suggest')), @js(request('q')))"
                    @click.outside="open = false"
                >
                    <span class="pointer-events-none absolute top-1/2 left-3 z-10 -translate-y-1/2 text-ink/35">
                        <svg xmlns="http://www.w3.org/2000/svg" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
                    </span>
                    <input
                        class="field h-11 border-0 bg-white py-2.5 pr-3 pl-10 text-xs text-ink placeholder:text-ink/40 sm:h-12 sm:text-sm md:h-12 md:text-sm"
                        name="q"
                        placeholder="Search auctions or categories…"
                        value="{{ request('q') }}"
                        autocomplete="off"
                        x-model="query"
                        @input.debounce.250ms="search()"
                        @focus="if (items.length) open = true"
                        @keydown.escape.prevent="open = false"
                        @keydown.arrow-down.prevent="move(1)"
                        @keydown.arrow-up.prevent="move(-1)"
                        @keydown.enter="if (open && items[active]) { $event.preventDefault(); go(items[active].url) }"
                    >
                    <div
                        class="absolute top-[calc(100%+0.4rem)] right-0 left-0 z-[90] overflow-hidden rounded-[1.25rem] border border-line bg-white p-1 text-ink shadow-[0_24px_60px_-30px_rgba(62,45,105,0.5)]"
                        x-show="open && items.length"
                        x-cloak
                    >
                        <template x-for="(item, index) in items" :key="item.slug">
                            <button
                                type="button"
                                class="flex w-full items-start justify-between gap-3 rounded-[0.9rem] px-3 py-2 text-left transition hover:bg-brand-soft"
                                :class="index === active && 'bg-brand-soft'"
                                @mousedown.prevent="go(item.url)"
                                @mouseenter="active = index"
                            >
                                <span class="min-w-0">
                                    <span class="block truncate text-[10px] font-bold tracking-wide text-brand uppercase" x-text="item.category"></span>
                                    <span class="block truncate text-sm font-semibold" x-text="item.title"></span>
                                    <span class="mt-0.5 block font-mono text-[10px] text-ink/45" x-text="item.reference"></span>
                                </span>
                                <span class="shrink-0 text-[10px] font-bold tracking-wide text-brand uppercase" x-text="item.status"></span>
                            </button>
                        </template>
                    </div>
                </label>
                <button class="btn btn-accent h-11 w-11 shrink-0 px-0 sm:h-12 sm:w-auto sm:px-5 md:h-12" type="submit" aria-label="Search">
                    <svg class="h-4 w-4 sm:hidden" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
                    <span class="hidden text-sm sm:inline">Search</span>
                </button>
            </div>
        </form>

        <div class="mt-4 flex w-full flex-row gap-2 md:mt-6 md:w-auto md:flex-wrap">
            <a class="btn min-w-0 flex-1 bg-white px-3 py-2.5 text-center text-xs text-brand sm:text-sm md:flex-none md:px-6 md:py-3 md:text-base" href="{{ route('auctions.index', ['status' => 'live']) }}">{{ $am ? 'ቀጥታ ጨረታዎችን ይመልከቱ' : 'Browse live auctions' }}</a>
            <a class="btn min-w-0 flex-1 border border-white/30 bg-white/10 px-3 py-2.5 text-center text-xs text-white hover:bg-white/20 sm:text-sm md:flex-none md:px-6 md:py-3 md:text-base" href="#how-it-works">{{ $am ? 'እንዴት እንደሚሰራ' : 'How it works' }}</a>
        </div>
    </div>
</section>

<section class="page-shell pt-8 pb-3 md:pt-10 md:pb-5">
    <div class="mb-4 flex flex-wrap items-end justify-between gap-4">
        <div>
            <p class="kicker">Featured</p>
            <h2 class="section-title">{{ $am ? 'የቀጥታ እቃዎች እና ሌሎችም' : 'Live Items & more' }}</h2>
        </div>
        <div class="flex flex-nowrap items-center gap-2">
            <label class="sr-only" for="featured-auction-sort">{{ $am ? 'የጨረታ ዝርዝር አደራደር' : 'Sort live items' }}</label>
            <select id="featured-auction-sort" class="field h-10 min-w-40 shrink-0" data-featured-sort data-last-value="random" data-url="{{ route('api.auctions.featured') }}">
                <option value="random" selected>{{ $am ? 'በዘፈቀደ' : 'Random' }}</option>
                <option value="newest">{{ $am ? 'አዲስ የተለጠፉ' : 'Recently posted' }}</option>
                <option value="fee">{{ $am ? 'ዝቅተኛ መግቢያ ክፍያ' : 'Lowest entry fee' }}</option>
            </select>
            <a class="btn btn-ghost shrink-0" href="{{ route('auctions.index') }}">{{ $am ? 'ሁሉንም ይመልከቱ' : 'View all' }}</a>
        </div>
    </div>
    @php($featuredItems = $featured->concat($live->whereNotIn('id', $featured->pluck('id')))->take(4))
    @include('site.partials.featured-auctions', ['auctions' => $featuredItems])
</section>

<section class="page-shell pt-5 md:pt-7">
    <div class="mb-5 flex items-end justify-between">
        <div>
            <p class="kicker">Shop by category</p>
            <h2 class="section-title">Product categories</h2>
        </div>
    </div>
    <div class="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
        @foreach ($categories as $category)
            <a href="{{ route('auctions.index', ['status' => 'live', 'category' => $category->id]) }}" class="card group overflow-hidden hover:border-brand">
                <div class="aspect-[5/3] bg-brand-soft">
                    <img src="{{ $categoryImages[$category->slug] ?? 'https://images.unsplash.com/photo-1441986300917-64674bd600d8?auto=format&fit=crop&w=800&q=80' }}" alt="{{ $category->name }}" class="h-full w-full object-cover transition duration-500 group-hover:scale-105">
                </div>
                <div class="p-4">
                    <p class="font-bold">{{ $category->name }}</p>
                    <p class="mt-1 text-sm text-ink/55">{{ $category->description }}</p>
                </div>
            </a>
        @endforeach
    </div>
</section>

<section class="page-shell" id="how-it-works">
    <div class="mb-8 text-center">
        <p class="kicker">{{ $am ? 'እንዴት እንደሚሰራ' : 'How it works' }}</p>
        <h2 class="mt-3 text-3xl font-extrabold md:text-4xl">{{ $am ? 'ከምዝገባ እስከ ልዩ ድል' : 'From register to unique win' }}</h2>
        <p class="mx-auto mt-3 max-w-2xl text-ink/60">{{ $am ? 'አራት ቀላል እርምጃዎች። ለመቀላቀል የመግቢያ ክፍያ ይክፈሉ፣ በታተመው ዝቅተኛና ከፍተኛ መጠን መካከል የታሸገ ጨረታ ያቅርቡ፣ ካሸነፉ ብቻ የማሸነፊያውን መጠን ይክፈሉ።' : 'Four simple steps. Pay the entry fee to join, submit a sealed bid within the published min–max range, and pay the winning amount only if you win.' }}</p>
    </div>

    <div class="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
        @forelse ($steps->take(4) as $index => $step)
            <article class="card p-4 text-center sm:p-6">
                <span class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl {{ $index === 3 ? 'bg-accent/30 text-ink' : 'bg-brand-soft text-brand' }} text-xl font-extrabold">{{ str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT) }}</span>
                <p class="mt-5 text-xs font-bold tracking-[0.16em] text-brand uppercase">{{ $am ? 'እርምጃ' : 'Step' }} {{ $index + 1 }}</p>
                <h3 class="mt-2 text-lg font-bold">{{ $step->localized('title') }}</h3>
                <p class="mt-2 text-sm text-ink/60">{{ strip_tags((string) $step->localized('body')) }}</p>
            </article>
        @empty
            <p class="card p-6 text-sm text-ink/60 lg:col-span-4">{{ $am ? 'የጨረታ እርምጃዎች በቅርቡ ይታያሉ።' : 'The auction steps will be available soon.' }}</p>
        @endforelse
    </div>

    <div class="mt-8 text-center">
        <a class="btn btn-primary" href="{{ route('how') }}">{{ $am ? 'ሙሉ መመሪያውን ያንብቡ' : 'Read the full guide' }}</a>
    </div>
</section>

<section class="page-shell">
    <div class="grid gap-8 lg:grid-cols-2">
        <div>
            <p class="kicker">Ending soon</p>
            <h2 class="section-title">Closing countdowns</h2>
            <div class="mt-5 space-y-3">
                @forelse ($ending as $auction)
                    <a class="card group flex overflow-hidden hover:border-brand" href="{{ route('auctions.show', $auction) }}">
                        <img src="{{ $auction->imageUrl() }}" alt="" class="h-24 w-28 shrink-0 object-cover transition duration-500 group-hover:scale-105 sm:h-28 sm:w-32">
                        <span class="flex min-w-0 flex-1 items-center justify-between gap-3 p-4">
                            <span>
                                <span class="block font-bold leading-snug">{{ $auction->title }}</span>
                                <span class="mt-1 block text-sm text-ink/50" x-data="countdown('{{ $auction->closes_at->toIso8601String() }}')" x-text="label"></span>
                            </span>
                            @include('partials.status', ['status' => 'live'])
                        </span>
                    </a>
                @empty
                    <p class="text-ink/60">Nothing is in its final stretch.</p>
                @endforelse
            </div>
        </div>
        <div>
            <p class="kicker">Upcoming</p>
            <h2 class="section-title">Opening next</h2>
            <div class="mt-5 space-y-3">
                @forelse ($upcoming as $auction)
                    <a class="card group flex overflow-hidden hover:border-brand" href="{{ route('auctions.show', $auction) }}">
                        <img src="{{ $auction->imageUrl() }}" alt="" class="h-24 w-28 shrink-0 object-cover transition duration-500 group-hover:scale-105 sm:h-28 sm:w-32">
                        <span class="flex min-w-0 flex-1 items-center justify-between gap-3 p-4">
                            <span>
                            <span class="font-bold leading-snug">{{ $auction->title }}</span>
                            <span class="mt-1 text-sm text-ink/50">Opens {{ $auction->opens_at->timezone(config('app.timezone'))->format('d M Y, H:i') }}</span>
                            <span class="mt-1 block text-sm font-semibold text-brand" x-data="countdown('{{ $auction->opens_at->toIso8601String() }}', 'Open now')">
                                Opens in <span x-text="label">—</span>
                            </span>
                            </span>
                            @include('partials.status', ['status' => $auction->publicStatus()])
                        </span>
                    </a>
                @empty
                    <p class="text-ink/60">No upcoming auctions are scheduled.</p>
                @endforelse
            </div>
        </div>
    </div>
</section>

<section class="page-shell">
    <div class="mb-6 flex items-end justify-between">
        <div>
            <p class="kicker">Winners</p>
            <h2 class="section-title">Published results</h2>
        </div>
        <a class="btn btn-ghost" href="{{ route('winners') }}">All winners</a>
    </div>
    <div class="grid grid-cols-2 gap-3 sm:gap-5 lg:grid-cols-4">
        @forelse ($winners as $result)
            @if ($result->auction)
            <a class="card group overflow-hidden hover:border-brand" href="{{ route('auctions.show', $result->auction) }}">
            @else
            <div class="card group overflow-hidden opacity-75">
            @endif
                <div class="relative aspect-[16/10] overflow-hidden bg-brand-soft">
                    @if ($result->auction)
                        <img src="{{ $result->auction->imageUrl() }}" alt="" class="h-full w-full object-cover transition duration-500 group-hover:scale-105">
                    @else
                        <div class="flex h-full items-center justify-center bg-paper text-sm text-ink/50">Auction is NULL (DELETED)</div>
                    @endif
                    <div class="absolute inset-x-0 bottom-0 bg-gradient-to-t from-ink/70 to-transparent p-4 pt-10">
                        <p class="text-sm font-semibold text-white">{{ money($result->winning_amount) }}</p>
                    </div>
                </div>
                <div class="p-5">
                    <p class="text-xs font-semibold tracking-wide text-ink/45 uppercase">{{ $result->published_at?->timezone(config('app.timezone'))->format('d M Y') }}</p>
                    <p class="mt-2 font-bold leading-snug">{{ $result->auction?->title ?? 'DELETED' }}</p>
                    <div class="mt-4 flex items-center gap-3 border-t border-line pt-4">
                        @if ($result->winner?->avatarUrl())
                            <img src="{{ $result->winner->avatarUrl() }}" alt="" class="h-9 w-9 rounded-full object-cover">
                        @else
                            <span class="inline-flex h-9 w-9 items-center justify-center rounded-full bg-brand text-xs font-bold text-white">{{ $result->winner?->initials() ?: '?' }}</span>
                        @endif
                        <div>
                            <p class="text-xs text-ink/45">Winner</p>
                            <p class="text-sm font-semibold">{{ mask_name($result->winner?->name) }}</p>
                        </div>
                    </div>
                </div>
            @if ($result->auction)</a>@else</div>@endif
        @empty
            <div class="card col-span-full p-8 text-ink/60">No winners have been published yet.</div>
        @endforelse
    </div>
</section>

@if (($faqs ?? collect())->isNotEmpty())
<section class="page-shell pb-16">
    <p class="kicker">FAQ</p>
    <h2 class="section-title">{{ $am ? 'የተለመዱ ጥያቄዎች' : 'Common questions' }}</h2>
    <div class="mt-6 grid gap-4 md:grid-cols-2">
        @foreach ($faqs as $faq)
            <article class="card p-5">
                <h3 class="font-bold">{{ $faq->localized('title') }}</h3>
                <div class="mt-2 text-sm text-ink/65">{!! nl2br(e(strip_tags((string) $faq->localized('body')))) !!}</div>
            </article>
        @endforeach
    </div>
</section>
@endif
@endsection

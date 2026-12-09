@extends('layouts.app')
@section('content')
@php($am = app()->getLocale() === 'am')
<div class="page-shell space-y-12 py-8 sm:py-12">
    <section class="hidden md:block relative isolate overflow-hidden rounded-[2rem] bg-[#1a1230] text-white shadow-[0_28px_80px_-36px_rgba(26,18,48,.6)]">
        @if ($bonusPage->heroImageUrl())
            <img class="absolute inset-0 h-full w-full object-cover" src="{{ $bonusPage->heroImageUrl() }}" alt="" fetchpriority="high">
        @endif
        <div class="absolute inset-0 bg-gradient-to-br from-[#1a1230]/95 via-[#3e2d69]/85 to-[#2a1b4a]/90"></div>
        <div class="pointer-events-none absolute -right-20 -top-24 h-80 w-80 rounded-full border border-[#f4a032]/30"></div>
        <div class="pointer-events-none absolute -bottom-24 right-[28%] h-64 w-64 rotate-12 rounded-[3rem] border border-white/10 bg-white/[.04]"></div>
        <div class="relative grid gap-8 px-6 py-10 sm:px-10 sm:py-14 lg:grid-cols-[1.25fr_.75fr] lg:items-center">
            <div>
                <p class="text-xs font-bold tracking-[.2em] text-[#f4a032] uppercase">{{ $am ? 'የYeneBid ሽልማቶች' : 'YeneBid rewards' }}</p>
                <h1 class="mt-3 max-w-3xl text-4xl font-extrabold tracking-tight sm:text-5xl">{{ $bonusPage->localized('title') }}</h1>
                <p class="mt-4 max-w-2xl leading-relaxed text-white/80">{{ $bonusPage->localized('body') }}</p>
                <a class="btn btn-accent mt-6" href="{{ $user ? route('wallet.index') : route('register') }}">{{ $am ? ($user ? ($bonusPage->cta_label_am ?: 'ቦርሳዎን ይክፈቱ') : 'አሁን ይመዝገቡ') : ($user ? ($bonusPage->cta_label_en ?: 'Open wallet') : 'Register now') }}</a>
                <div class="mt-5">
                </div>
            </div>
            <div class="hidden rounded-3xl border border-white/15 bg-white/10 p-6 backdrop-blur md:block">
                <p class="text-sm font-bold text-[#f4a032]">{{ $am ? 'እንዴት ይሰራል' : 'How it works' }}</p>
                <ol class="mt-4 space-y-4 text-sm text-white/85">
                    <li class="flex gap-3"><span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-[#f4a032] font-bold text-[#1a1230]">1</span><span>{{ $am ? 'የተረጋገጠ መለያ ይፍጠሩ።' : 'Create and verify your participant account.' }}</span></li>
                    <li class="flex gap-3"><span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-[#f4a032] font-bold text-[#1a1230]">2</span><span>{{ $am ? 'የተሳትፎ እና የተቀማጭ ህጎችን ይከተሉ።' : 'Meet the published bidding or deposit rules.' }}</span></li>
                    <li class="flex gap-3"><span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-[#f4a032] font-bold text-[#1a1230]">3</span><span>{{ $am ? 'ቦነሱ ወደ ቦነስ ሂሳብዎ ይገባል።' : 'Use credited bonus funds on eligible bids before expiry.' }}</span></li>
                </ol>
            </div>
        </div>
    </section>

    @auth
        <section class="grid gap-4 sm:grid-cols-2">
            <article class="stat-card"><p class="text-sm text-ink/55">{{ $am ? 'የጥሬ ገንዘብ ሂሳብ' : 'Cash balance' }}</p><p class="mt-2 text-3xl font-extrabold text-brand">{{ money($wallet->available_balance) }}</p></article>
            <article class="stat-card stat-card-muted"><p class="text-sm text-ink/55">{{ $am ? 'የቦነስ ሂሳብ · ለጨረታ ብቻ' : 'Bonus balance · bidding only' }}</p><p class="mt-2 text-3xl font-extrabold text-brand">{{ money($wallet->bonus_balance) }}</p></article>
        </section>
    @endauth

    <section>
        <div class="mb-5 flex flex-wrap items-end justify-between gap-3">
            <div><p class="kicker">{{ $am ? 'የአሁኑ ዘመቻዎች' : 'Current campaigns' }}</p><h2 class="text-2xl font-extrabold">{{ $am ? 'የቦነስ ዓይነቶች' : 'Available bonuses' }}</h2></div>
            <p class="text-sm text-ink/55">{{ $am ? 'የነቁ እና በዘመቻ ጊዜ ውስጥ ያሉ ብቻ' : 'Only enabled campaigns within their active dates are listed.' }}</p>
        </div>
        @if ($programs->isEmpty())
            <div class="card p-8 text-center"><p class="text-lg font-bold">{{ $am ? 'በአሁኑ ጊዜ ንቁ ቦነስ የለም' : 'No bonus campaigns are active right now' }}</p><p class="mt-2 text-sm text-ink/55">{{ $am ? 'አዲስ ሽልማቶችን በኋላ ይመልከቱ።' : 'Check back later for new rewards.' }}</p></div>
        @else
            <div class="grid gap-5 md:grid-cols-2 xl:grid-cols-3">
                @foreach ($programs as $program)
                    <article class="card overflow-hidden transition hover:-translate-y-1 hover:shadow-lg">
                        @if ($program->banner_path)
                            <img class="aspect-[2/1] w-full object-cover" src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($program->banner_path) }}" alt="" loading="lazy">
                        @else
                            <div class="flex aspect-[2/1] items-center justify-center bg-gradient-to-br from-brand to-[#5b45a0] text-2xl font-extrabold text-white">YeneBid</div>
                        @endif
                        <div class="space-y-3 p-5">
                            <div class="flex items-start justify-between gap-3">
                                <h3 class="text-xl font-extrabold">{{ $program->localized('title') }}</h3>
                                <span class="shrink-0 rounded-full bg-[#f4a032]/20 px-3 py-1 text-sm font-bold text-[#8a5100]">
                                    @if ($program->type === 'deposit' && is_array($program->deposit_tiers) && $program->deposit_tiers !== [])
                                        {{ $am ? 'የተቀማጭ ደረጃዎች' : 'Tiered deposit rates' }}
                                    @elseif ($program->type === 'deposit' && $program->deposit_percentage !== null)
                                        {{ number_format((float) $program->deposit_percentage, 2) }}% {{ $am ? 'ቦነስ' : 'deposit bonus' }}
                                    @else
                                        {{ money($program->amount) }}
                                    @endif
                                </span>
                            </div>
                            <p class="text-sm leading-relaxed text-ink/65">{{ $program->localized('description') }}</p>
                            @if ($program->type === 'loyalty')
                                <p class="text-xs font-semibold text-ink/55">{{ $am ? 'የሚያስፈልጉ ትክክለኛ ጨረታዎች' : 'Qualifying accepted bids required' }}: {{ $program->loyalty_required_bids }}</p>
                            @elseif ($program->type === 'deposit')
                                @if (is_array($program->deposit_tiers) && $program->deposit_tiers !== [])
                                    <div class="rounded-2xl bg-paper p-3">
                                        <p class="text-xs font-bold text-ink/65">{{ $am ? 'የተቀማጭ መጠን እና ቦነስ' : 'Deposit amount and bonus rate' }}</p>
                                        <ul class="mt-2 space-y-1.5 text-xs font-semibold text-ink/70">
                                            @foreach ($program->deposit_tiers as $tier)
                                                <li class="flex flex-wrap justify-between gap-2">
                                                    <span>{{ $am ? 'ከ' : 'From' }} {{ money($tier['minimum']) }} {{ $am ? 'እስከ' : 'to' }} {{ filled($tier['maximum'] ?? null) ? money($tier['maximum']) : ($am ? 'እና ከዚያ በላይ' : 'and above') }}</span>
                                                    <span class="text-brand">{{ number_format((float) $tier['percentage'], 2) }}%</span>
                                                </li>
                                            @endforeach
                                        </ul>
                                        <p class="mt-2 text-[11px] text-ink/50">{{ $am ? 'ገደቦቹ ተካትተዋል። ደረጃዎች በአንድ መጠን ሲገናኙ ከፍተኛ ዝቅተኛ ገደብ ያለው ይተገበራል። ከክልሎቹ ውጭ ቦነስ አይሰጥም።' : 'Both ends are included. At a shared boundary, the tier with the higher minimum applies. Deposits outside these ranges do not receive a deposit bonus.' }}</p>
                                    </div>
                                @else
                                    <p class="text-xs font-semibold text-ink/55">{{ $am ? 'ዝቅተኛ አንድ ጊዜ ተቀማጭ' : 'Minimum single confirmed deposit' }}: {{ money($program->deposit_minimum) }}</p>
                                @endif
                                @if ($program->deposit_cap !== null)
                                    <p class="text-xs text-ink/50">{{ $am ? 'ከፍተኛ ቦነስ በአንድ ተቀማጭ' : 'Maximum bonus per deposit' }}: {{ money($program->deposit_cap) }}</p>
                                @endif
                            @endif
                            <p class="text-xs text-ink/50">{{ $program->expiry_days ? ($am ? 'ከተቀበሉ በኋላ '.$program->expiry_days.' ቀናት ያገለግላል' : 'Valid for '.$program->expiry_days.' days after credit') : ($am ? 'ጊዜ አያበቃበትም' : 'Does not expire') }}</p>
                            @if ($user && $program->type === 'loyalty')
                                @php($userProgress = $progress->get($program->id))
                                <div class="rounded-2xl bg-paper p-3">
                                    <div class="flex justify-between text-xs font-semibold"><span>{{ $am ? 'የጨረታ ሂደት' : 'Your bid progress' }}</span><span>{{ $userProgress['progress'] }} / {{ $userProgress['needed'] }}</span></div>
                                    <div class="mt-2 h-2 overflow-hidden rounded-full bg-line"><div class="h-full rounded-full bg-brand" style="width: {{ min(100, round(100 * $userProgress['progress'] / $userProgress['needed'])) }}%"></div></div>
                                </div>
                            @endif
                            @if ($program->localized('terms'))
                                <details class="rounded-2xl border border-line px-3 py-2 text-sm">
                                    <summary class="cursor-pointer font-semibold text-brand">{{ $am ? 'ህጎችን ይመልከቱ' : 'Learn more / Terms' }}</summary>
                                    <p class="mt-2 whitespace-pre-line text-ink/65">{{ $program->localized('terms') }}</p>
                                </details>
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>
        @endif
    </section>

    @auth
        <section class="card p-5 sm:p-7">
            <div class="flex items-center justify-between gap-3">
                <div><p class="kicker">{{ $am ? 'የእርስዎ ሽልማቶች' : 'Your rewards' }}</p><h2 class="text-xl font-extrabold">{{ $am ? 'የቦነስ ታሪክ' : 'Bonuses received' }}</h2></div>
                <a class="text-sm font-semibold text-brand" href="{{ route('wallet.index') }}">{{ $am ? 'Wallet ይክፈቱ' : 'Open wallet' }}</a>
            </div>
            <div class="mt-4 space-y-2">
                @forelse ($history as $bonus)
                    <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-paper px-4 py-3">
                        <div><p class="font-semibold">{{ $bonus->program?->localized('title') ?? ($am ? 'ቦነስ' : 'Bonus') }}</p><p class="text-xs text-ink/50">{{ $am ? 'የተሰጠበት ቀን ' : 'Credited ' }}{{ $bonus->credited_at?->timezone(config('app.timezone'))->format('d M Y H:i') }}</p></div>
                        <div class="text-right"><p class="font-bold">{{ money($bonus->amount) }} {{ $am ? 'ተቀብለዋል' : 'credited' }}</p></div>
                    </div>
                @empty
                    <p class="rounded-2xl bg-paper p-4 text-sm text-ink/55">{{ $am ? 'ገና ቦነስ አልተቀበሉም።' : 'You have not received a bonus yet.' }}</p>
                @endforelse
            </div>
        </section>
    @endauth

    <section class="grid gap-5 lg:grid-cols-2">
        <article class="card p-5 sm:p-7">
            <h2 class="text-xl font-extrabold">{{ $am ? 'ጥያቄዎች' : 'Frequently asked questions' }}</h2>
            @foreach ($bonusFaqs as $faq)
                <details class="border-b border-line py-3">
                    <summary class="cursor-pointer font-semibold">{{ $faq->localized('title') }}</summary>
                    <p class="mt-2 whitespace-pre-line text-sm text-ink/60">{{ $faq->localized('body') }}</p>
                </details>
            @endforeach
        </article>
        <article class="card p-5 sm:p-7">
            <h2 class="text-xl font-extrabold">{{ $am ? 'ህጎች እና ግልጽነት' : 'Terms and safeguards' }}</h2>
            @foreach ($bonusTerms as $term)
                <h3 class="mt-4 font-bold">{{ $term->localized('title') }}</h3>
                <p class="mt-2 whitespace-pre-line text-sm leading-relaxed text-ink/60">{{ $term->localized('body') }}</p>
            @endforeach
        </article>
    </section>
</div>
@endsection

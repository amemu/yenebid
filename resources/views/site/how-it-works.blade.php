@extends('layouts.app')
@section('content')
@php($am = app()->getLocale() === 'am')
<div class="page-shell">
    <div class="hero-banner relative mb-10 overflow-hidden">
        @if ($page->heroImageUrl())
            <img src="{{ $page->heroImageUrl() }}" alt="" class="absolute inset-0 h-full w-full object-cover">
            <div class="absolute inset-0 bg-gradient-to-br from-brand/90 via-brand/75 to-[#1a1230]/90"></div>
        @endif
        <div class="relative z-10 max-w-2xl p-8 md:p-12">
            <p class="kicker text-accent">{{ $am ? 'መመሪያ' : 'Guide' }}</p>
            <h1 class="mt-3 text-4xl font-extrabold md:text-5xl">{{ $page->localized('title') }}</h1>
            <p class="mt-4 text-lg text-indigo-100">{{ strip_tags((string) $page->localized('body')) }}</p>
        </div>
    </div>

    @if ($steps->isNotEmpty())
        <section class="mb-12">
            <p class="kicker">{{ $am ? 'እርምጃዎች' : 'Steps' }}</p>
            <h2 class="section-title">{{ $am ? 'ከመቀላቀል እስከ ልዩ ድል' : 'From join to unique win' }}</h2>
            <div class="mt-6 grid gap-4 md:grid-cols-2">
                @foreach ($steps as $index => $step)
                    <article class="card p-6">
                        <p class="text-xs font-bold tracking-[0.16em] text-brand uppercase">{{ $am ? 'እርምጃ' : 'Step' }} {{ $index + 1 }}</p>
                        <h3 class="mt-2 text-xl font-bold">{{ $step->localized('title') }}</h3>
                        <div class="mt-2 text-sm text-ink/65">{!! nl2br(e(strip_tags((string) $step->localized('body')))) !!}</div>
                    </article>
                @endforeach
            </div>
        </section>
    @endif

    <section x-data="{ open: 0 }">
        <p class="kicker">{{ $am ? 'ጥያቄዎች' : 'FAQ' }}</p>
        <h2 class="section-title">{{ $am ? 'የተለመዱ ጥያቄዎች' : 'Common questions' }}</h2>
        <div class="mt-6 space-y-3">
            @forelse ($faqs as $index => $faq)
                <article class="card overflow-hidden">
                    <button
                        type="button"
                        class="flex w-full items-center justify-between gap-4 px-5 py-4 text-left"
                        @click="open = open === {{ $index }} ? null : {{ $index }}"
                    >
                        <span class="font-bold">{{ $faq->localized('title') }}</span>
                        <span class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-brand-soft text-brand" x-text="open === {{ $index }} ? '−' : '+'"></span>
                    </button>
                    <div class="border-t border-line px-5 pb-5 text-sm text-ink/65" x-show="open === {{ $index }}" x-cloak>
                        {!! nl2br(e(strip_tags((string) $faq->localized('body')))) !!}
                    </div>
                </article>
            @empty
                <div class="card p-6 text-ink/60">{{ $am ? 'በአስተዳዳሪው CMS ውስጥ ከታተመ በኋላ ጥያቄዎች እዚህ ይታያሉ።' : 'FAQ content will appear here once published in the admin CMS.' }}</div>
            @endforelse
        </div>
    </section>

    <div class="mt-10 flex flex-wrap gap-3">
        <a class="btn btn-primary" href="{{ route('auctions.index', ['status' => 'live']) }}">{{ $am ? 'ቀጥታ ጨረታዎችን ይመልከቱ' : 'Browse live auctions' }}</a>
        <a class="btn btn-ghost" href="{{ route('contact') }}">{{ $am ? 'ያግኙን' : 'Contact us' }}</a>
    </div>
</div>
@endsection

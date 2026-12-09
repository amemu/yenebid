@extends('layouts.app')
@section('content')
@php($am = app()->getLocale() === 'am')
<div class="page-shell py-10">
    <div class="mb-8 max-w-3xl">
        <p class="kicker">{{ $am ? 'ድጋፍ' : 'Support' }}</p>
        <h1 class="section-title">{{ $page->localized('title') }}</h1>
        <p class="mt-3 text-ink/65">{{ $am ? 'የ'.platform_name().' አጠቃቀም መመሪያ — የቦርሳ ተቀማጭ፣ የታሸገ ጨረታ፣ ውጤት፣ ዕቃ መሰብሰብ እና ድጋፍ።' : 'Everything you need to use '.platform_name().' — wallet deposits, sealed bids, results, collection, and support.' }}</p>
    </div>

    <div class="grid gap-8 lg:grid-cols-[220px_minmax(0,1fr)]">
        <aside class="card h-fit p-4 text-sm lg:sticky lg:top-24">
            <p class="text-xs font-bold tracking-[0.16em] text-ink/40 uppercase">{{ $am ? 'በዚህ ገጽ ላይ' : 'On this page' }}</p>
            <nav class="mt-3 space-y-2">
                <a class="block font-semibold text-brand hover:underline" href="#getting-started">{{ $am ? 'መጀመር' : 'Getting started' }}</a>
                <a class="block font-semibold text-brand hover:underline" href="#wallet">{{ $am ? 'ቦርሳ' : 'Wallet' }}</a>
                <a class="block font-semibold text-brand hover:underline" href="#how-auctions-work">{{ $am ? 'ጨረታዎች እንዴት ይሰራሉ' : 'How auctions work' }}</a>
                <a class="block font-semibold text-brand hover:underline" href="#joining-and-bidding">{{ $am ? 'መቀላቀል እና ጨረታ ማቅረብ' : 'Joining &amp; bidding' }}</a>
                <a class="block font-semibold text-brand hover:underline" href="#results">{{ $am ? 'ውጤቶች' : 'Results' }}</a>
                <a class="block font-semibold text-brand hover:underline" href="#collection">{{ $am ? 'መሰብሰብ' : 'Collection' }}</a>
                <a class="block font-semibold text-brand hover:underline" href="#refunds">{{ $am ? 'ተመላሽ ክፍያ' : 'Refunds' }}</a>
                <a class="block font-semibold text-brand hover:underline" href="#account-security">{{ $am ? 'ደህንነት' : 'Security' }}</a>
                <a class="block font-semibold text-brand hover:underline" href="#support">{{ $am ? 'ድጋፍ' : 'Support' }}</a>
            </nav>
            <div class="mt-5 border-t border-line pt-4 space-y-2">
                <a class="block text-ink/70 hover:text-brand" href="{{ route('how') }}">{{ $am ? 'እንዴት እንደሚሰራ' : 'How it works' }}</a>
                <a class="block text-ink/70 hover:text-brand" href="{{ route('terms') }}">{{ $am ? 'ውሎች' : 'Terms' }}</a>
                <a class="block text-ink/70 hover:text-brand" href="{{ route('contact') }}">{{ $am ? 'ያግኙን' : 'Contact' }}</a>
                <a class="block text-ink/70 hover:text-brand" href="{{ route('support.index') }}">{{ $am ? 'የድጋፍ ቲኬቶች' : 'Support tickets' }}</a>
            </div>
        </aside>

        <div class="card p-6 sm:p-8">
            <div class="cms-prose text-stone-700">
                {!! $page->localized('body') !!}
            </div>
        </div>
    </div>
</div>
@endsection

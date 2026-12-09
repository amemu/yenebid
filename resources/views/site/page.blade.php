@extends('layouts.app')
@section('content')
@if ($page->heroImageUrl())
    <section class="relative isolate overflow-hidden bg-brand text-white">
        <img src="{{ $page->heroImageUrl() }}" alt="" class="absolute inset-0 h-full w-full object-cover">
        <div class="absolute inset-0 bg-gradient-to-br from-brand/90 via-brand/75 to-[#1a1230]/90"></div>
        <div class="relative mx-auto max-w-6xl px-4 py-16 md:py-20">
            <p class="kicker text-accent">{{ platform_name() }}</p>
            <h1 class="mt-2 max-w-3xl font-display text-4xl font-extrabold md:text-5xl">{{ $page->localized('title') }}</h1>
        </div>
    </section>
    <div class="mx-auto max-w-3xl px-4 py-8">
@else
    <div class="mx-auto max-w-3xl px-4 py-12">
        <p class="kicker">{{ platform_name() }}</p>
        <h1 class="mt-2 font-display text-4xl">{{ $page->localized('title') }}</h1>
@endif
    <div class="mt-5 flex justify-end">
    </div>
    <div class="cms-prose mt-6 text-stone-700">
        @php($localizedBody = $page->localized('body'))
        @if ($page->isHtmlBody($localizedBody))
            {!! $localizedBody !!}
        @else
            <div class="whitespace-pre-line">{{ $localizedBody }}</div>
        @endif
    </div>
    @if ($related->where('group', 'page')->count() > 1)
        <div class="mt-10 space-y-3">
            @foreach ($related as $item)
                @if ($item->id !== $page->id && $item->group === 'page')
                    <a class="card block p-4" href="{{ $item->publicUrl() ?: route('pages.show', $item->slug) }}"><span class="font-semibold">{{ $item->title }}</span></a>
                @endif
            @endforeach
        </div>
    @endif
</div>
@endsection

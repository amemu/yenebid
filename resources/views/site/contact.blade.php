@extends('layouts.app')
@section('content')
<section class="relative isolate overflow-hidden bg-brand text-white">
    <img src="{{ $page->heroImageUrl() ?: 'https://images.unsplash.com/photo-1523805009345-7448845a9e53?auto=format&fit=crop&w=1800&q=80' }}" alt="" class="absolute inset-0 h-full w-full object-cover opacity-35">
    <div class="absolute inset-0 bg-gradient-to-br from-brand via-brand/85 to-[#1a1230]/90"></div>
    <div class="relative mx-auto max-w-6xl px-4 py-16 md:py-20">
        <p class="kicker text-accent">Support</p>
        <h1 class="mt-3 max-w-2xl text-4xl font-extrabold tracking-tight md:text-5xl">{{ $page->title }}</h1>
        <p class="mt-4 max-w-xl text-lg text-indigo-100">{{ strip_tags($page->body) }}</p>
    </div>
</section>

<div class="page-shell -mt-8 relative z-10">
    <div class="grid gap-6 lg:grid-cols-12">
        <form class="card space-y-5 p-6 md:col-span-7 md:p-8" method="POST" action="{{ route('contact.submit') }}">
            @csrf
            <div>
                <h2 class="text-2xl font-extrabold">Send a message</h2>
                <p class="mt-1 text-sm text-ink/55">We reply during business hours in Addis Ababa.</p>
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="label">Full name</label>
                    <input class="field" name="name" value="{{ old('name', auth()->user()?->name) }}" required>
                </div>
                <div>
                    <label class="label">Phone</label>
                    <input class="field" name="phone" value="{{ old('phone', auth()->user()?->phone) }}" required>
                </div>
            </div>
            <div>
                <label class="label">Email <span class="font-normal text-ink/40">(optional)</span></label>
                <input class="field" type="email" name="email" value="{{ old('email') }}">
            </div>
            <div>
                <label class="label">Message</label>
                <textarea class="field min-h-36" name="message" rows="6" required placeholder="How can we help?">{{ old('message') }}</textarea>
            </div>
            <button class="btn btn-primary w-full sm:w-auto" type="submit">Send message</button>
        </form>

        <aside class="space-y-4 md:col-span-5">
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-1">
                <a class="card group flex items-center gap-4 p-5 hover:border-brand" href="{{ $telegram }}" target="_blank" rel="noopener">
                    <span class="inline-flex h-12 w-12 items-center justify-center rounded-2xl bg-[#229ED9] text-white">
                        <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="currentColor"><path d="M9.04 15.32 8.8 19.1c.34 0 .49-.15.67-.32l1.6-1.54 3.32 2.44c.61.34 1.04.16 1.2-.56l2.18-10.24c.2-.9-.33-1.25-.93-1.03L4.4 10.5c-.87.34-.86.82-.15 1.04l3.7 1.15 8.58-5.4c.4-.25.77-.11.47.14"/></svg>
                    </span>
                    <span>
                        <span class="block font-bold group-hover:text-brand">Chat on Telegram</span>
                        <span class="mt-0.5 block text-sm text-ink/55">Message YeneBid support</span>
                    </span>
                </a>
                <a class="card group flex items-center gap-4 p-5 hover:border-brand" href="tel:+251701662627">
                    <span class="inline-flex h-12 w-12 items-center justify-center rounded-2xl bg-brand text-white" aria-hidden="true">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M22 16.92v3a2 2 0 0 1-2.18 2A19.8 19.8 0 0 1 11.19 18a19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.09 3.18 2 2 0 0 1 4.08 1h3a2 2 0 0 1 2 1.72c.12.96.35 1.9.69 2.8a2 2 0 0 1-.45 2.11L8.05 8.9a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.9.34 1.84.57 2.8.69A2 2 0 0 1 22 16.92Z"/></svg>
                    </span>
                    <span>
                        <span class="block font-bold group-hover:text-brand">Call us</span>
                        <span class="mt-0.5 block text-sm text-ink/55">{{ $phone }}</span>
                    </span>
                </a>
            </div>

            <div class="card overflow-hidden">
                <div class="border-b border-line px-5 py-4">
                    <p class="text-xs font-bold tracking-[0.16em] text-accent uppercase">Office</p>
                    <p class="mt-2 text-lg font-bold">{{ $officeAddress }}</p>
                </div>
                <iframe
                    title="Map to YeneBid at Gulf Aziz Building, Bole"
                    class="aspect-[5/4] w-full border-0"
                    loading="lazy"
                    referrerpolicy="no-referrer-when-downgrade"
                    src="https://maps.google.com/maps?q=Gulf%20Aziz%20Building%2C%20Bole%2C%20Addis%20Ababa%2C%20Ethiopia&t=&z=16&ie=UTF8&iwloc=&output=embed"
                ></iframe>
                <a class="flex min-h-11 items-center justify-center font-semibold text-brand hover:bg-brand-soft/40" href="https://www.google.com/maps/search/?api=1&amp;query=Gulf%20Aziz%20Building%2C%20Bole%2C%20Addis%20Ababa%2C%20Ethiopia" target="_blank" rel="noopener">
                    Open directions in Google Maps
                </a>
            </div>
        </aside>
    </div>
</div>
@endsection

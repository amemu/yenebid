<!DOCTYPE html>
<html lang="{{ app()->getLocale() === 'am' ? 'am' : 'en' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="manifest" href="{{ asset('site.webmanifest') }}">
    @include('partials.seo')
    <link rel="icon" type="image/png" sizes="64x64" href="{{ asset('images/brand/favicon-64x64.png') }}">
    <link rel="shortcut icon" href="{{ asset('images/brand/favicon-64x64.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('images/brand/favicon-64x64.png') }}">
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.bunny.net/css?family=plus-jakarta-sans:400,500,600,700,800" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Lilita+One&family=Space+Grotesk:wght@600;700&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
@php
    $mobileAuthGuest = auth()->guest();
    $mobileAuthSmsEnabled = $mobileAuthGuest ? app(\App\Services\VerificationService::class)->usesSmsOtp() : false;
    $mobileAuthSmsReady = $mobileAuthGuest && $mobileAuthSmsEnabled
        ? app(\App\Services\VerificationService::class)->smsOtpReady()
        : false;
    $mobileAuthTelegramEnabled = $mobileAuthGuest && \App\Support\TelegramAuth::loginWidgetEnabled();
    $mobileRegistrationTelegram = $mobileAuthGuest ? session('registration_telegram') : null;
    if (is_array($mobileRegistrationTelegram)
        && (int) ($mobileRegistrationTelegram['connected_at'] ?? 0) <= now()->subMinutes(15)->timestamp) {
        $mobileRegistrationTelegram = null;
    }
    $mobileRegistrationPhone = null;
    if ($mobileRegistrationTelegram && (int) session('registration_telegram_phone_verified_at', 0) > now()->subMinutes(10)->timestamp) {
        $mobileRegistrationPhone = session('registration_telegram_verified_phone');
    }
    $mobileRegistrationChallengeActive = $mobileAuthGuest && session()->has('registration_telegram_phone_challenge');
    if ($mobileAuthGuest) {
        session()->put('mobile_auth_return_to', request()->getRequestUri());
        if (! $mobileAuthSmsEnabled && $mobileAuthTelegramEnabled
            && ! $mobileRegistrationTelegram && ! session()->has('registration_telegram_state')) {
            session()->put('registration_telegram_state', \Illuminate\Support\Str::random(40));
        }
    }
    $mobileAuthDefaultTab = request()->is('register') || $errors->has('telegram') ? 'register' : 'login';
    $mobileAuthTab = old('auth_tab', session('mobile_auth_open_tab', $mobileAuthDefaultTab));
    $mobileAuthShouldOpen = $mobileAuthGuest
        && ($errors->any() || session()->has('mobile_auth_open_tab') || request()->is('login') || request()->is('register'));
    $mobileCurrentAuction = request()->route('auction');
    $mobileCurrentAuctionStatus = $mobileCurrentAuction instanceof \App\Models\Auction
        ? $mobileCurrentAuction->status
        : null;
    $mobileLiveNavActive = (request()->routeIs('auctions.index') && request('status', 'live') === 'live')
        || (request()->routeIs('auctions.show') && $mobileCurrentAuctionStatus === 'live');
    $mobileWinnersNavActive = request()->routeIs('winners');
@endphp
<body x-data="nav" class="mobile-site-shell">
    <div class="border-b border-line/70 bg-white/80 text-xs text-ink/60">
        <div class="mx-auto flex max-w-6xl items-center justify-between gap-2 px-4 py-1 sm:py-2">
            <div class="flex min-w-0 flex-1 items-center gap-3">
                @if (($telegramWidget['enabled'] ?? false) && filled($telegramWidget['url'] ?? null))
                    <a
                        href="{{ $telegramWidget['url'] }}"
                        target="_blank"
                        rel="noopener"
                        class="inline-flex min-h-11 shrink-0 items-center rounded-full px-1 hover:brightness-110 md:hidden"
                        title="Telegram"
                        aria-label="Telegram"
                    >
                        <span class="inline-flex h-7 items-center gap-1 rounded-full bg-[#229ED9] px-2 text-[10px] font-bold leading-none text-white shadow-sm">
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-3 w-3" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M9.04 15.32 8.8 19.1c.34 0 .49-.15.67-.32l1.6-1.54 3.32 2.44c.61.34 1.04.16 1.2-.56l2.18-10.24c.2-.9-.33-1.25-.93-1.03L4.4 10.5c-.87.34-.86.82-.15 1.04l3.7 1.15 8.58-5.4c.4-.25.77-.11.47.14"/></svg>
                            <span>Telegram</span>
                        </span>
                    </a>
                @endif
                @if ($publicCouponPromotions->isNotEmpty())
                    @include('site.partials.coupon-desktop-ticket')
                @else
                    <p class="hidden min-w-0 flex-1 truncate sm:block">{{ app()->getLocale() === 'am' ? 'በኢትዮጵያ ዝቅተኛ ልዩ ጨረታዎች' : 'Lowest unique bid auctions in Ethiopia' }}<span class="hidden sm:inline"> · ETB wallet settlement</span></p>
                @endif
            </div>
            <div class="ml-auto flex items-center gap-2 sm:ml-0">
                @auth
                    @include('partials.notification-menu', ['mobile' => true])
                @endauth
                <div class="shrink-0 sm:hidden">
                    @include('site.partials.language-switch', ['mobile' => true])
                </div>
                <div class="hidden shrink-0 items-center gap-4 sm:flex">
                    @include('site.partials.language-switch')
                    <a href="{{ route('help') }}">{{ app()->getLocale() === 'am' ? 'የእገዛ ማዕከል' : 'Help center' }}</a>
                </div>
            </div>
        </div>
    </div>

    <header class="topbar z-[60] lg:z-40">
        <div class="mx-auto flex max-w-6xl items-center justify-between gap-3 px-4 py-3">
            <a href="{{ route('home') }}" class="flex min-w-0 items-center">
                <img src="{{ asset('images/brand/5santim-logo-color-400w.png') }}" alt="{{ $platformName ?? '5Santim' }}" class="h-9 w-auto max-w-[180px] object-contain sm:h-10 sm:max-w-[220px]">
            </a>

            <nav class="hidden items-center gap-6 text-sm font-semibold text-ink/70 lg:flex">
                @foreach ($siteMenuItems as $item)
                    <a class="hover:text-brand" href="{{ $item->url }}">{{ app()->getLocale() === 'am' ? $item->label_am : $item->label_en }}</a>
                @endforeach
            </nav>

            <div class="flex items-center gap-1.5 sm:gap-2">
                @auth
                    <div class="relative"
                        x-data="{ walletMenuOpen: false, walletTotal: @js((string) \Brick\Math\BigDecimal::of((string) ($navWallet->available_balance ?? 0))->plus((string) ($navWallet->bonus_balance ?? 0))->toScale(2)), walletNumber() { return Number(this.walletTotal).toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2}); } }"
                        @wallet-balance-updated.window="if ($event.detail.combined_balance != null) walletTotal = $event.detail.combined_balance"
                        @click.outside="walletMenuOpen = false">
                        <button
                            type="button"
                            data-mobile-wallet-balance
                            class="inline-flex h-10 shrink-0 items-center gap-0.5 rounded-full border border-accent/50 bg-accent/15 px-2 text-[10px] font-bold text-brand shadow-sm sm:hidden"
                            @click="walletMenuOpen = !walletMenuOpen"
                            :aria-expanded="walletMenuOpen.toString()"
                            aria-haspopup="menu"
                            aria-label="Wallet balance {{ str_replace(' ETB', ' Br', money(\Brick\Math\BigDecimal::of((string) ($navWallet->available_balance ?? 0))->plus((string) ($navWallet->bonus_balance ?? 0)))) }}"
                            :aria-label="'Wallet balance ' + walletNumber() + ' Br'"
                            title="Wallet actions"
                        >
                            <svg class="h-3 w-3 shrink-0" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="15" rx="2"/><path d="M3 9h18M16 14h2"/></svg>
                            <span class="whitespace-nowrap tabular-nums" x-text="walletNumber() + ' Br'">{{ str_replace(' ETB', ' Br', money(\Brick\Math\BigDecimal::of((string) ($navWallet->available_balance ?? 0))->plus((string) ($navWallet->bonus_balance ?? 0)))) }}</span>
                            <svg class="h-3 w-3 shrink-0 text-brand/60 transition-transform" :class="walletMenuOpen && 'rotate-180'" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m6 9 6 6 6-6"/></svg>
                        </button>
                        <button
                            type="button"
                            class="hidden items-center gap-2 rounded-full border border-brand/10 bg-brand-soft px-3 py-2 text-sm font-bold text-brand shadow-sm transition hover:border-brand/25 hover:bg-brand/10 sm:inline-flex"
                            @click="walletMenuOpen = !walletMenuOpen"
                            :aria-expanded="walletMenuOpen.toString()"
                            aria-haspopup="menu"
                            aria-label="Wallet actions"
                        >
                            <svg class="h-4 w-4" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="15" rx="2"/><path d="M3 9h18M16 14h2"/></svg>
                            <span x-text="walletNumber() + ' ETB'">{{ money(\Brick\Math\BigDecimal::of((string) ($navWallet->available_balance ?? 0))->plus((string) ($navWallet->bonus_balance ?? 0))) }}</span>
                            <svg class="h-3.5 w-3.5 text-brand/60 transition-transform" :class="walletMenuOpen && 'rotate-180'" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m6 9 6 6 6-6"/></svg>
                        </button>
                        <div
                            class="absolute top-full right-0 z-[90] mt-2 w-64 max-w-[calc(100vw-2rem)] overflow-hidden rounded-2xl border border-line bg-white p-2 shadow-xl"
                            x-show="walletMenuOpen"
                            x-cloak
                            x-transition.origin.top.right
                            role="menu"
                        >
                            <p class="px-3 py-2 text-[10px] font-bold tracking-[0.16em] text-ink/40 uppercase">Wallet actions</p>
                            <button
                                type="button"
                                class="flex w-full items-center gap-3 rounded-xl px-3 py-3 text-left transition hover:bg-brand-soft"
                                role="menuitem"
                                @click="$dispatch('wallet-deposit-open'); walletMenuOpen = false"
                            >
                                <span class="inline-flex h-9 w-9 items-center justify-center rounded-xl bg-accent/20 text-brand">
                                    <svg class="h-4 w-4" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg>
                                </span>
                                <span><span class="block text-sm font-bold text-ink">Deposit</span><span class="block text-xs text-ink/50">Add funds to your wallet</span></span>
                            </button>
                            <a
                                href="{{ route('wallet.index') }}"
                                class="flex items-center gap-3 rounded-xl px-3 py-3 transition hover:bg-brand-soft"
                                role="menuitem"
                                @click="walletMenuOpen = false"
                            >
                                <span class="inline-flex h-9 w-9 items-center justify-center rounded-xl bg-brand-soft text-brand">
                                    <svg class="h-4 w-4" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 5h16v14H4z"/><path d="M8 9h8M8 13h8M8 17h5"/></svg>
                                </span>
                                <span><span class="block text-sm font-bold text-ink">Transactions</span><span class="block text-xs text-ink/50">View wallet activity</span></span>
                            </a>
                        </div>
                    </div>
                    @include('partials.notification-menu', ['mobile' => false])
                    <div class="relative hidden sm:block" @click.outside="menu = false">
                        <button type="button" class="avatar h-10 w-10 overflow-hidden p-0 text-sm" @click="menu = !menu; notes = false; closeNav()">
                            @if ($avatar = auth()->user()->avatarUrl())
                                <img src="{{ $avatar }}" alt="" class="h-full w-full object-cover">
                            @else
                                {{ auth()->user()->initials() }}
                            @endif
                        </button>
                        <div class="dropdown" x-show="menu" x-cloak>
                            <div class="border-b border-line px-4 py-3">
                                <p class="font-semibold">{{ auth()->user()->name }}</p>
                                <p class="text-xs text-ink/50">{{ auth()->user()->phone }}</p>
                            </div>
                            <a href="{{ route('dashboard') }}">{{ app()->getLocale() === 'am' ? 'ዳሽቦርድ' : 'Dashboard' }}</a>
                            <a href="{{ route('profile') }}">{{ app()->getLocale() === 'am' ? 'የእኔ መገለጫ' : 'My profile' }}</a>
                            <a href="{{ route('wallet.index') }}">Wallet</a>
                            <a href="{{ route('my.auctions') }}">{{ app()->getLocale() === 'am' ? 'የእኔ ጨረታዎች' : 'My auctions' }}</a>
                            <a href="{{ route('my.winnings') }}">{{ app()->getLocale() === 'am' ? 'የእኔ ድሎች' : 'My winnings' }}</a>
                            <a href="{{ route('my.bids') }}">{{ app()->getLocale() === 'am' ? 'የእኔ ጨረታ ግቤቶች' : 'My bids' }}</a>
                            <a href="{{ route('notifications.index') }}">{{ app()->getLocale() === 'am' ? 'ማሳወቂያዎች' : 'Notifications' }}</a>
                            @if (auth()->user()->roles()->whereIn('slug', ['admin', 'finance', 'support'])->exists())
                                <a href="{{ route('admin.dashboard') }}">{{ app()->getLocale() === 'am' ? 'አስተዳደር' : 'Administration' }}</a>
                            @endif
                            <form method="POST" action="{{ route('logout') }}">@csrf<button type="submit">{{ app()->getLocale() === 'am' ? 'ውጣ' : 'Log out' }}</button></form>
                        </div>
                    </div>
                @else
                    <a href="{{ route('login') }}" class="hidden text-sm font-semibold text-ink/70 sm:inline">Login</a>
                    <a href="{{ route('register') }}" class="btn btn-primary hidden sm:inline-flex">Register</a>
                @endauth
                <button
                    class="inline-flex h-11 w-11 items-center justify-center rounded-2xl border border-line bg-white text-ink transition hover:border-brand hover:bg-brand-soft lg:hidden"
                    @click="toggleNav()"
                    type="button"
                    :aria-expanded="open.toString()"
                    aria-controls="mobile-nav"
                    aria-label="Open menu"
                >
                    <span class="relative block h-4 w-5">
                        <span class="absolute top-0 left-0 h-0.5 w-5 rounded-full bg-ink transition" :class="open && 'top-1.5 rotate-45'"></span>
                        <span class="absolute top-1.5 left-0 h-0.5 w-5 rounded-full bg-ink transition" :class="open && 'opacity-0'"></span>
                        <span class="absolute top-3 left-0 h-0.5 w-5 rounded-full bg-ink transition" :class="open && 'top-1.5 -rotate-45'"></span>
                    </span>
                </button>
            </div>
        </div>
    </header>

    @include('site.partials.coupon-mobile-drawer')

    <div
        id="mobile-nav"
        class="fixed inset-0 z-[110] lg:hidden"
        x-show="open"
        x-cloak
        @keydown.escape.window="closeNav()"
    >
        <div
            class="absolute inset-0 bg-ink/55 backdrop-blur-sm"
            x-show="open"
            x-transition:enter="transition ease-out duration-200"
            x-transition:enter-start="opacity-0"
            x-transition:enter-end="opacity-100"
            x-transition:leave="transition ease-in duration-150"
            x-transition:leave-start="opacity-100"
            x-transition:leave-end="opacity-0"
            @click="closeNav()"
        ></div>

        <aside
            class="absolute top-0 right-0 flex h-full w-[min(22rem,100%)] flex-col bg-white shadow-[-20px_0_60px_-30px_rgba(31,22,53,0.45)]"
            x-show="open"
            x-transition:enter="transition ease-out duration-300"
            x-transition:enter-start="translate-x-full"
            x-transition:enter-end="translate-x-0"
            x-transition:leave="transition ease-in duration-200"
            x-transition:leave-start="translate-x-0"
            x-transition:leave-end="translate-x-full"
            @click.outside="closeNav()"
        >
            <div class="relative overflow-hidden bg-gradient-to-br from-[#2a1b4d] via-brand to-[#5b45a0] px-5 pt-5 pb-6 text-white">
                <div class="pointer-events-none absolute -top-10 -right-8 h-32 w-32 rounded-full bg-accent/20 blur-2xl"></div>
                <div class="relative flex items-start justify-between gap-3">
                    <div class="flex items-center gap-3">
                        <img src="{{ asset('images/brand/5santim-logo-reversed-400w.png') }}" alt="5santim" class="h-9 w-auto max-w-[170px] object-contain">
                    </div>
                    <button type="button" class="inline-flex h-10 w-10 items-center justify-center rounded-2xl bg-white/10 ring-1 ring-white/15" @click="closeNav()" aria-label="Close menu">
                        <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>
                    </button>
                </div>
                @auth
                    <div class="relative mt-5 flex items-center gap-3 rounded-2xl bg-white/10 p-3 ring-1 ring-white/10">
                        <span class="inline-flex h-11 w-11 overflow-hidden rounded-full bg-accent text-sm font-bold text-ink">
                            @if ($avatar = auth()->user()->avatarUrl())
                                <img src="{{ $avatar }}" alt="" class="h-full w-full object-cover">
                            @else
                                <span class="flex h-full w-full items-center justify-center">{{ auth()->user()->initials() }}</span>
                            @endif
                        </span>
                        <div class="min-w-0">
                            <p class="truncate font-semibold">{{ auth()->user()->name }}</p>
                            <p class="truncate text-xs text-indigo-100/80">{{ auth()->user()->phone }}</p>
                        </div>
                    </div>
                    <a href="{{ route('wallet.index') }}" class="relative mt-3 inline-flex w-full items-center justify-between rounded-2xl bg-accent px-4 py-3 text-sm font-bold text-ink" @click="closeNav()">
                        <span>Wallet balance</span>
                        <span>{{ money(\Brick\Math\BigDecimal::of((string) ($navWallet->available_balance ?? 0))->plus((string) ($navWallet->bonus_balance ?? 0))) }}</span>
                    </a>
                @else
                    <p class="relative mt-5 text-sm text-indigo-100/85">Browse sealed auctions, fund your wallet, and place a lowest unique bid.</p>
                @endauth
            </div>

            <nav class="flex-1 overflow-y-auto px-4 py-4">
                <p class="px-2 text-[11px] font-bold tracking-[0.16em] text-ink/40 uppercase">{{ app()->getLocale() === 'am' ? 'ይመልከቱ' : 'Explore' }}</p>
                <div class="mt-2 space-y-1.5">
                    @foreach ($siteMenuItems as $item)
                        <a class="flex items-center justify-between rounded-2xl px-3 py-3.5 text-sm font-semibold text-ink hover:bg-brand-soft" href="{{ $item->url }}" @click="closeNav()">{{ app()->getLocale() === 'am' ? $item->label_am : $item->label_en }} <span class="text-ink/25">→</span></a>
                    @endforeach
                    <a class="flex items-center justify-between rounded-2xl px-3 py-3.5 text-sm font-semibold text-ink hover:bg-brand-soft" href="{{ route('help') }}" @click="closeNav()">{{ app()->getLocale() === 'am' ? 'የእገዛ ማዕከል' : 'Help center' }} <span class="text-ink/25">→</span></a>
                </div>

                @auth
                    <p class="mt-5 px-2 text-[11px] font-bold tracking-[0.16em] text-ink/40 uppercase">{{ app()->getLocale() === 'am' ? 'መለያ' : 'Account' }}</p>
                    <div class="mt-2 space-y-1.5">
                        <a class="flex items-center justify-between rounded-2xl px-3 py-3.5 text-sm font-semibold text-ink hover:bg-brand-soft" href="{{ route('dashboard') }}" @click="closeNav()">{{ app()->getLocale() === 'am' ? 'ዳሽቦርድ' : 'Dashboard' }} <span class="text-ink/25">→</span></a>
                        <a class="flex items-center justify-between rounded-2xl px-3 py-3.5 text-sm font-semibold text-ink hover:bg-brand-soft" href="{{ route('profile') }}" @click="closeNav()">{{ app()->getLocale() === 'am' ? 'የእኔ መገለጫ' : 'My profile' }} <span class="text-ink/25">→</span></a>
                        <a class="flex items-center justify-between rounded-2xl px-3 py-3.5 text-sm font-semibold text-ink hover:bg-brand-soft" href="{{ route('my.auctions') }}" @click="closeNav()">{{ app()->getLocale() === 'am' ? 'የእኔ ጨረታዎች' : 'My auctions' }} <span class="text-ink/25">→</span></a>
                        <a class="flex items-center justify-between rounded-2xl px-3 py-3.5 text-sm font-semibold text-ink hover:bg-brand-soft" href="{{ route('my.winnings') }}" @click="closeNav()">{{ app()->getLocale() === 'am' ? 'የእኔ ድሎች' : 'My winnings' }} <span class="text-ink/25">→</span></a>
                        <a class="flex items-center justify-between rounded-2xl px-3 py-3.5 text-sm font-semibold text-ink hover:bg-brand-soft" href="{{ route('my.bids') }}" @click="closeNav()">{{ app()->getLocale() === 'am' ? 'የእኔ ጨረታ ግቤቶች' : 'My bids' }} <span class="text-ink/25">→</span></a>
                        <a class="flex items-center justify-between rounded-2xl px-3 py-3.5 text-sm font-semibold text-ink hover:bg-brand-soft" href="{{ route('notifications.index') }}" @click="closeNav()">{{ app()->getLocale() === 'am' ? 'ማሳወቂያዎች' : 'Notifications' }} <span class="text-ink/25">→</span></a>
                        @if (auth()->user()->roles()->whereIn('slug', ['admin', 'finance', 'support'])->exists())
                            <a class="flex items-center justify-between rounded-2xl px-3 py-3.5 text-sm font-semibold text-ink hover:bg-brand-soft" href="{{ route('admin.dashboard') }}" @click="closeNav()">{{ app()->getLocale() === 'am' ? 'አስተዳደር' : 'Administration' }} <span class="text-ink/25">→</span></a>
                        @endif
                    </div>
                @endauth
            </nav>

            <div class="border-t border-line bg-paper/70 p-4">
                @auth
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button class="btn btn-ghost w-full" type="submit">{{ app()->getLocale() === 'am' ? 'ውጣ' : 'Log out' }}</button>
                    </form>
                @else
                    <div class="grid grid-cols-2 gap-2">
                        <a class="btn btn-ghost" href="{{ route('login') }}" @click="closeNav()">Login</a>
                        <a class="btn btn-primary" href="{{ route('register') }}" @click="closeNav()">Register</a>
                    </div>
                @endauth
            </div>
        </aside>
    </div>

    @include('partials.flash')
    <main>@yield('content')</main>
    @include('partials.bonus-received')
    @auth
        @unless (request()->routeIs('wallet.index'))
            @include('partials.fund-wallet-modal')
        @endunless
    @endauth
    <footer id="site-footer" class="mt-8 md:mt-20">
        <div id="mobile-footer-accordion" class="border-t border-line/70 md:hidden" data-mobile-footer x-data="{ open: false }">
            <button type="button" class="flex min-h-12 w-full items-center justify-between px-4 py-3 text-left text-sm font-semibold text-ink/70" @click="open = !open" aria-label="Footer" aria-expanded="false" :aria-expanded="open.toString()" aria-controls="mobile-footer-panel">
                <span>Footer</span>
                <svg class="h-4 w-4 text-ink/45 transition-transform duration-200" :class="open && 'rotate-180'" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m6 9 6 6 6-6"/></svg>
            </button>
            <div id="mobile-footer-panel" x-show="open" x-cloak class="max-h-[80rem] overflow-hidden"
                x-transition:enter="transition-all duration-300 ease-out"
                x-transition:enter-start="max-h-0 -translate-y-2 opacity-0"
                x-transition:enter-end="max-h-[80rem] translate-y-0 opacity-100"
                x-transition:leave="transition-all duration-300 ease-in"
                x-transition:leave-start="max-h-[80rem] translate-y-0 opacity-100"
                x-transition:leave-end="max-h-0 -translate-y-2 opacity-0">
              <div class="bg-brand text-white">
                <div class="px-4 pt-7 pb-6">
                    <a href="{{ route('home') }}" class="inline-flex">
                        <img src="{{ asset('images/brand/5santim-logo-reversed-400w.png') }}" alt="{{ $platformName ?? '5Santim' }}" class="h-9 w-auto max-w-[190px] object-contain">
                    </a>
                    <p class="mt-3 max-w-sm text-sm leading-relaxed text-indigo-100/80">Sealed lowest unique bid auctions with an ETB wallet. Pay the entry fee to bid; winners pay their amount at item handover.</p>
                    <div class="mt-4 flex flex-wrap gap-2">
                        <a class="inline-flex min-h-11 items-center rounded-full bg-white/10 px-4 text-sm font-semibold text-white hover:bg-accent hover:text-ink" href="{{ $siteContact['telegram'] }}" target="_blank" rel="noopener">Chat on Telegram</a>
                    </div>

                    <div class="mt-7 grid grid-cols-2 gap-x-5 gap-y-7">
                        <section>
                            <h2 class="text-[11px] font-bold tracking-[0.16em] text-accent uppercase">Explore</h2>
                            <div class="mt-3 space-y-1 text-sm text-indigo-100/85">
                                <a class="flex min-h-10 items-center hover:text-white" href="{{ route('auctions.index', ['status' => 'live']) }}">Live auctions</a>
                                <a class="flex min-h-10 items-center hover:text-white" href="{{ route('auctions.index', ['status' => 'upcoming']) }}">Upcoming</a>
                                <a class="flex min-h-10 items-center hover:text-white" href="{{ route('winners') }}">Published winners</a>
                                <a class="flex min-h-10 items-center hover:text-white" href="{{ route('how') }}">How it works</a>
                            </div>
                        </section>
                        <section>
                            <h2 class="text-[11px] font-bold tracking-[0.16em] text-accent uppercase">Support</h2>
                            <div class="mt-3 space-y-1 text-sm text-indigo-100/85">
                                <a class="flex min-h-10 items-center hover:text-white" href="{{ route('help') }}">Help center</a>
                                <a class="flex min-h-10 items-center hover:text-white" href="{{ route('contact') }}">Contact us</a>
                                <a class="flex min-h-10 items-center hover:text-white" href="{{ route('support.index') }}">Support tickets</a>
                                <a class="flex min-h-10 items-center hover:text-white" href="{{ route('terms') }}">Terms</a>
                            </div>
                        </section>
                        <section class="col-span-2 border-t border-white/10 pt-5">
                            <h2 class="text-[11px] font-bold tracking-[0.16em] text-accent uppercase">Office</h2>
                            <p class="mt-3 text-sm leading-relaxed text-indigo-100/85">{{ $siteContact['office'] }}</p>
                            <a class="mt-2 block text-sm font-semibold text-indigo-100/85 hover:text-white" href="tel:+251701662627">{{ $siteContact['phone'] }}</a>
                            <a class="mt-3 inline-flex min-h-10 items-center gap-1 text-sm font-semibold text-accent hover:text-white" href="https://www.google.com/maps/search/?api=1&amp;query=Gulf%20Aziz%20Building%2C%20Bole%2C%20Addis%20Ababa%2C%20Ethiopia" target="_blank" rel="noopener">Get directions →</a>
                        </section>
                    </div>
                </div>
                <div class="border-t border-white/10 px-4 py-4 text-xs text-indigo-200/70">
                    <p>© {{ date('Y') }} {{ $platformName ?? '5Santim' }}. All rights reserved.</p>
                    <p class="mt-1">Payments settle in ETB · Ethiopia</p>
                </div>
              </div>
            </div>
        </div>
        <div class="hidden md:block">
        <div class="bg-brand text-white">
        <div class="mx-auto max-w-6xl px-4 pt-14 pb-10">
            <div class="flex flex-col gap-10 lg:flex-row lg:items-start lg:justify-between">
                <div class="max-w-sm">
                    <a href="{{ route('home') }}" class="inline-flex">
                        <img src="{{ asset('images/brand/5santim-logo-reversed-400w.png') }}" alt="5santim" class="h-11 w-auto max-w-[220px] object-contain">
                    </a>
                    <p class="mt-4 text-sm leading-relaxed text-indigo-100/80">Sealed lowest unique bid auctions with an ETB wallet. Pay the entry fee to bid; winners pay their amount at item handover.</p>
                    <div class="mt-5 flex gap-2">
                        <a class="inline-flex h-10 w-10 items-center justify-center rounded-full bg-white/10 hover:bg-accent hover:text-ink" href="{{ $siteContact['telegram'] }}" target="_blank" rel="noopener" aria-label="Chat on Telegram">
                            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="currentColor"><path d="M9.04 15.32 8.8 19.1c.34 0 .49-.15.67-.32l1.6-1.54 3.32 2.44c.61.34 1.04.16 1.2-.56l2.18-10.24c.2-.9-.33-1.25-.93-1.03L4.4 10.5c-.87.34-.86.82-.15 1.04l3.7 1.15 8.58-5.4c.4-.25.77-.11.47.14"/></svg>
                        </a>
                    </div>
                </div>

                <div class="grid flex-1 grid-cols-2 gap-8 sm:grid-cols-3 lg:max-w-3xl">
                    <div>
                        <p class="text-xs font-bold tracking-[0.16em] text-accent uppercase">Explore</p>
                        <div class="mt-4 space-y-2.5 text-sm text-indigo-100/85">
                            <a class="block hover:text-white" href="{{ route('auctions.index', ['status' => 'live']) }}">Live auctions</a>
                            <a class="block hover:text-white" href="{{ route('auctions.index', ['status' => 'upcoming']) }}">Upcoming</a>
                            <a class="block hover:text-white" href="{{ route('winners') }}">Published winners</a>
                            <a class="block hover:text-white" href="{{ route('how') }}">How it works</a>
                        </div>
                    </div>
                    <div>
                        <p class="text-xs font-bold tracking-[0.16em] text-accent uppercase">Support</p>
                        <div class="mt-4 space-y-2.5 text-sm text-indigo-100/85">
                            <a class="block hover:text-white" href="{{ route('help') }}">Help center</a>
                            <a class="block hover:text-white" href="{{ route('contact') }}">Contact us</a>
                            <a class="block hover:text-white" href="{{ route('support.index') }}">Support tickets</a>
                            <a class="block hover:text-white" href="{{ route('terms') }}">Terms</a>
                        </div>
                    </div>
                    <div class="col-span-2 sm:col-span-1">
                        <p class="text-xs font-bold tracking-[0.16em] text-accent uppercase">Office</p>
                        <p class="mt-4 text-sm leading-relaxed text-indigo-100/85">{{ $siteContact['office'] }}</p>
                        <a class="mt-2 block text-sm font-semibold text-indigo-100/85 hover:text-white" href="tel:+251701662627">{{ $siteContact['phone'] }}</a>
                        <a class="mt-4 inline-flex items-center gap-1 text-sm font-semibold text-accent hover:text-white" href="https://www.google.com/maps/search/?api=1&amp;query=Gulf%20Aziz%20Building%2C%20Bole%2C%20Addis%20Ababa%2C%20Ethiopia" target="_blank" rel="noopener">Get directions →</a>
                    </div>
                </div>
            </div>
        </div>
        <div class="border-t border-white/10">
            <div class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-3 px-4 py-4 text-xs text-indigo-200/70">
                <p>© {{ date('Y') }} {{ $platformName ?? '5Santim' }}. All rights reserved.</p>
                <p>Payments settle in ETB · Ethiopia</p>
            </div>
        </div>
        </div>
        </div>
    </footer>

    @if (($telegramWidget['enabled'] ?? false) && filled($telegramWidget['url'] ?? null))
        <a
            href="{{ $telegramWidget['url'] }}"
            target="_blank"
            rel="noopener"
            class="telegram-chat-float fixed right-4 bottom-4 z-[70] hidden items-center gap-2 rounded-full bg-[#229ED9] px-4 py-3 text-sm font-bold text-white shadow-[0_18px_40px_-18px_rgba(34,158,217,0.9)] hover:brightness-110 md:inline-flex"
            title="{{ $telegramWidget['label'] }}"
        >
            <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="currentColor"><path d="M9.04 15.32 8.8 19.1c.34 0 .49-.15.67-.32l1.6-1.54 3.32 2.44c.61.34 1.04.16 1.2-.56l2.18-10.24c.2-.9-.33-1.25-.93-1.03L4.4 10.5c-.87.34-.86.82-.15 1.04l3.7 1.15 8.58-5.4c.4-.25.77-.11.47.14"/></svg>
            <span class="hidden sm:inline">{{ $telegramWidget['label'] }}</span>
        </a>
    @endif

    @include('site.partials.mobile-bottom-nav-auth')

    <style>[x-cloak]{display:none !important}</style>
</body>
</html>

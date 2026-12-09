@extends('layouts.app')
@section('content')
<div class="page-shell">
    @if (session('telegram_unlinked'))
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-ink/60 p-4" role="alertdialog" aria-modal="true" aria-labelledby="telegram-unlinked-title" aria-describedby="telegram-unlinked-description">
            <div class="w-full max-w-md rounded-3xl border border-line bg-white p-6 shadow-2xl sm:p-8">
                <div class="mb-4 flex h-12 w-12 items-center justify-center rounded-full bg-amber-100 text-2xl text-amber-800" aria-hidden="true">!</div>
                <h2 id="telegram-unlinked-title" class="text-xl font-extrabold text-ink">Telegram account not linked yet</h2>
                <p id="telegram-unlinked-description" class="mt-2 text-sm leading-6 text-ink/65">
                    We couldn’t find a YeneBid account connected to this Telegram profile. Create an account first, then use Telegram to sign in.
                </p>
                <div class="mt-6 flex flex-col gap-3 sm:flex-row">
                    <a class="btn btn-primary flex-1" href="{{ route('register') }}">Register for YeneBid</a>
                    <a class="btn btn-ghost flex-1" href="{{ route('login') }}">Back to login</a>
                </div>
            </div>
        </div>
    @endif
    <div class="grid overflow-hidden rounded-[2rem] border border-line bg-white shadow-[0_30px_80px_-48px_rgba(62,45,105,0.55)] lg:grid-cols-2">
        <div class="relative min-h-80 bg-brand">
            <img src="{{ $heroImageUrl ?: 'https://images.unsplash.com/photo-1486406146926-c627a92ad1ab?auto=format&fit=crop&w=1200&q=80' }}" alt="Modern city skyline" class="absolute inset-0 h-full w-full object-cover opacity-55">
            <div class="absolute inset-0 bg-gradient-to-t from-brand via-brand/70 to-brand/30"></div>
            <div class="relative flex h-full flex-col justify-end p-8 text-white md:p-10">
                <p class="kicker text-accent">Welcome back</p>
                <h1 class="mt-3 text-4xl font-extrabold leading-tight">Sign in with your phone.</h1>
                <p class="mt-3 max-w-md text-indigo-100">Manage your wallet, sealed bids, and auction results from one secure account.</p>
            </div>
        </div>
        <form class="space-y-4 p-8 md:p-10" method="POST" action="{{ route('login') }}"
            data-auth-loading-form data-loading-label="Signing in…">
            @csrf
            <h2 class="text-2xl font-extrabold">Login</h2>
            @if ($telegramAuthEnabled)
                <p class="rounded-2xl bg-brand-soft px-4 py-3 text-xs text-ink/65">Telegram phone login is enabled. Use the same Ethiopian mobile linked to Telegram.</p>
            @endif
            <div>
                <label class="label" for="login-phone">Mobile number</label>
                <div class="flex">
                    <span class="inline-flex items-center rounded-l-2xl border border-r-0 border-line bg-paper px-3 text-sm font-semibold text-ink/70">+251</span>
                    <input id="login-phone" class="field w-full rounded-l-none" type="tel" name="phone"
                        value="{{ \App\Support\EthiopianPhone::localDigits(old('phone')) }}"
                        inputmode="numeric" autocomplete="tel-national" pattern="[79][0-9]{8}"
                        maxlength="9" minlength="9" placeholder="912345678" required autofocus>
                </div>
                <p class="mt-1 text-xs text-ink/50">Enter 9 digits: start with 7 or 9, followed by 8 digits.</p>
            </div>
            <div><label class="label">Password</label><input class="field" type="password" name="password" required></div>
            <label class="flex gap-2 text-sm font-medium text-ink/70"><input type="checkbox" name="remember" value="1"> Remember this browser</label>
            <button class="btn btn-primary flex w-full items-center justify-center gap-2" type="submit" data-auth-submit>
                <span data-auth-submit-label>Login</span>
                <svg class="auth-submit-spinner" data-auth-spinner hidden aria-hidden="true" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9" fill="none" stroke="currentColor" stroke-width="3" stroke-dasharray="42 15"/></svg>
            </button>
            @if ($telegramLoginEnabled ?? false)
                <div class="relative py-2 text-center text-xs font-semibold tracking-wide text-ink/40 uppercase">
                    <span class="relative z-10 bg-white px-3">or</span>
                    <span class="absolute inset-x-0 top-1/2 border-t border-line"></span>
                </div>
                <div class="flex justify-center">
                    <script async src="https://telegram.org/js/telegram-widget.js?22"
                        data-telegram-login="{{ $telegramBotUsername }}"
                        data-size="large"
                        data-radius="12"
                        data-auth-url="{{ route('login.telegram') }}"
                        data-request-access="write"></script>
                </div>
            @endif
            <div class="flex flex-wrap items-center justify-between gap-2 text-sm">
                <a class="font-semibold text-brand" href="{{ route('password.request') }}">Forgot password</a>
                <a class="font-semibold text-ink/60" href="{{ route('register') }}">Create an account</a>
            </div>
            @if (app()->environment('local'))
                <p class="rounded-2xl bg-brand-soft px-4 py-3 text-xs text-ink/60">Local seed phones use +2519… format · password from the install guide.</p>
            @endif
        </form>
    </div>
</div>
@endsection

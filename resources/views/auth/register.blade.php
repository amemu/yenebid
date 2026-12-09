@extends('layouts.app')
@section('content')
<div class="page-shell">
    <div class="grid overflow-hidden rounded-[2rem] border border-line bg-white shadow-[0_30px_80px_-48px_rgba(62,45,105,0.55)] lg:grid-cols-[0.95fr_1.05fr]">
        <div class="relative min-h-80 bg-brand">
            <img src="{{ $heroImageUrl ?: 'https://images.unsplash.com/photo-1556740758-90de374c12ad?auto=format&fit=crop&w=1200&q=80' }}" alt="People collaborating" class="absolute inset-0 h-full w-full object-cover opacity-50">
            <div class="absolute inset-0 bg-gradient-to-t from-brand via-brand/75 to-brand/40"></div>
            <div class="relative flex h-full flex-col justify-between p-8 text-white md:p-10">
                <div>
                    <p class="kicker text-accent">Create an account</p>
                    <h1 class="mt-3 text-4xl font-extrabold leading-tight">Join with your Ethiopian mobile.</h1>
                </div>
                <div class="space-y-3 text-sm text-indigo-100">
                    <p>✓ Register with your Ethiopian mobile number</p>
                    <p>✓ Verify your phone before you bid</p>
                    <p>✓ Pay entry fee, then place one sealed bid in the published range</p>
                </div>
            </div>
        </div>
        @if ($telegramRegistration && ! $telegramPhoneVerified)
            <form id="telegram-phone-verification-form" method="POST" action="{{ route('register.telegram.phone.start') }}"
                target="_blank" data-telegram-phone-start data-challenge-active="{{ $telegramPhoneChallengeActive ? '1' : '0' }}"
                class="hidden">
                @csrf
            </form>
        @endif
        <form class="grid gap-4 p-8 md:grid-cols-2 md:p-10" method="POST" action="{{ route('register') }}"
            data-auth-loading-form data-loading-label="Creating account…">
            @csrf
            <div class="md:col-span-2"><h2 class="text-2xl font-extrabold">Register</h2></div>
            @if (! $smsOtpEnabled && $telegramLoginEnabled)
                <div class="space-y-3 rounded-2xl border border-line bg-paper p-4 md:col-span-2">
                    <h3 class="font-bold">1. Connect Telegram and verify your phone</h3>
                    @if ($telegramRegistration)
                        <p class="text-sm">Telegram connected{{ $telegramRegistration['username'] ? ': @'.$telegramRegistration['username'] : '' }}.</p>
                        <p id="telegram-phone-status" class="text-sm text-ink/65" role="status" aria-live="polite">
                            @if ($telegramPhoneVerified)
                                Telegram phone verified. Complete the form to activate your account.
                            @else
                                Verify that the mobile number belongs to this Telegram account before registering.
                            @endif
                        </p>
                        @unless ($telegramPhoneVerified)
                            <button class="btn font-bold focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2"
                                style="background-color:#3e2d69;color:#f4a032"
                                type="submit" form="telegram-phone-verification-form">
                                Verify my Telegram phone
                            </button>
                        @endunless
                    @else
                        <p class="text-sm text-ink/60">Connect Telegram first, then verify that your mobile number belongs to that Telegram account.</p>
                        <script async src="https://telegram.org/js/telegram-widget.js?22"
                            data-telegram-login="{{ $telegramBotUsername }}"
                            data-size="large"
                            data-radius="12"
                            data-auth-url="{{ route('register.telegram', ['state' => $telegramRegistrationState]) }}"
                            data-request-access="write"></script>
                    @endif
                    @if ($telegramRegistration)
                        <p class="text-xs text-ink/60">Open the bot and tap “Share my phone number.” We accept only your own Telegram contact. Once verified, your account activates when you finish this form—no signup OTP is needed.</p>
                    @else
                        <p class="text-xs text-ink/60">After connecting Telegram, open the bot and tap “Share my phone number” to prove the number is yours.</p>
                    @endif
                </div>
            @endif
            <div><label class="label">First name</label><input class="field" name="first_name" value="{{ old('first_name') }}" required></div>
            <div><label class="label">Last name</label><input class="field" name="last_name" value="{{ old('last_name') }}" required></div>
            <div class="md:col-span-2">
                <label class="label" for="registration-phone">Mobile number</label>
                <div class="flex">
                    <span class="inline-flex items-center rounded-l-2xl border border-r-0 border-line bg-paper px-3 text-sm font-semibold text-ink/70">+251</span>
                    <input
                        id="registration-phone"
                        class="field w-full rounded-l-none text-ink/75"
                        name="phone"
                        value="{{ $smsOtpEnabled || ! $telegramLoginEnabled ? old('phone') : $telegramPhone }}"
                        inputmode="numeric"
                        autocomplete="tel-national"
                        pattern="[79][0-9]{8}"
                        maxlength="9"
                        minlength="9"
                        placeholder="{{ $smsOtpEnabled || ! $telegramLoginEnabled ? 'Verify with SMS OTP' : 'Verify with Telegram first' }}"
                        @readonly(! $smsOtpEnabled && $telegramLoginEnabled)
                        required
                    >
                </div>
                @if ($smsOtpEnabled)
                    <p class="mt-1 text-xs text-ink/50">Please enter your mobile number in the format 07/0912334455. We will send an OTP to verify it.</p>
                    @unless ($smsOtpReady)
                        <p class="mt-1 text-sm text-rose-600">SMS verification is not configured yet. Please contact support.</p>
                    @endunless
                @elseif ($telegramLoginEnabled)
                    <p class="mt-1 text-xs text-ink/50">This number is filled from the contact you share with our Telegram bot and cannot be edited here.</p>
                @else
                    <p class="mt-1 text-xs text-ink/50">Enter the mobile number you can access. SMS OTP must be enabled before registration can continue.</p>
                @endif
                @error('phone')
                    <p class="mt-1 text-sm text-rose-600">{{ $message }}</p>
                @enderror
            </div>
            <div><label class="label">Password</label><input class="field" type="password" name="password" minlength="4" required><p class="mt-1 text-xs text-ink/50">At least 4 characters</p></div>
            <div><label class="label">Confirm password</label><input class="field" type="password" name="password_confirmation" minlength="4" required></div>
            <label class="flex gap-2 text-sm md:col-span-2"><input type="checkbox" name="terms" value="1" required> I accept the <a class="font-semibold text-brand" href="{{ route('terms') }}" target="_blank">terms and conditions</a>.</label>
            <div class="md:col-span-2">
                <button class="btn btn-primary flex w-full items-center justify-center gap-2" type="submit" data-register-submit data-auth-submit
                    @disabled($smsOtpEnabled ? ! $smsOtpReady : (! $telegramRegistration || ! $telegramLoginEnabled || ! $telegramPhoneVerified))>
                    <span data-auth-submit-label>{{ $smsOtpEnabled ? 'Create account & send SMS OTP' : 'Create account' }}</span>
                    <svg class="auth-submit-spinner" data-auth-spinner hidden aria-hidden="true" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9" fill="none" stroke="currentColor" stroke-width="3" stroke-dasharray="42 15"/></svg>
                </button>
                <p class="mt-3 text-center text-sm text-ink/55">Already registered? <a class="font-semibold text-brand" href="{{ route('login') }}">Login</a></p>
            </div>
        </form>
    </div>
</div>
@if ($telegramRegistration && $telegramLoginEnabled)
    <script>
        (() => {
            const startForm = document.querySelector('[data-telegram-phone-start]');
            const statusLine = document.getElementById('telegram-phone-status');
            const phoneInput = document.getElementById('registration-phone');
            const createButton = document.querySelector('[data-register-submit]');
            const verifyButton = document.querySelector('[form="telegram-phone-verification-form"]');
            if (!statusLine || !phoneInput || !createButton) return;

            let timer = null;
            const statusUrl = @json(route('register.telegram.phone.status'));

            const pollStatus = async () => {
                try {
                    const response = await fetch(statusUrl, {
                        headers: { Accept: 'application/json' },
                        credentials: 'same-origin',
                    });
                    if (response.status === 429) {
                        const retryAfter = Math.max(5, Number(response.headers.get('Retry-After')) || 5);
                        statusLine.textContent = `Telegram is still checking. Retrying in ${retryAfter} seconds.`;
                        timer = window.setTimeout(pollStatus, retryAfter * 1000);
                        return;
                    }
                    if (!response.ok) throw new Error(`Verification status returned ${response.status}.`);
                    const result = await response.json();
                    if (result.status === 'verified' && result.phone) {
                        phoneInput.value = result.phone;
                        createButton.disabled = false;
                        statusLine.textContent = 'Telegram phone verified. Complete the form to activate your account.';
                        window.clearTimeout(timer);
                    } else if (result.status === 'pending') {
                        statusLine.textContent = 'Waiting for you to share your own Telegram phone in the bot…';
                        timer = window.setTimeout(pollStatus, 5000);
                    } else if (result.status === 'expired' || result.status === 'unavailable') {
                        statusLine.textContent = 'Verification expired. Click the button to start again.';
                        verifyButton?.removeAttribute('disabled');
                        window.clearTimeout(timer);
                    } else if (result.status === 'idle') {
                        timer = window.setTimeout(pollStatus, 5000);
                    }
                } catch {
                    statusLine.textContent = 'Could not check verification yet. Keep this page open and try again.';
                    timer = window.setTimeout(pollStatus, 7000);
                }
            };

            if (startForm) {
                startForm.addEventListener('submit', () => {
                    statusLine.textContent = 'Opening Telegram. Share your own phone number in the bot, then return here.';
                    if (verifyButton) verifyButton.disabled = true;
                    window.clearTimeout(timer);
                    timer = window.setTimeout(pollStatus, 1000);
                });
            }

            if (startForm?.dataset.challengeActive === '1') {
                window.clearTimeout(timer);
                timer = window.setTimeout(pollStatus, 1000);
            }
        })();
    </script>
@endif
@endsection

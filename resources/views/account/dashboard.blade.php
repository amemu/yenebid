@extends('layouts.app')
@section('content')
@php
    $am = app()->getLocale() === 'am';
    $totalBiddingBalance = \Brick\Math\BigDecimal::of((string) $wallet->available_balance)
        ->plus((string) $wallet->bonus_balance)
        ->toScale(2);
@endphp
<div class="page-shell"
    @if ($user->phone_verified_at === null)
        x-data="dashboardPhoneVerification(@js([
            'phone' => \App\Support\EthiopianPhone::localDigits($user->phone),
            'phoneOtpPending' => $phoneOtpPending,
            'retryAfter' => $phoneOtpRetryAfter,
            'smsOtpEnabled' => $smsOtpEnabled,
            'smsOtpReady' => $smsOtpReady,
            'telegramPhoneEnabled' => $telegramPhoneEnabled,
            'telegramLinked' => filled($user->telegram_id),
            'updateUrl' => route('profile.phone'),
            'sendUrl' => route('profile.phone.send'),
            'confirmUrl' => route('profile.phone.confirm'),
            'telegramStartUrl' => route('profile.phone.telegram.start'),
            'telegramStatusUrl' => route('profile.phone.telegram.status'),
            'csrfToken' => csrf_token(),
            'isAmharic' => $am,
            'translations' => $am ? [
                'pendingCode' => 'የማረጋገጫ ኮድ አስቀድሞ ተልኳል። ከታች ያስገቡት።',
                'accountVerification' => 'የመለያ ማረጋገጫ',
                'verifyPhone' => 'ስልክ ቁጥርን ያረጋግጡ',
                'phoneVerified' => 'ስልክ ቁጥሩ ተረጋግጧል',
                'codeSubtitle' => 'ወደ :phone የላክነውን የ6 አሃዝ ኮድ ያስገቡ።',
                'successSubtitle' => 'መለያዎ ጨረታ ለመጫረት ዝግጁ ነው።',
                'phoneSubtitle' => 'የተመዘገበውን ቁጥር ለማረጋገጥ የአንድ ጊዜ ኮድ እንልካለን።',
                'registeredPhone' => 'የተመዘገበ ስልክ ቁጥር',
                'phoneHint' => 'ከ7 ወይም 9 የሚጀምሩ 9 አሃዞችን ያስገቡ።',
                'telegramPhoneHint' => 'ቁጥርዎን ለመቀየር በቴሌግራም የራስዎን የስልክ እውቂያ መጀመሪያ ያረጋግጡ።',
                'smsUnavailable' => 'የኤስኤምኤስ ማረጋገጫ አሁን አልተዋቀረም።',
                'telegramVerify' => 'ቁጥርዎን ለመቀየር የቴሌግራም እውቂያዎን ያረጋግጡ',
                'telegramShare' => 'የራስዎን ስልክ እውቂያ ለ5Santim ቦት ያጋሩ። ሲረጋገጥ ይህ ገጽ ይዘምናል።',
                'telegramRequired' => 'ስልክ ቁጥርን ለማረጋገጥ ከዚህ መገለጫ ጋር የተገናኘው የቴሌግራም መለያ ያስፈልጋል። መለያውን ማግኘት ካልቻሉ ድጋፍን ያነጋግሩ።',
                'codeLabel' => 'የ6 አሃዝ ማረጋገጫ ኮድ',
                'codeHint' => 'ኮዱ በመለያዎ ላይ በተዋቀረው የማረጋገጫ ዘዴ ይላካል።',
                'changePhone' => 'ስልክ ቁጥር ቀይር',
                'successMessage' => 'ስልክ ቁጥርዎ ተረጋግጧል። አሁን ጨረታ መጫረት ይችላሉ።',
                'sendCode' => 'የማረጋገጫ ኮድ ላክ',
                'sending' => 'በመላክ ላይ…',
                'verifying' => 'በማረጋገጥ ላይ…',
                'resendCode' => 'ኮዱን እንደገና ላክ',
                'resendIn' => 'በ',
                'resendSuffix' => 'ውስጥ እንደገና ላክ',
                'done' => 'ጨርስ',
                'close' => 'ዝጋ',
                'phoneError' => 'ከ+251 በኋላ 9 አሃዞችን ያስገቡ፤ ቁጥሩ በ7 ወይም በ9 መጀመር አለበት።',
                'codeError' => 'ኮዱ ትክክል አይደለም ወይም ጊዜው አልፎበታል።',
                'requestError' => 'ጥያቄውን ማጠናቀቅ አልተቻለም። እባክዎ እንደገና ይሞክሩ።',
                'sendError' => 'የማረጋገጫ ኮዱን መላክ አልተቻለም። እባክዎ እንደገና ይሞክሩ።',
                'telegramCheckError' => 'የቴሌግራም እውቂያ ማረጋገጫን መፈተሽ አልተቻለም።',
                'telegramVerified' => 'የቴሌግራም እውቂያ ተረጋግጧል። የመለያ ኦቲፒ እንዲደርስዎ ይህን ቁጥር ያስቀምጡ።',
                'telegramExpired' => 'የቴሌግራም እውቂያ ጥያቄው ጊዜው አልፎበታል። ቁጥርዎን ለማረጋገጥ እንደገና ይጀምሩ።',
                'telegramUnlinked' => 'ከዚህ መገለጫ ጋር የተገናኘ የቴሌግራም መለያ የለም።',
            ] : [
                'pendingCode' => 'A verification code is already pending. Enter it below.',
                'accountVerification' => 'Account verification',
                'verifyPhone' => 'Verify your phone',
                'phoneVerified' => 'Phone verified',
                'codeSubtitle' => 'Enter the six-digit code we sent to :phone.',
                'successSubtitle' => 'Your account is ready for bidding.',
                'phoneSubtitle' => 'We will send a one-time code to confirm your registered number.',
                'registeredPhone' => 'Registered phone number',
                'phoneHint' => 'Enter 9 digits, starting with 7 or 9.',
                'telegramPhoneHint' => 'Your number can only be changed after verifying your own Telegram contact.',
                'smsUnavailable' => 'SMS phone verification is not configured right now.',
                'telegramVerify' => 'Verify Telegram contact to change number',
                'telegramShare' => 'Share your own phone contact with the 5Santim bot. This page will update when it is verified.',
                'telegramRequired' => 'Phone verification needs the Telegram account linked to this profile. Contact support if you cannot access it.',
                'codeLabel' => 'Six-digit verification code',
                'codeHint' => 'Code delivery follows your account’s configured verification method.',
                'changePhone' => 'Change phone number',
                'successMessage' => 'Your phone has been verified. You can now place bids.',
                'sendCode' => 'Send verification code',
                'sending' => 'Sending…',
                'verifying' => 'Verifying…',
                'resendCode' => 'Resend code',
                'resendIn' => 'Resend in',
                'resendSuffix' => '',
                'done' => 'Done',
                'close' => 'Close',
                'phoneError' => 'Enter 9 digits after +251. The local number must start with 7 or 9.',
                'codeError' => 'That code is invalid or expired.',
                'requestError' => 'The request could not be completed. Please try again.',
                'sendError' => 'We could not send a verification code. Please try again.',
                'telegramCheckError' => 'Could not check Telegram contact verification.',
                'telegramVerified' => 'Telegram contact verified. Save this number to receive your account OTP.',
                'telegramExpired' => 'The Telegram contact request expired. Start again to verify your number.',
                'telegramUnlinked' => 'No Telegram account is linked to this profile.',
            ],
        ]))"
        @keydown.escape.window="if (isOpen) close()"
    @endif>
    <div class="mb-6">
        <p class="kicker">Your auction desk</p>
        <h1 class="section-title">Hello, {{ $user->first_name ?: explode(' ', $user->name)[0] }}.</h1>
        <p class="mt-2 text-ink/60">Track wallet balance, sealed bids, and published results in one place.</p>
    </div>

    @include('partials.account-pills')

    @if (session('registration_otp_pending') && ! $user->phone_verified_at)
        <div id="registration-phone-otp-modal" class="fixed inset-0 z-[9999] grid place-items-center overflow-y-auto bg-ink/60 p-4"
            style="z-index: 2147483000" role="dialog" aria-modal="true" aria-labelledby="registration-phone-otp-title">
            <div class="relative z-[10000] max-h-[calc(100dvh-2rem)] w-full max-w-md overflow-y-auto rounded-3xl bg-white p-6 shadow-2xl sm:p-8">
                <p class="kicker">One last step</p>
                <h2 id="registration-phone-otp-title" class="mt-2 text-2xl font-extrabold">Verify your mobile number</h2>
                <p class="mt-2 text-sm text-ink/60">We requested a six-digit SMS code for {{ $user->phone }}. Enter it to verify your account and start bidding.</p>
                <form class="mt-5 space-y-3" method="POST" action="{{ route('profile.phone.confirm') }}">
                    @csrf
                    <label class="label" for="registration-phone-otp-code">SMS verification code</label>
                    <input id="registration-phone-otp-code" class="field" name="code" inputmode="numeric"
                        autocomplete="one-time-code" pattern="[0-9]{6}" minlength="6" maxlength="6" required autofocus>
                    @error('code')
                        <p class="text-sm text-rose-600">{{ $message }}</p>
                    @enderror
                    <button class="btn btn-primary w-full" type="submit">Verify phone</button>
                </form>
                <form class="mt-3" method="POST" action="{{ route('profile.phone.send') }}">
                    @csrf
                    <button class="btn btn-ghost w-full" type="submit" data-phone-otp-resend
                        data-cooldown-seconds="{{ $phoneOtpRetryAfter }}">Resend SMS code</button>
                </form>
                <button class="mt-2 w-full py-2 text-sm font-semibold text-ink/55 hover:text-ink"
                    type="button" data-dismiss-registration-otp>Verify later</button>
            </div>
        </div>
        <script>
            (() => {
                const modal = document.getElementById('registration-phone-otp-modal');
                const dismiss = document.querySelector('[data-dismiss-registration-otp]');
                const resend = document.querySelector('[data-phone-otp-resend]');
                if (!modal) return;
                dismiss?.addEventListener('click', () => modal.classList.add('hidden'));

                if (!resend) return;
                let seconds = Math.max(0, Number(resend.dataset.cooldownSeconds) || 0);
                const updateResend = () => {
                    const minutes = String(Math.floor(seconds / 60)).padStart(2, '0');
                    const remaining = String(seconds % 60).padStart(2, '0');
                    resend.disabled = seconds > 0;
                    resend.textContent = seconds > 0
                        ? `Resend SMS code in ${minutes}:${remaining}`
                        : 'Resend SMS code';
                };
                updateResend();
                if (seconds > 0) {
                    const timer = window.setInterval(() => {
                        seconds = Math.max(0, seconds - 1);
                        updateResend();
                        if (seconds === 0) window.clearInterval(timer);
                    }, 1000);
                }
            })();
        </script>
    @endif

    @if ($user->phone_verified_at === null)
        <div x-show="!phoneVerified" class="mt-6 flex flex-col gap-4 rounded-[1.5rem] border border-amber-200 bg-amber-50 p-4 text-amber-950 sm:flex-row sm:items-center sm:p-5">
            <div class="flex min-w-0 flex-1 items-center gap-3">
                <span class="grid h-11 w-11 shrink-0 place-items-center rounded-2xl bg-white text-brand shadow-sm" aria-hidden="true">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                        <rect x="6" y="2.75" width="12" height="18.5" rx="2.3"></rect>
                        <path d="M10 18h4"></path>
                    </svg>
                </span>
                <div class="min-w-0 flex-1">
                    <p class="text-sm font-extrabold">{{ $am ? 'ጨረታ ለመጫረት የስልክ ቁጥርዎን ያረጋግጡ' : 'Verify your phone to start bidding' }}</p>
                    <p class="mt-1 hidden text-xs leading-relaxed text-amber-900/75 sm:block">{{ $am ? 'የተመዘገበውን ቁጥር በአንድ ጊዜ ኮድ ያረጋግጡ።' : 'Confirm your registered number with a one-time code.' }}</p>
                </div>
            </div>
            <button type="button" class="btn btn-primary min-h-11 w-full shrink-0 px-5 sm:w-auto"
                @click="open()" :aria-expanded="isOpen.toString()" aria-haspopup="dialog"
                aria-controls="dashboard-phone-verification-dialog">
                {{ $am ? 'ስልክ ቁጥርን ያረጋግጡ' : 'Verify phone' }}
            </button>
        </div>

        <div x-show="isOpen" x-cloak
            x-transition:enter="transition duration-200 ease-out"
            x-transition:enter-start="opacity-0"
            x-transition:enter-end="opacity-100"
            x-transition:leave="transition duration-150 ease-in"
            x-transition:leave-start="opacity-100"
            x-transition:leave-end="opacity-0"
            class="fixed inset-0 z-[10000] grid place-items-center overflow-y-auto bg-ink/60 p-3 backdrop-blur-[2px] sm:p-5"
            @click.self="close()">
            <section id="dashboard-phone-verification-dialog" x-ref="dialog" tabindex="-1"
                x-show="isOpen" x-transition
                @keydown="trapFocus($event)"
                class="relative max-h-[min(88dvh,42rem)] w-full max-w-lg overflow-y-auto rounded-[1.75rem] bg-white p-5 shadow-[0_28px_90px_-28px_rgba(31,22,53,0.55)] sm:p-7"
                role="dialog" aria-modal="true" aria-labelledby="dashboard-phone-verification-title">
                <button type="button" class="absolute right-4 top-4 grid h-11 w-11 place-items-center rounded-full border border-line text-ink/55 transition hover:bg-brand-soft hover:text-brand"
                    @click="close()" :disabled="submitting || verifying" aria-label="{{ $am ? 'የስልክ ማረጋገጫን ዝጋ' : 'Close phone verification' }}">
                    <svg class="h-5 w-5" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round">
                        <path d="m6 6 12 12M18 6 6 18"></path>
                    </svg>
                </button>

                <span class="grid h-12 w-12 place-items-center rounded-2xl bg-brand-soft text-brand" aria-hidden="true">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                        <rect x="6" y="2.75" width="12" height="18.5" rx="2.3"></rect>
                        <path d="M10 18h4"></path>
                    </svg>
                </span>
                <p class="mt-4 kicker">{{ $am ? 'የመለያ ማረጋገጫ' : 'Account verification' }}</p>
                <h2 id="dashboard-phone-verification-title" class="mt-1 pr-10 text-xl font-extrabold sm:text-2xl">
                    <span x-show="step !== 'success'">{{ $am ? 'ስልክ ቁጥርን ያረጋግጡ' : 'Verify your phone' }}</span>
                    <span x-show="step === 'success'">{{ $am ? 'ስልክ ቁጥሩ ተረጋግጧል' : 'Phone verified' }}</span>
                </h2>
                <p class="mt-2 text-sm leading-relaxed text-ink/60"
                    x-text="step === 'code' ? translations.codeSubtitle.replace(':phone', '+251 ' + phone) : (step === 'success' ? translations.successSubtitle : translations.phoneSubtitle)"></p>

                <p x-show="error" x-text="error" class="mt-4 rounded-2xl bg-rose-50 px-3.5 py-3 text-sm font-semibold text-rose-700"
                    role="alert" aria-live="assertive"></p>

                <div x-show="step === 'phone'" class="mt-5">
                    <label class="label" for="dashboard-phone-number">{{ $am ? 'የተመዘገበ ስልክ ቁጥር' : 'Registered phone number' }}</label>
                    <div class="flex">
                        <span class="inline-flex min-h-12 items-center rounded-l-2xl border border-r-0 border-line bg-paper px-3.5 text-sm font-semibold text-ink/65">+251</span>
                        <input id="dashboard-phone-number" x-ref="phoneInput" x-model="phone"
                            class="field w-full rounded-l-none" type="tel" inputmode="numeric"
                            autocomplete="tel-national" pattern="[79][0-9]{8}" maxlength="9" minlength="9"
                            :readonly="!canEditNumber" :aria-readonly="(!canEditNumber).toString()"
                            aria-describedby="dashboard-phone-hint">
                    </div>
                    <p id="dashboard-phone-hint" class="mt-2 text-xs text-ink/50">
                        <span x-show="canEditNumber">{{ $am ? 'ከ7 ወይም 9 የሚጀምሩ 9 አሃዞችን ያስገቡ።' : 'Enter 9 digits, starting with 7 or 9.' }}</span>
                        <span x-show="!canEditNumber && !smsOtpEnabled">{{ $am ? 'ቁጥርዎን ለመቀየር በቴሌግራም የራስዎን የስልክ እውቂያ መጀመሪያ ያረጋግጡ።' : 'Your number can only be changed after verifying your own Telegram contact.' }}</span>
                        <span x-show="!canEditNumber && smsOtpEnabled">{{ $am ? 'የኤስኤምኤስ ማረጋገጫ አሁን አልተዋቀረም።' : 'SMS phone verification is not configured right now.' }}</span>
                    </p>

                    @if (! $smsOtpEnabled && $telegramPhoneEnabled && filled($user->telegram_id))
                        <button type="button" class="btn btn-ghost mt-3 min-h-11 w-full px-4"
                            x-show="step === 'phone' && !telegramContactVerified"
                            @click="startTelegramChange()" :disabled="submitting || verifying">
                            {{ $am ? 'ቁጥርዎን ለመቀየር የቴሌግራም እውቂያዎን ያረጋግጡ' : 'Verify Telegram contact to change number' }}
                        </button>
                        <p x-show="telegramPolling" class="mt-2 text-xs text-ink/55" role="status" aria-live="polite">
                            {{ $am ? 'የራስዎን ስልክ እውቂያ ለ5Santim ቦት ያጋሩ። ሲረጋገጥ ይህ ገጽ ይዘምናል።' : 'Share your own phone contact with the 5Santim bot. This page will update when it is verified.' }}
                        </p>
                    @elseif (! $smsOtpEnabled && blank($user->telegram_id))
                        <p class="mt-3 rounded-2xl bg-amber-50 px-3.5 py-3 text-xs leading-relaxed text-amber-900">
                            {{ $am ? 'ስልክ ቁጥርን ለማረጋገጥ ከዚህ መገለጫ ጋር የተገናኘው የቴሌግራም መለያ ያስፈልጋል። መለያውን ማግኘት ካልቻሉ ድጋፍን ያነጋግሩ።' : 'Phone verification needs the Telegram account linked to this profile. Contact support if you cannot access it.' }}
                        </p>
                    @endif
                </div>

                <div x-show="step === 'code'" x-cloak class="mt-5">
                    <label class="label" for="dashboard-phone-code">{{ $am ? 'የ6 አሃዝ ማረጋገጫ ኮድ' : 'Six-digit verification code' }}</label>
                    <input id="dashboard-phone-code" x-ref="codeInput" x-model="code"
                        class="field min-h-12 text-center text-lg tracking-[0.35em]" type="text"
                        inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}"
                        minlength="6" maxlength="6" aria-describedby="dashboard-phone-code-hint">
                    <p id="dashboard-phone-code-hint" class="mt-2 text-xs text-ink/50">
                        {{ $am ? 'ኮዱ በመለያዎ ላይ በተዋቀረው የማረጋገጫ ዘዴ ይላካል።' : 'Code delivery follows your account’s configured verification method.' }}
                    </p>
                    <button type="button" class="mt-3 min-h-11 text-sm font-bold text-brand hover:underline"
                        @click="step = 'phone'; error = ''; message = ''">
                        {{ $am ? 'ስልክ ቁጥር ቀይር' : 'Change phone number' }}
                    </button>
                </div>

                <div x-show="step === 'success'" x-cloak class="mt-5 rounded-2xl bg-emerald-50 px-4 py-4 text-sm font-semibold text-emerald-800">
                    {{ $am ? 'ስልክ ቁጥርዎ ተረጋግጧል። አሁን ጨረታ መጫረት ይችላሉ።' : 'Your phone has been verified. You can now place bids.' }}
                </div>

                <div class="mt-5 grid gap-2 sm:grid-cols-2">
                    <button x-show="step === 'phone'" type="button" class="btn btn-primary min-h-12 w-full"
                        @click="sendCode()" :disabled="submitting || verifying || !canSendCode">
                        <span x-show="!submitting">{{ $am ? 'የማረጋገጫ ኮድ ላክ' : 'Send verification code' }}</span>
                        <span x-show="submitting" class="inline-flex items-center gap-2">
                            <svg class="h-4 w-4 animate-spin" aria-hidden="true" viewBox="0 0 24 24" fill="none">
                                <circle cx="12" cy="12" r="9" stroke="currentColor" stroke-opacity=".25" stroke-width="3"></circle>
                                <path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="3" stroke-linecap="round"></path>
                            </svg>
                            {{ $am ? 'በመላክ ላይ…' : 'Sending…' }}
                        </span>
                    </button>
                    <button x-show="step === 'code'" type="button" class="btn btn-primary min-h-12 w-full"
                        @click="confirmCode()" :disabled="submitting || verifying || code.length !== 6">
                        <span x-show="!verifying">{{ $am ? 'ስልክ ቁጥርን ያረጋግጡ' : 'Verify phone' }}</span>
                        <span x-show="verifying" class="inline-flex items-center gap-2">
                            <svg class="h-4 w-4 animate-spin" aria-hidden="true" viewBox="0 0 24 24" fill="none">
                                <circle cx="12" cy="12" r="9" stroke="currentColor" stroke-opacity=".25" stroke-width="3"></circle>
                                <path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="3" stroke-linecap="round"></path>
                            </svg>
                            {{ $am ? 'በማረጋገጥ ላይ…' : 'Verifying…' }}
                        </span>
                    </button>
                    <button x-show="step === 'code'" type="button" class="btn btn-ghost min-h-12 w-full"
                        @click="resendCode()" :disabled="submitting || cooldown > 0 || !canSendCode">
                        <span x-show="cooldown <= 0">{{ $am ? 'ኮዱን እንደገና ላክ' : 'Resend code' }}</span>
                        <span x-show="cooldown > 0" x-text="`${translations.resendIn} ${String(Math.floor(cooldown / 60)).padStart(2, '0')}:${String(cooldown % 60).padStart(2, '0')} ${translations.resendSuffix}`"></span>
                    </button>
                    <button x-show="step === 'success'" type="button" class="btn btn-primary min-h-12 w-full sm:col-span-2"
                        @click="finish()">{{ $am ? 'ጨርስ' : 'Done' }}</button>
                </div>

                <form x-ref="telegramForm" class="hidden" method="POST" action="{{ route('profile.phone.telegram.start') }}"
                    target="_blank" rel="noopener">
                    @csrf
                </form>
            </section>
        </div>
    @endif

    <div class="mt-8 grid gap-6 lg:grid-cols-[280px_1fr] lg:items-start">
        <aside class="card overflow-hidden lg:hidden" data-mobile-dashboard-profile x-data="{ open: false }">
            <button
                type="button"
                class="flex min-h-[4.75rem] w-full items-center gap-3 p-3 text-left"
                @click="open = !open"
                :aria-expanded="open.toString()"
                aria-controls="mobile-dashboard-profile-details">
                <span class="avatar h-12 w-12 shrink-0 overflow-hidden p-0">
                    @if ($user->avatarUrl())
                        <img src="{{ $user->avatarUrl() }}" alt="" class="h-full w-full object-cover">
                    @else
                        {{ $user->initials() }}
                    @endif
                </span>
                <span class="min-w-0 flex-1">
                    <span class="block text-[10px] font-bold uppercase tracking-[0.14em] text-accent">Your profile</span>
                    <span class="mt-0.5 block truncate text-base font-bold text-ink">{{ $user->name }}</span>
                </span>
                <svg class="h-5 w-5 shrink-0 text-ink/50 transition-transform duration-200" :class="open && 'rotate-180'" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m6 9 6 6 6-6"/></svg>
            </button>
            <div
                id="mobile-dashboard-profile-details"
                x-show="open"
                x-cloak
                x-transition:enter="transition-all duration-200 ease-out"
                x-transition:enter-start="max-h-0 -translate-y-2 opacity-0"
                x-transition:enter-end="max-h-[30rem] translate-y-0 opacity-100"
                x-transition:leave="transition-all duration-200 ease-in"
                x-transition:leave-start="max-h-[30rem] translate-y-0 opacity-100"
                x-transition:leave-end="max-h-0 -translate-y-2 opacity-0"
                class="max-h-[30rem] overflow-hidden">
                <div class="border-t border-line px-4 pb-4 pt-3 text-left">
                    <p class="text-sm text-ink/60">{{ $user->phone }}</p>
                    <div class="mt-2">
                        @if ($user->phone_verified_at && $user->status === 'active')
                            <span class="badge badge-ok">Phone verified</span>
                        @else
                            <span class="badge badge-warn">Needs phone OTP</span>
                        @endif
                    </div>
                    <dl class="mt-4 space-y-2.5 text-sm">
                        <div class="flex justify-between gap-3 border-b border-line pb-2"><dt class="text-ink/50">Country</dt><dd class="font-semibold">{{ $user->profile?->country ?: '—' }}</dd></div>
                        <div class="flex justify-between gap-3 border-b border-line pb-2"><dt class="text-ink/50">City</dt><dd class="font-semibold">{{ $user->profile?->city ?: '—' }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-ink/50">Address</dt><dd class="max-w-[60%] text-right font-semibold">{{ $user->profile?->address ?: '—' }}</dd></div>
                    </dl>
                    <div class="mt-4 grid grid-cols-2 gap-2">
                        <a class="btn btn-primary w-full px-3" href="{{ route('profile') }}">Edit profile</a>
                        <a class="btn btn-ghost w-full px-3" href="{{ route('profile') }}#password">Security</a>
                    </div>
                </div>
            </div>
        </aside>

        <aside class="card hidden self-start p-6 pb-4 text-center lg:sticky lg:top-24 lg:z-10 lg:block">
            <div class="avatar-lg mx-auto overflow-hidden p-0">
                @if ($user->avatarUrl())
                    <img src="{{ $user->avatarUrl() }}" alt="" class="h-full w-full object-cover">
                @else
                    {{ $user->initials() }}
                @endif
            </div>
            <h2 class="mt-4 text-xl font-bold">{{ $user->name }}</h2>
            <p class="mt-1 text-sm text-ink/55">{{ $user->phone }}</p>
            <div class="mt-3">
                @if ($user->phone_verified_at && $user->status === 'active')
                    <span class="badge badge-ok">Phone verified</span>
                @else
                    <span class="badge badge-warn">Needs phone OTP</span>
                @endif
            </div>
            <dl class="mt-6 space-y-3 text-left text-sm">
                <div class="flex justify-between gap-3 border-b border-line pb-2"><dt class="text-ink/50">Country</dt><dd class="font-semibold">{{ $user->profile?->country ?: '—' }}</dd></div>
                <div class="flex justify-between gap-3 border-b border-line pb-2"><dt class="text-ink/50">City</dt><dd class="font-semibold">{{ $user->profile?->city ?: '—' }}</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-ink/50">Address</dt><dd class="max-w-[55%] text-right font-semibold">{{ $user->profile?->address ?: '—' }}</dd></div>
            </dl>
            <div class="mt-4 space-y-2">
                <a class="btn btn-primary w-full" href="{{ route('profile') }}">Edit profile</a>
                <a class="btn btn-ghost w-full" href="{{ route('profile') }}#password">Security</a>
            </div>
        </aside>

        <div class="space-y-6">
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-3 sm:gap-4">
                <article class="stat-card sm:col-span-2">
                    <p class="text-sm font-semibold text-ink/55">Wallet balance</p>
                    <p class="mt-3 text-5xl font-extrabold text-brand">{{ money($totalBiddingBalance) }}</p>
                    <p class="mt-2 text-sm text-ink/50">Available for entry fees · cash plus bidding bonus</p>
                    <p class="mt-1 text-xs text-ink/45">Cash {{ money($wallet->available_balance) }} · Bonus {{ money($wallet->bonus_balance) }} (bidding only)</p>
                    <div class="mt-4 flex flex-wrap gap-2">
                        <button class="btn btn-accent" type="button" @click="$dispatch('wallet-deposit-open')">Deposit</button>
                        <a class="btn btn-ghost" href="{{ route('wallet.index') }}">Open wallet</a>
                    </div>
                </article>
                <article class="relative overflow-hidden rounded-[1.5rem] border border-brand/20 bg-gradient-to-br from-brand via-[#4e3b81] to-[#7358a8] p-5 text-white shadow-[0_18px_45px_-25px_rgba(62,45,105,0.75)]">
                    <div class="pointer-events-none absolute inset-0 bg-white/5"></div>
                    <div class="relative">
                        <p class="text-sm font-semibold text-white/80">Live auctions</p>
                        <p class="mt-3 text-4xl font-extrabold">{{ $activeAuctions }}</p>
                        <p class="mt-1 text-sm text-white/75">Active participations</p>
                        <div class="mt-4 rounded-2xl border border-white/15 bg-white/10 px-3 py-2.5 backdrop-blur">
                            <p class="text-[11px] font-bold tracking-wide text-white/75 uppercase">Bonus available · bidding only</p>
                            <p class="mt-1 text-xl font-extrabold text-accent">{{ money($wallet->bonus_balance) }}</p>
                            <p class="mt-1 text-[10px] text-white/70">Awards in the last 50 days: {{ money($recentBonusTotal) }}</p>
                        </div>
                    </div>
                </article>
            </div>

            <div class="grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-3">
                <a href="{{ route('profile') }}" class="card p-5 hover:border-brand">
                    <p class="font-bold">My profile</p>
                    <p class="mt-1 text-sm text-ink/55">Photo, address, phone and country</p>
                </a>
                <a href="{{ route('wallet.deposit') }}" class="card p-5 hover:border-brand">
                    <p class="font-bold">Fund wallet</p>
                    <p class="mt-1 text-sm text-ink/55">Deposit ETB before you participate</p>
                </a>
                <a href="{{ route('auctions.index', ['status' => 'live']) }}" class="card p-5 hover:border-brand">
                    <p class="font-bold">Browse live auctions</p>
                    <p class="mt-1 text-sm text-ink/55">Join and submit sealed bids</p>
                </a>
                <a href="{{ route('my.bids') }}" class="card p-5 hover:border-brand">
                    <p class="font-bold">My bids</p>
                    <p class="mt-1 text-sm text-ink/55">{{ $bidCount }} accepted submissions</p>
                </a>
                <a href="{{ route('notifications.index') }}" class="card p-5 hover:border-brand">
                    <p class="font-bold">Notifications</p>
                    <p class="mt-1 text-sm text-ink/55">Deposits, results and reminders</p>
                </a>
                <a href="{{ route('my.winnings') }}" class="card p-5 hover:border-brand">
                    <p class="font-bold">My Winnings</p>
                    <p class="mt-1 text-sm text-ink/55">View auctions you won and receiving notes</p>
                </a>
            </div>

            <section class="card p-6">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <p class="kicker">My auctions</p>
                        <h2 class="mt-2 text-2xl font-bold">Keep bidding sealed until results publish.</h2>
                    </div>
                    <div class="rounded-2xl bg-brand-soft px-4 py-3 text-right">
                        <p class="text-xs font-semibold tracking-wide text-ink/50 uppercase">Pending deposits</p>
                        <p class="mt-1 text-xl font-extrabold text-brand">{{ money($pendingDeposits) }}</p>
                    </div>
                </div>
                @if ($myAuctions->isEmpty())
                    <p class="mt-3 text-ink/60">No auctions yet. Verify your phone, fund your wallet, then place one sealed bid per item.</p>
                    <div class="mt-6 flex flex-wrap gap-3">
                        <a class="btn btn-accent" href="{{ route('auctions.index') }}">Explore auctions</a>
                        <a class="btn btn-primary" href="{{ route('wallet.deposit') }}">Fund wallet</a>
                    </div>
                @else
                    <div class="mt-4 space-y-3">
                        @foreach ($myAuctions as $participation)
                            @if ($participation->auction)
                                @php
                                    $wonThis = $participation->auction->result
                                        && $participation->auction->result->published_at
                                        && (int) $participation->auction->result->winner_user_id === (int) auth()->id();
                                @endphp
                            <a class="flex items-center justify-between gap-3 rounded-2xl bg-brand-soft/50 px-4 py-3 text-sm hover:bg-brand-soft" href="{{ route('auctions.show', $participation->auction) }}">
                                <span class="min-w-0">
                                    <span class="flex flex-wrap items-center gap-2">
                                        <span class="truncate font-semibold">{{ $participation->auction->title }}</span>
                                        @if ($wonThis)
                                            <span class="rounded-full bg-accent px-2 py-0.5 text-[10px] font-extrabold tracking-wide text-ink uppercase">You won</span>
                                        @endif
                                    </span>
                                    <span class="mt-0.5 block font-mono text-[11px] text-ink/45">{{ $participation->auction->reference }}</span>
                                </span>
                                @include('partials.status', ['status' => $participation->auction->publicStatus()])
                            </a>
                            @else
                                <div class="rounded-2xl bg-paper px-4 py-3 text-sm text-ink/55">DELETED — historical auction participation retained.</div>
                            @endif
                        @endforeach
                    </div>
                    <a class="btn btn-ghost mt-5" href="{{ route('my.auctions') }}">Open my auctions</a>
                @endif
            </section>

            <div class="grid gap-6 lg:grid-cols-2">
                <section class="card p-5">
                    <div class="flex items-center justify-between">
                        <h2 class="font-bold">Recent wallet activity</h2>
                        <a class="text-sm font-semibold text-brand" href="{{ route('wallet.index') }}">Open wallet</a>
                    </div>
                    @forelse ($transactions as $transaction)
                        <div class="mt-3 flex items-center justify-between rounded-2xl bg-paper px-3 py-2.5 text-sm">
                            <span>{{ $transaction->type === 'promotional_credit' ? 'Bonus credit' : ($transaction->type === 'bonus_expiry' ? 'Bonus expired' : ucfirst(str_replace('_', ' ', $transaction->type))) }}</span>
                            <span class="font-semibold {{ $transaction->direction === 'credit' ? 'text-emerald-700' : 'text-ink' }}">
                                {{ $transaction->direction === 'credit' ? '+' : '−' }}{{ money($transaction->amount) }}
                            </span>
                        </div>
                    @empty
                        <p class="mt-4 text-sm text-ink/55">No wallet transactions yet.</p>
                    @endforelse
                </section>
                <section class="card p-5">
                    <div class="flex items-center justify-between">
                        <h2 class="font-bold">Notifications</h2>
                        <a class="text-sm font-semibold text-brand" href="{{ route('notifications.index') }}">See all</a>
                    </div>
                    @forelse ($notifications as $notification)
                        <div class="mt-3 rounded-2xl bg-paper px-3 py-2.5 text-sm">
                            <p class="font-semibold">{{ $notification->title }}</p>
                            <p class="text-ink/55">{{ $notification->body }}</p>
                        </div>
                    @empty
                        <p class="mt-4 text-sm text-ink/55">No notifications yet.</p>
                    @endforelse
                </section>
            </div>
        </div>
    </div>
</div>
@endsection

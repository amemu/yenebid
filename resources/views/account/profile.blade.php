@extends('layouts.app')
@section('content')
@php
    $profilePhoneInput = old('phone', \App\Support\EthiopianPhone::localDigits($user->phone));
    $profilePhoneInput = is_string($profilePhoneInput) ? $profilePhoneInput : '';
    $profilePhoneChanged = \App\Support\EthiopianPhone::localDigits($profilePhoneInput)
        !== \App\Support\EthiopianPhone::localDigits($user->phone);
@endphp
<div class="page-shell">
    <div class="mb-6">
        <p class="kicker">Account</p>
        <h1 class="section-title">My profile</h1>
        <p class="mt-1 text-sm text-ink/55">{{ $user->phone }} · Phone number {{ $user->phone_verified_at ? 'verified' : 'not verified' }}</p>
    </div>
    @include('partials.account-pills')

    <div class="mt-8 grid gap-6 lg:grid-cols-2">
        <form class="card space-y-4 p-6" method="POST" action="{{ route('profile.update') }}" enctype="multipart/form-data">
            @csrf @method('PUT')
            <h2 class="text-lg font-bold">Profile details</h2>
            <div class="rounded-2xl border border-dashed border-line bg-paper/70 p-4 transition focus-within:ring-2 focus-within:ring-brand/25 sm:p-5">
                <div class="flex items-center gap-4">
                    <div class="avatar-lg shrink-0 overflow-hidden p-0" data-avatar-preview>
                        <img data-avatar-image data-original-src="{{ $user->avatarUrl() ?? '' }}"
                            src="{{ $user->avatarUrl() ?? '' }}" alt="Profile picture preview"
                            class="h-full w-full object-cover {{ $user->avatarUrl() ? '' : 'hidden' }}">
                        <span data-avatar-initials class="{{ $user->avatarUrl() ? 'hidden' : '' }}">{{ $user->initials() }}</span>
                    </div>
                    <div class="min-w-0 flex-1">
                        <h3 class="font-bold">Profile picture</h3>
                        <p class="mt-1 text-sm text-ink/60">Add a clear photo so other participants can recognize your account.</p>
                        <div class="mt-3 flex flex-wrap items-center gap-2">
                            <label for="profile-avatar" class="btn btn-ghost cursor-pointer">Choose photo</label>
                            <button type="button" data-avatar-reset class="btn btn-ghost hidden">Cancel selection</button>
                        </div>
                    </div>
                </div>
                <input id="profile-avatar" class="sr-only" type="file" name="avatar"
                    accept="image/jpeg,image/png,image/webp" aria-describedby="profile-avatar-help profile-avatar-status"
                    data-avatar-input>
                <p id="profile-avatar-help" class="mt-3 text-xs text-ink/55">JPG, PNG, or WebP. Maximum file size: 2 MB. Your new photo appears here before you save.</p>
                <p id="profile-avatar-status" class="mt-1 text-xs font-medium text-ink/60" role="status" aria-live="polite">
                    @if ($user->avatarUrl()) Current profile photo. Choose another photo to replace it. @else No photo selected yet. @endif
                </p>
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <div><label class="label">First name</label><input class="field" name="first_name" value="{{ old('first_name', $user->first_name ?: explode(' ', $user->name)[0] ?? '') }}" required></div>
                <div><label class="label">Last name</label><input class="field" name="last_name" value="{{ old('last_name', $user->last_name ?: (explode(' ', $user->name, 2)[1] ?? '')) }}" required></div>
            </div>
            <div><label class="label">Address</label><input class="field" name="address" value="{{ old('address', $user->profile?->address ?? '') }}" required></div>
            <div><label class="label">City</label><input class="field" name="city" value="{{ old('city', $user->profile?->city ?? '') }}"></div>
            <div>
                <label class="label">Country</label>
                <input class="field bg-paper text-ink/70" value="Ethiopia" readonly>
            </div>
            <button class="btn btn-primary" type="submit">Save profile</button>
        </form>
        <div class="space-y-6">
            <div id="phone" class="card space-y-4 p-6">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 class="text-lg font-bold">Phone number</h2>
                    @if ($user->phone_verified_at)
                        <span class="badge badge-ok">Verified account</span>
                    @else
                        <span class="badge badge-warn">Unverified account</span>
                    @endif
                </div>
                <p class="text-sm text-ink/60">
                    @if ($user->phone_verified_at)
                        Verified {{ $user->phone_verified_at->timezone(config('app.timezone'))->format('d M Y H:i') }}. Changing the number marks the account unverified until OTP confirmation.
                    @else
                        Not verified. Confirm with OTP before you can place bids.
                    @endif
                </p>
                @if ($smsOtpEnabled)
                    <p class="mt-1 text-xs text-ink/55">To change this number, enter the new mobile number. We will send an SMS code to it, and your account stays unverified until you confirm the code.</p>
                    @unless ($smsOtpReady)
                        <p class="text-xs text-rose-600">SMS phone verification is not configured. Phone changes are unavailable right now.</p>
                    @endunless
                @elseif ($telegramPhoneEnabled)
                    <p class="mt-1 text-xs text-ink/55">To change this number, verify the phone linked to your Telegram account. The new number must match; your account becomes unverified until you confirm the OTP.</p>
                @else
                    <p class="mt-1 text-xs text-ink/55">Phone changes require SMS verification. SMS OTP is currently disabled.</p>
                @endif
                @if (! $smsOtpEnabled && $user->telegram_id && $telegramPhoneEnabled)
                    <form id="profile-phone-telegram-form" class="hidden" method="POST" action="{{ route('profile.phone.telegram.start') }}" target="_blank" rel="noopener">
                        @csrf
                    </form>
                    <div class="flex flex-wrap items-center gap-3">
                        <button class="btn btn-accent" type="submit" form="profile-phone-telegram-form"
                            data-phone-contact-verify @if ($user->phone_verified_at && ! $profilePhoneChanged) hidden @endif>
                            Verify my Telegram contact
                        </button>
                        <span class="text-xs text-ink/55" data-phone-contact-status
                            @if ($user->phone_verified_at && ! $profilePhoneChanged) hidden @endif
                            aria-live="polite">Verify the contact before saving a different number.</span>
                    </div>
                @elseif (! $smsOtpEnabled && ! $user->telegram_id && $telegramPhoneEnabled)
                    <p class="text-xs text-amber-700">Link a Telegram account before changing your phone number.</p>
                @endif
                <form class="space-y-3" method="POST" action="{{ route('profile.phone') }}" data-profile-phone-form>
                    @csrf @method('PUT')
                    <div>
                        <label class="label" for="profile-phone">Mobile number</label>
                        <div class="flex">
                            <span class="inline-flex items-center rounded-l-2xl border border-r-0 border-line bg-paper px-3 text-sm font-semibold text-ink/70">+251</span>
                            <input id="profile-phone" class="field w-full rounded-l-none" type="tel" name="phone"
                                value="{{ \App\Support\EthiopianPhone::localDigits($profilePhoneInput) }}"
                                inputmode="numeric" autocomplete="tel-national" pattern="[79][0-9]{8}"
                                maxlength="9" minlength="9" data-profile-phone-input required>
                        </div>
                        <p class="mt-1 text-xs text-ink/50">Enter 9 digits: start with 7 or 9, followed by 8 digits.</p>
                        @if ($smsOtpEnabled)
                            <span class="mt-1 block text-xs text-ink/55" data-phone-contact-status aria-live="polite">
                                @if (! $smsOtpReady) SMS OTP is not configured. @endif
                            </span>
                        @endif
                    </div>
                    <button class="btn btn-ghost" type="submit" data-profile-phone-save
                        data-otp-cooldown-seconds="{{ $phoneOtpRetryAfter }}"
                        @if ($user->phone_verified_at && ! $profilePhoneChanged) hidden @endif>
                        Save phone &amp; send {{ $smsOtpEnabled ? 'SMS' : 'activation' }} OTP
                    </button>
                </form>
                @if ($smsOtpEnabled && $phoneOtpPending)
                    <form class="flex gap-2" method="POST" action="{{ route('profile.phone.confirm') }}" data-profile-phone-confirm>
                        @csrf
                        <input class="field" name="code" placeholder="6-digit SMS code" inputmode="numeric"
                            autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" minlength="6" required>
                        <button class="btn btn-primary" type="submit">Confirm OTP</button>
                    </form>
                @elseif (! $smsOtpEnabled && ! $user->phone_verified_at)
                    @if ($user->telegram_id)
                        <p class="text-sm text-ink/60">A phone-change verification code is sent to your linked Telegram account and expires after 10 minutes. <a class="font-semibold text-brand" href="https://t.me/{{ \App\Support\TelegramAuth::botUsername() }}" target="_blank" rel="noopener">Open the bot and press Start</a> if you have not received it.</p>
                    @endif
                    <form class="flex gap-2" method="POST" action="{{ route('profile.phone.confirm') }}">
                        @csrf
                        <input class="field" name="code" placeholder="6-digit code" inputmode="numeric" maxlength="6" required>
                        <button class="btn btn-primary" type="submit">Confirm OTP</button>
                    </form>
                @endunless
            </div>
            <form id="password" class="card space-y-4 p-6" method="POST" action="{{ route('profile.password') }}">
                @csrf @method('PUT')
                <h2 class="text-lg font-bold">Security</h2>
                <p class="text-xs text-ink/50">Password must be at least 4 characters.</p>
                <input class="field" type="password" name="current_password" placeholder="Current password" required>
                <input class="field" type="password" name="password" placeholder="New password" minlength="4" required>
                <input class="field" type="password" name="password_confirmation" placeholder="Confirm new password" minlength="4" required>
                <button class="btn btn-accent" type="submit">Update password</button>
            </form>
            <form class="card space-y-3 p-6" method="POST" action="{{ route('profile.identity') }}" enctype="multipart/form-data">
                @csrf
                <h2 class="text-lg font-bold">Identity document</h2>
                <p class="text-sm text-ink/60">Document review status: {{ ucfirst($user->identity_status) }}</p>
                <p class="text-sm text-ink/60">Optional unless an administrator requires it.</p>
                <input class="field" type="file" name="document" accept=".jpg,.jpeg,.png,.pdf" required>
                <button class="btn btn-ghost" type="submit">Submit for review</button>
            </form>
        </div>
    </div>
</div>
<script>
    (() => {
        const input = document.querySelector('[data-avatar-input]');
        const image = document.querySelector('[data-avatar-image]');
        const initials = document.querySelector('[data-avatar-initials]');
        const status = document.getElementById('profile-avatar-status');
        const reset = document.querySelector('[data-avatar-reset]');
        if (!input || !image || !initials || !status || !reset) return;

        const originalSrc = image.dataset.originalSrc || '';
        const originalStatus = status.textContent.trim();

        const restorePreview = () => {
            input.value = '';
            if (originalSrc) image.src = originalSrc;
            else image.removeAttribute('src');
            image.classList.toggle('hidden', !originalSrc);
            initials.classList.toggle('hidden', Boolean(originalSrc));
            status.textContent = originalStatus;
            reset.classList.add('hidden');
        };

        input.addEventListener('change', () => {
            const file = input.files && input.files[0];
            if (!file) return;

            const allowedTypes = ['image/jpeg', 'image/png', 'image/webp'];
            if (!allowedTypes.includes(file.type) || file.size > 2 * 1024 * 1024) {
                status.textContent = 'Choose a JPG, PNG, or WebP image no larger than 2 MB.';
                input.value = '';
                return;
            }

            const reader = new FileReader();
            reader.onload = () => {
                image.src = String(reader.result);
                image.classList.remove('hidden');
                initials.classList.add('hidden');
                status.textContent = `${file.name} selected. Save your profile to apply this photo.`;
                reset.classList.remove('hidden');
            };
            reader.onerror = () => {
                status.textContent = 'This photo could not be previewed. Please choose another file.';
                input.value = '';
            };
            reader.readAsDataURL(file);
        });

        reset.addEventListener('click', restorePreview);
    })();
</script>
@if ($smsOtpEnabled || ($user->telegram_id && $telegramPhoneEnabled))
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const form = document.querySelector('[data-profile-phone-form]');
            const input = document.querySelector('[data-profile-phone-input]');
            const save = document.querySelector('[data-profile-phone-save]');
            const verify = document.querySelector('[data-phone-contact-verify]');
            const status = document.querySelector('[data-phone-contact-status]');
            const confirmForm = document.querySelector('[data-profile-phone-confirm]');
            if (!form || !input || !save || !status) return;

            const smsMode = @js($smsOtpEnabled);
            const smsReady = @js($smsOtpReady);
            const phoneOtpPending = @js($phoneOtpPending);
            let cooldownSeconds = Math.max(0, Number(save.dataset.otpCooldownSeconds) || 0);
            const defaultSaveLabel = save.textContent.trim();
            const currentPhone = @js(\App\Support\EthiopianPhone::localDigits($user->phone));
            const accountVerified = @js((bool) $user->phone_verified_at);
            const statusUrl = @js(route('profile.phone.telegram.status'));
            const availabilityUrl = @js(route('profile.phone.availability'));
            let verifiedPhone = '';
            let pollTimeout = null;
            let pollUntil = 0;
            let availabilityTimer = null;
            let availabilityRequest = 0;
            let phoneAvailability = 'idle';

            const localDigits = (value) => {
                let digits = String(value || '').replace(/\D/g, '');
                if (digits.startsWith('251') && digits.length === 12) digits = digits.slice(3);
                if (digits.startsWith('0') && digits.length === 10) digits = digits.slice(1);
                return digits.slice(0, 9);
            };

            const updateForm = () => {
                const digits = localDigits(input.value);
                if (input.value !== digits) input.value = digits;

                const changed = digits !== currentPhone;
                const valid = /^[79]\d{8}$/.test(digits);
                const matches = verifiedPhone !== '' && digits === localDigits(verifiedPhone);
                const checkingAvailability = phoneAvailability === 'checking';
                const phoneUnavailable = phoneAvailability === 'unavailable';
                const availabilityError = phoneAvailability === 'error';
                const blocked = checkingAvailability || phoneUnavailable || availabilityError;

                if (smsMode) {
                    if (verify) verify.hidden = true;
                    if (confirmForm) confirmForm.hidden = !phoneOtpPending || changed;
                    status.hidden = !blocked && accountVerified && !changed;
                    save.hidden = blocked || (accountVerified && !changed);
                    save.disabled = !smsReady || blocked || !valid || (accountVerified && !changed) || cooldownSeconds > 0;
                    if (cooldownSeconds > 0) {
                        const minutes = String(Math.floor(cooldownSeconds / 60)).padStart(2, '0');
                        const seconds = String(cooldownSeconds % 60).padStart(2, '0');
                        save.textContent = `Save phone & send SMS OTP · ${minutes}:${seconds}`;
                    } else {
                        save.textContent = defaultSaveLabel;
                    }
                    status.classList.toggle('text-rose-700', phoneUnavailable || !smsReady);
                    status.classList.toggle('text-ink/55', phoneUnavailable || !smsReady);

                    if (phoneUnavailable) {
                        status.textContent = 'This phone number is already registered to another account. Choose a different number.';
                    } else if (checkingAvailability) {
                        status.textContent = 'Checking whether this number is available…';
                    } else if (availabilityError) {
                        status.textContent = 'Could not check this number right now. Please edit it or reload before continuing.';
                    } else if (!smsReady) {
                        status.textContent = 'SMS OTP is not configured. Phone changes are unavailable.';
                    } else if (changed || !accountVerified) {
                        status.textContent = 'A six-digit SMS code will be sent to this number.';
                    } else {
                        status.textContent = '';
                    }

                    return;
                }

                verify.hidden = blocked || (accountVerified && (!changed || matches));
                status.hidden = !blocked && accountVerified && !changed;
                save.hidden = blocked || (changed ? !matches : accountVerified);
                save.disabled = blocked || !valid || (changed && !matches) || (accountVerified && !changed);
                status.classList.toggle('text-rose-700', phoneUnavailable);
                status.classList.toggle('text-ink/55', !phoneUnavailable);

                if (phoneUnavailable) {
                    status.textContent = 'This phone number is already registered to another account. Choose a different number.';
                } else if (checkingAvailability) {
                    status.textContent = 'Checking whether this number is available…';
                } else if (availabilityError) {
                    status.textContent = 'Could not check this number right now. Please edit it or reload before continuing.';
                } else if (matches) {
                    status.textContent = 'Telegram contact verified. Save to update your number and request activation OTP.';
                } else if (verifiedPhone) {
                    status.textContent = 'The entered number does not match your Telegram contact.';
                } else if (!changed && !accountVerified) {
                    status.textContent = 'Your number is unchanged. Save to send or resend the activation OTP.';
                } else {
                    status.textContent = 'Verify the contact before saving a different number.';
                }
            };

            const checkPhoneAvailability = async (requestId, digits) => {
                try {
                    const query = new URLSearchParams({ phone: digits });
                    const response = await fetch(`${availabilityUrl}?${query.toString()}`, {
                        headers: { Accept: 'application/json' },
                    });
                    if (requestId !== availabilityRequest) return;
                    if (!response.ok) throw new Error(`Phone availability returned ${response.status}.`);

                    const result = await response.json();
                    phoneAvailability = result.available ? 'available' : 'unavailable';
                } catch {
                    if (requestId !== availabilityRequest) return;
                    phoneAvailability = 'error';
                }

                updateForm();
            };

            const queuePhoneAvailability = () => {
                window.clearTimeout(availabilityTimer);
                const requestId = ++availabilityRequest;
                const digits = localDigits(input.value);
                const changed = digits !== currentPhone;
                const valid = /^[79]\d{8}$/.test(digits);

                if (!changed || !valid) {
                    phoneAvailability = 'idle';
                    updateForm();
                    return;
                }

                phoneAvailability = 'checking';
                updateForm();
                availabilityTimer = window.setTimeout(
                    () => checkPhoneAvailability(requestId, digits),
                    350,
                );
            };

            const refreshStatus = async () => {
                try {
                    const response = await fetch(statusUrl, { headers: { Accept: 'application/json' } });
                    if (response.status === 429) {
                        const retryAfter = Math.max(5, Number(response.headers.get('Retry-After')) || 5);
                        status.textContent = `Please wait ${retryAfter} seconds before checking Telegram again.`;
                        return 'throttled';
                    }
                    if (!response.ok) throw new Error(`Verification status returned ${response.status}.`);
                    const result = await response.json();
                    if (result.status === 'verified' && result.phone) {
                        verifiedPhone = localDigits(result.phone);
                        input.value = verifiedPhone;
                        queuePhoneAvailability();
                    }
                    updateForm();
                    return result.status;
                } catch {
                    status.textContent = 'Could not check Telegram verification. Please try again.';
                    return 'error';
                }
            };

            const schedulePoll = (delay = 5000) => {
                window.clearTimeout(pollTimeout);
                if (Date.now() < pollUntil) {
                    pollTimeout = window.setTimeout(poll, delay);
                } else {
                    status.textContent = 'No Telegram confirmation received yet. You can start verification again.';
                }
            };

            const poll = async () => {
                const result = await refreshStatus();
                if (result === 'verified') {
                    window.clearTimeout(pollTimeout);
                    return;
                }
                if (result === 'expired' || result === 'unlinked' || result === 'not_started') {
                    window.clearTimeout(pollTimeout);
                    if (result === 'expired') status.textContent = 'This verification link expired. Start verification again.';
                    return;
                }
                schedulePoll(result === 'throttled' ? 10000 : result === 'error' ? 7000 : 5000);
            };

            input.addEventListener('input', queuePhoneAvailability);
            verify?.addEventListener('click', () => {
                status.textContent = 'Open Telegram and share your own contact. Waiting for verification…';
                pollUntil = Date.now() + 120000;
                window.clearTimeout(pollTimeout);
                pollTimeout = window.setTimeout(poll, 1500);
            });
            updateForm();
            queuePhoneAvailability();
            if (!smsMode) refreshStatus();
            if (smsMode && cooldownSeconds > 0) {
                const timer = window.setInterval(() => {
                    cooldownSeconds = Math.max(0, cooldownSeconds - 1);
                    updateForm();
                    if (cooldownSeconds === 0) window.clearInterval(timer);
                }, 1000);
            }
        });
    </script>
@endif
@endsection

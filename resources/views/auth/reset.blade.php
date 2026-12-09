@extends('layouts.app')
@section('content')
<div class="page-shell max-w-lg">
    <div class="card space-y-4 p-8">
        <h1 class="text-2xl font-extrabold">Reset password with {{ $smsOtpEnabled ? 'SMS' : 'Telegram' }} OTP</h1>
        <p class="text-sm text-ink/60">Request a six-digit code for your registered mobile number, then enter the code and your new password below. Codes expire after 15 minutes. Only the newest code works.</p>
        @if ($smsOtpEnabled)
            @unless ($smsOtpReady)
                <p class="text-sm text-rose-600">SMS password recovery is not configured right now. Please contact support.</p>
            @endunless
        @elseif ($telegramBotUsername)
            <p class="text-sm text-ink/60">Not receiving codes? <a class="font-semibold text-brand" href="https://t.me/{{ $telegramBotUsername }}" target="_blank" rel="noopener">Open our Telegram bot and press Start</a>. Your Telegram numeric ID must also be linked to your account; contact support if it is not linked.</p>
        @endif
        <form class="space-y-4 border-b border-ink/10 pb-6" method="POST" action="{{ route('password.email') }}">
            @csrf
            <div><label class="label" for="reset-send-phone">Registered mobile number</label><input id="reset-send-phone" class="field" type="tel" name="phone" autocomplete="tel" value="{{ old('phone', $phone) }}" placeholder="09XXXXXXXX" required></div>
            <button class="btn btn-primary w-full" type="submit" @disabled($smsOtpEnabled && ! $smsOtpReady)>
                {{ session('password_reset_phone') ? 'Resend '.($smsOtpEnabled ? 'SMS' : 'Telegram').' code' : 'Send '.($smsOtpEnabled ? 'SMS' : 'Telegram').' code' }}
            </button>
            <p class="text-xs text-ink/60">Wait one minute between requests. A new code replaces the previous code.</p>
        </form>
        <h2 class="text-lg font-bold">Enter your code and new password</h2>
        <form class="space-y-4" method="POST" action="{{ route('password.update') }}">
            @csrf
            <div><label class="label" for="reset-phone">Mobile number receiving the code</label><input id="reset-phone" class="field" type="tel" name="phone" autocomplete="tel" value="{{ old('phone', $phone) }}" required></div>
            <div><label class="label" for="reset-code">{{ $smsOtpEnabled ? 'SMS' : 'Telegram' }} reset code</label><input id="reset-code" class="field" name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" minlength="6" maxlength="6" required></div>
            <div><label class="label" for="reset-password">New password</label><input id="reset-password" class="field" type="password" name="password" autocomplete="new-password" minlength="4" required></div>
            <div><label class="label" for="reset-confirmation">Confirm password</label><input id="reset-confirmation" class="field" type="password" name="password_confirmation" autocomplete="new-password" minlength="4" required></div>
            <button class="btn btn-primary w-full" type="submit">Update password</button>
        </form>
        <a class="text-sm font-semibold text-brand" href="{{ route('login') }}">Back to login</a>
    </div>
</div>
@endsection
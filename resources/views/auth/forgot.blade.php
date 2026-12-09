@extends('layouts.app')
@section('content')
<div class="page-shell max-w-lg">
    <div class="card space-y-4 p-8">
        <h1 class="text-2xl font-extrabold">Reset password</h1>
        @if ($smsOtpEnabled)
            <p class="text-sm text-ink/60">Enter the mobile number registered to your account. We will send a six-digit password reset code by SMS.</p>
            @unless ($smsOtpReady)
                <p class="text-sm text-rose-600">SMS password recovery is not configured right now. Please contact support.</p>
            @endunless
        @else
            <p class="text-sm text-ink/60">Enter the Ethiopian mobile number registered on your account. We will send a six-digit reset code to your linked Telegram account.</p>
            @if ($telegramBotUsername)
                <p class="text-sm text-ink/60">First, <a class="font-semibold text-brand" href="https://t.me/{{ $telegramBotUsername }}" target="_blank" rel="noopener">open our Telegram bot and press Start</a>. Your Telegram numeric ID must be linked to your account; contact support if it is not linked.</p>
            @endif
        @endif
        <form class="space-y-4" method="POST" action="{{ route('password.email') }}">
            @csrf
            <div><label class="label" for="forgot-phone">Mobile number</label><input id="forgot-phone" class="field" name="phone" type="tel" autocomplete="tel" value="{{ old('phone') }}" placeholder="09XXXXXXXX" required></div>
            <button class="btn btn-primary w-full" type="submit" @disabled($smsOtpEnabled && ! $smsOtpReady)>
                Send {{ $smsOtpEnabled ? 'SMS' : 'Telegram' }} code
            </button>
        </form>
        <a class="text-sm font-semibold text-brand" href="{{ route('login') }}">Back to login</a>
    </div>
</div>
@endsection

@extends('layouts.admin')
@section('content')
<div class="mx-auto max-w-3xl space-y-6">
    <div>
        <h1 class="font-display text-4xl">Login and phone verification</h1>
        <p class="mt-2 text-sm text-stone-600">
            Configure Telegram sign-in, SMS phone verification, sticky chat button, and linked accounts.
            Domain must match the bot’s authorized domain in <span class="font-semibold">@BotFather</span>.
        </p>
    </div>

    <form class="card space-y-5 p-5" method="POST" action="{{ route('admin.telegram.update') }}">
        @csrf @method('PUT')

        <div class="rounded-2xl border border-accent/40 bg-accent/10 p-4 space-y-3">
            <h2 class="font-semibold text-ink">SMS phone verification</h2>
            <label class="flex gap-2 text-sm">
                <input type="checkbox" name="sms_otp_enabled" value="1" @checked($smsOtpEnabled)>
                Use SMS OTP for registration, password resets, and phone changes
            </label>
            <p class="text-xs text-ink/60">
                When enabled, people enter their mobile number manually and receive a six-digit code by SMS.
                New accounts remain unverified until the code is confirmed. Telegram phone verification is replaced for these flows.
            </p>
            <div>
                <label class="label" for="sms-api-key">SMSEthiopia API key</label>
                <input id="sms-api-key" class="field" type="password" name="sms_api_key" value=""
                    autocomplete="new-password" placeholder="{{ $smsApiKeyConfigured ? 'Saved securely — leave blank to keep it' : 'Enter API key' }}">
                <p class="mt-1 text-xs text-ink/55">
                    {{ $smsApiKeyConfigured ? 'An API key is saved encrypted. It is never shown here.' : 'No API key is saved.' }}
                    Get a new key from your SMSEthiopia dashboard.
                </p>
            </div>
            <p class="rounded-xl bg-white/80 px-3 py-2 text-xs text-ink/60">
                API endpoint: <code class="font-mono">https://smsethiopia.com/api/sms/send</code>.
                Keep the API key private; requests use the provider’s KEY header.
            </p>
        </div>

        <div class="rounded-2xl border border-brand/20 bg-brand-soft/40 p-4 space-y-3">
            <h2 class="font-semibold text-ink">Login &amp; registration</h2>
            <label class="flex gap-2 text-sm">
                <input type="checkbox" name="telegram_login_widget" value="1" @checked($loginWidget)>
                Enable Telegram Login Widget on login / register
            </label>
            <label class="flex gap-2 text-sm">
                <input type="checkbox" name="telegram_phone_auth" value="1" @checked($phoneAuth)>
                Allow “Register with Telegram phone number” checkbox
            </label>
            <div>
                <label class="label">Bot username (without @)</label>
                <input class="field" name="telegram_bot_username" value="{{ old('telegram_bot_username', $botUsername) }}" placeholder="YourBot" autocomplete="off">
                <p class="mt-1 text-xs text-ink/50">Create a bot with @BotFather, then set domain to this site for the Login Widget.</p>
            </div>
            <div class="rounded-xl bg-white/80 px-3 py-2 text-xs text-ink/60">
                Bot token: <span class="font-semibold">{{ $botTokenSet ? 'configured in server environment' : 'not configured' }}</span>.
                Set <code>TELEGRAM_BOT_TOKEN</code> in the cPanel environment file. Never enter the token on this page.
                For Telegram OTP delivery, users must link their Telegram ID and allow the bot to message them (or start a chat with the bot).
            </div>
            <p class="rounded-xl bg-white/80 px-3 py-2 text-xs text-ink/60">
                Auth callback URL:
                <code class="font-mono text-[11px]">{{ $loginUrl }}</code>
            </p>
        </div>

        <div class="space-y-3 rounded-2xl border border-line p-4">
            <h2 class="font-semibold text-ink">Sticky chat button</h2>
            <label class="flex gap-2 text-sm">
                <input type="checkbox" name="telegram_widget_enabled" value="1" @checked($widgetEnabled)>
                Show sticky “Chat on Telegram” button on the public site
            </label>
            <div>
                <label class="label">Telegram chat URL</label>
                <input class="field" name="telegram_widget_url" value="{{ old('telegram_widget_url', $widgetUrl) }}" placeholder="https://t.me/…">
            </div>
            <div>
                <label class="label">Button label</label>
                <input class="field" name="telegram_widget_label" value="{{ old('telegram_widget_label', $widgetLabel) }}">
            </div>
        </div>

        <div class="space-y-3 rounded-2xl border border-line p-4">
            <h2 class="font-semibold text-ink">Link account manually</h2>
            <p class="text-xs text-ink/55">Participants must already have a phone account. Link their Telegram numeric ID so the Login Widget can sign them in.</p>
            <div class="grid gap-3 sm:grid-cols-3">
                <div>
                    <label class="label">User ID</label>
                    <input class="field" name="link_user_id" type="number" min="1" placeholder="42">
                </div>
                <div>
                    <label class="label">Telegram ID</label>
                    <input class="field" name="link_telegram_id" placeholder="123456789">
                </div>
                <div>
                    <label class="label">Username (optional)</label>
                    <input class="field" name="link_telegram_username" placeholder="alice">
                </div>
            </div>
        </div>

        <button class="btn btn-primary" type="submit">Save Telegram settings</button>
    </form>

    <div class="card space-y-3 p-5">
        <h2 class="font-semibold">Linked Telegram accounts</h2>
        @forelse ($linkedUsers as $user)
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-line px-4 py-3 text-sm">
                <div>
                    <p class="font-semibold text-ink">{{ $user->name }} · {{ $user->phone }}</p>
                    <p class="text-xs text-ink/50">
                        TG {{ $user->telegram_id }}
                        @if ($user->telegram_username) · @{{ $user->telegram_username }} @endif
                        · {{ $user->status }}
                    </p>
                </div>
                <form method="POST" action="{{ route('admin.telegram.update') }}" onsubmit="return confirm('Unlink Telegram from this user?')">
                    @csrf @method('PUT')
                    <input type="hidden" name="unlink_user_id" value="{{ $user->id }}">
                    <input type="hidden" name="telegram_bot_username" value="{{ $botUsername }}">
                    <input type="hidden" name="telegram_widget_url" value="{{ $widgetUrl }}">
                    <input type="hidden" name="telegram_widget_label" value="{{ $widgetLabel }}">
                    @if ($loginWidget)<input type="hidden" name="telegram_login_widget" value="1">@endif
                    @if ($phoneAuth)<input type="hidden" name="telegram_phone_auth" value="1">@endif
                    @if ($smsOtpEnabled)<input type="hidden" name="sms_otp_enabled" value="1">@endif
                    @if ($widgetEnabled)<input type="hidden" name="telegram_widget_enabled" value="1">@endif
                    <button class="btn btn-ghost text-rose-700" type="submit">Unlink</button>
                </form>
            </div>
        @empty
            <p class="text-sm text-ink/55">No users linked to Telegram yet.</p>
        @endforelse
    </div>
</div>
@endsection

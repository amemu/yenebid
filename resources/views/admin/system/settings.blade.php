@extends('layouts.admin')
@section('content')
<div class="mx-auto max-w-3xl space-y-6">
    <div>
        <h1 class="font-display text-4xl">Settings</h1>
        <p class="mt-2 text-sm text-stone-600">Timezone {{ $timezone }}. Mailer {{ $mailer }}. Chapa secret {{ $chapaConfigured ? 'is set' : 'is not set' }}. StarPay secret {{ $starpayConfigured ? 'is set' : 'is not set' }}{{ $starpayWebhookConfigured ? ' (webhook ready)' : '' }}. Payment secrets are never stored in this form.</p>
        <p class="mt-2 text-sm"><a class="font-semibold text-brand" href="{{ route('admin.telegram') }}">Manage Telegram login →</a></p>
    </div>
    <form class="card space-y-4 p-5" method="POST" action="{{ route('admin.settings.update') }}">
        @csrf @method('PUT')
        @foreach ($settings as $setting)
            <div>
                <label class="label">{{ $setting->label }}</label>
                @if ($setting->type === 'bool')
                    <label class="flex gap-2 text-sm"><input type="checkbox" name="settings[{{ $setting->key }}]" value="1" @checked($setting->value === '1')> Enabled</label>
                @else
                    <textarea class="field" name="settings[{{ $setting->key }}]" rows="2">{{ $setting->value }}</textarea>
                @endif
            </div>
        @endforeach
        <button class="btn btn-primary" type="submit">Save settings</button>
    </form>
    <div class="card flex flex-wrap items-center justify-between gap-3 p-5">
        <div>
            <h2 class="font-semibold">Payment methods</h2>
            <p class="mt-1 text-sm text-ink/55">{{ $methods->where('enabled', true)->count() }} active · {{ $methods->count() }} total</p>
        </div>
        <a class="btn btn-primary" href="{{ route('admin.payment-methods.index') }}">Manage methods</a>
    </div>
</div>
@endsection

@extends('layouts.admin')
@section('content')
@php $editing = $method->exists; @endphp
<div class="mx-auto max-w-2xl">
    <a class="text-sm font-semibold text-brand" href="{{ route('admin.payment-methods.index') }}">← Payment methods</a>
    <h1 class="section-title mt-3">{{ $editing ? 'Edit payment method' : 'Create payment method' }}</h1>

    <form class="card mt-6 space-y-4 p-6" method="POST" action="{{ $editing ? route('admin.payment-methods.update', $method) : route('admin.payment-methods.store') }}">
        @csrf
        @if ($editing) @method('PUT') @endif

        <div>
            <label class="label">Name</label>
            <input class="field" name="name" value="{{ old('name', $method->name) }}" required>
        </div>
        <div>
            <label class="label">Code</label>
            <input class="field" name="code" value="{{ old('code', $method->code) }}" required @disabled($editing && $method->transactions()->exists())>
            @if ($editing && $method->transactions()->exists())
                <input type="hidden" name="code" value="{{ $method->code }}">
                <p class="mt-1 text-xs text-ink/50">Code is locked because deposits already use this method.</p>
            @else
                <p class="mt-1 text-xs text-ink/50">Unique slug used in checkout forms, e.g. telebirr or cbe-transfer.</p>
            @endif
        </div>
        <div>
            <label class="label">Driver</label>
            <select class="field" name="driver" required>
                @foreach ($drivers as $value => $label)
                    <option value="{{ $value }}" @selected(old('driver', $method->driver) === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label class="label">Fee percent</label>
                <input class="field" name="fee_percent" value="{{ old('fee_percent', $method->fee_percent) }}" required>
            </div>
            <div>
                <label class="label">Fee flat (ETB)</label>
                <input class="field" name="fee_flat" value="{{ old('fee_flat', $method->fee_flat) }}" required>
            </div>
        </div>
        <div>
            <label class="label">Instructions</label>
            <textarea class="field min-h-28" name="instructions">{{ old('instructions', $method->instructions) }}</textarea>
        </div>
        @if (old('driver', $method->driver) === 'starpay' || $method->driver === 'starpay')
            <div class="rounded-2xl border border-line bg-paper px-4 py-3 text-sm text-ink/65">
                StarPay uses the Direct API. Configure credentials and wallet settings below, then enable this method.
                Participants choose Telebirr, CBE Birr, or another supported wallet when funding their wallet.
            </div>
        @endif
        @if (old('driver', $method->driver) === 'arifpay' || $method->driver === 'arifpay')
            <div class="rounded-2xl border border-line bg-paper px-4 py-3 text-sm text-ink/65">
                ArifPay sends a direct payment prompt to the selected wallet. Save the API key below, then enable this method.
                Deposits remain pending until ArifPay confirms the exact payment amount.
            </div>
        @endif
        <label class="flex items-center gap-2 text-sm font-semibold">
            <input type="checkbox" name="enabled" value="1" @checked(old('enabled', $method->enabled))>
            Active (approved for participant deposits)
        </label>
        <div class="flex flex-wrap gap-3">
            <button class="btn btn-primary" type="submit">{{ $editing ? 'Save changes' : 'Create method' }}</button>
            <a class="btn btn-ghost" href="{{ route('admin.payment-methods.index') }}">Cancel</a>
        </div>
    </form>
    @if ($editing && ($method->driver === 'starpay' || old('driver') === 'starpay'))
        <div class="mt-6">
            @include('admin.finance.partials.starpay-settings')
        </div>
    @endif
    @if ($editing && ($method->driver === 'arifpay' || old('driver') === 'arifpay'))
        @include('admin.finance.partials.arifpay-settings')
    @endif
</div>
@endsection

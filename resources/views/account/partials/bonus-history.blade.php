@forelse ($bonusTransactions as $bonus)
    @php
        $expired = $bonus->expires_at && $bonus->expires_at->lte(now('UTC'));
        $remaining = $bonus->status === 'credited' && ! $expired ? $bonus->amount_remaining : '0.00';
        $status = $bonus->status === 'credited' && $expired ? 'expired' : $bonus->status;
    @endphp
    <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-paper px-4 py-3" data-bonus-history-id="{{ $bonus->id }}">
        <div>
            <p class="font-semibold">{{ $bonus->program?->localized('title') ?? 'Bonus' }}</p>
            <p class="text-xs text-ink/50">Credited {{ $bonus->credited_at?->timezone(config('app.timezone'))->format('d M Y H:i') }} · {{ ucfirst($status) }}</p>
            @if ($bonus->expires_at)
                <p class="mt-1 text-xs text-ink/50">Expires {{ $bonus->expires_at->timezone(config('app.timezone'))->format('d M Y H:i') }}</p>
            @endif
        </div>
        <div class="text-right text-sm">
            <p class="font-bold text-brand">{{ money($remaining) }} remaining for bidding</p>
            <p class="mt-1 text-xs text-ink/55">{{ money($bonus->amount) }} originally credited · {{ money($bonus->amount_used) }} used</p>
            @if ((float) $bonus->amount_expired > 0)
                <p class="mt-1 text-xs text-ink/55">{{ money($bonus->amount_expired) }} expired</p>
            @endif
            @if ((float) $bonus->amount_reversed > 0)
                <p class="mt-1 text-xs text-ink/55">{{ money($bonus->amount_reversed) }} reversed</p>
            @endif
        </div>
    </div>
@empty
    <p class="rounded-2xl bg-paper p-4 text-sm text-ink/55">No bonus balance history yet.</p>
@endforelse

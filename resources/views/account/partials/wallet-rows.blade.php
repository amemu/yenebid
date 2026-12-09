@foreach ($transactions as $transaction)
    @php
        $label = match ($transaction->type) {
            'deposit' => 'Deposit',
            'bid_fee' => 'Legacy sealed-bid wallet charge',
            'winning_payment' => 'Winning payment',
            'promotional_credit' => 'Bonus credit',
            'bonus_expiry' => 'Bonus expired',
            'bonus_reversal' => 'Bonus reversed',
            default => str_replace('_', ' ', $transaction->type),
        };
    @endphp
    <tr>
        <td>{{ $transaction->reference }}<span class="block text-xs text-ink/45">{{ $transaction->description }}</span>@if ((float) $transaction->bonus_amount > 0 && ! in_array($transaction->type, ['promotional_credit', 'bonus_expiry', 'bonus_reversal'], true))<span class="block text-xs font-semibold text-brand">{{ money($transaction->bonus_amount) }} bonus used</span>@endif</td>
        <td class="capitalize">{{ $label }}</td>
        <td class="font-semibold {{ $transaction->direction === 'credit' ? 'text-emerald-700' : 'text-ink' }}">{{ $transaction->direction === 'credit' ? '+' : '−' }}{{ money($transaction->amount) }}</td>
        <td>{{ money($transaction->combined_balance_after ?? $transaction->balance_after) }}</td>
        <td>{{ $transaction->created_at->timezone(config('app.timezone'))->format('d M Y H:i') }}</td>
    </tr>
@endforeach

<table class="data-table min-w-[1050px]">
    <thead>
        <tr>
            @if ($canDeleteDirectPayments)<th class="w-10">Delete</th>@endif
            <th>Date</th><th>Customer</th><th>Auction</th><th>Sealed bid</th>
            <th>Entry fee</th><th>Payment</th><th>Bid result</th><th>Reference</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($payments as $payment)
            @php
                $payload = $payment->payload ?? [];
                $refundReview = ! empty($payload['refund_required']);
                $delivered = $payment->status === 'succeeded' && filled($payload['bid_reference']) && ! $refundReview;
                $deletable = $payment->status === 'failed' || $delivered;
            @endphp
            <tr class="hover:bg-brand-soft/30">
                @if ($canDeleteDirectPayments)
                    <td>
                        <input type="checkbox" name="ids[]" value="{{ $payment->id }}" data-direct-payment-row
                            @disabled(! $deletable)
                            @if (! $deletable) title="Pending, disputed and refund-review records cannot be permanently deleted." @endif
                            aria-label="Select payment {{ $payment->reference }} for permanent deletion">
                    </td>
                @endif
                <td>{{ $payment->created_at?->format('d M Y H:i') ?? '—' }}</td>
                <td>
                    <span class="font-semibold">{{ $payment->user?->name ?? 'Account unavailable' }}</span>
                    <span class="mt-1 block text-xs text-ink/50">{{ $payment->user?->phone ?? '—' }}</span>
                </td>
                <td>
                    <span class="font-semibold">{{ $payload['auction_reference'] ?? '—' }}</span>
                    <span class="mt-1 block max-w-48 truncate text-xs text-ink/50">{{ $payload['auction_title'] ?? $payload['auction_slug'] ?? '—' }}</span>
                </td>
                <td>{{ $payload['bid_amount'] ?? '—' }} ETB</td>
                <td>{{ money($payment->amount) }} <span class="block text-xs text-ink/45">Charged {{ money($payment->charged_amount) }}</span></td>
                <td>
                    <span class="font-semibold">{{ $payment->method?->name ?? ($payload['purpose'] ?? 'Direct payment') }}</span>
                    <span class="mt-1 block text-xs text-ink/50">{{ $payment->provider_reference ?? $payment->reference }}</span>
                </td>
                <td>
                    @if ($refundReview)
                        <span class="badge badge-warning">Refund review</span>
                        <span class="mt-1 block max-w-52 text-xs text-rose-700">{{ $payload['bid_error'] ?? 'Payment confirmed; bid not recorded.' }}</span>
                    @elseif ($delivered)
                        <span class="badge badge-ok">Bid delivered</span>
                        <span class="mt-1 block text-xs text-ink/50">{{ $payload['bid_reference'] }}</span>
                    @elseif (in_array($payment->status, ['failed', 'discrepancy'], true))
                        <span class="badge badge-danger">Failed / discrepancy</span>
                    @elseif (in_array($payment->status, ['pending', 'pending_review'], true))
                        <span class="badge badge-muted">Pending</span>
                    @else
                        <span class="badge badge-muted">{{ ucfirst(str_replace('_', ' ', $payment->status)) }}</span>
                    @endif
                </td>
                <td class="font-mono text-xs">{{ $payment->reference }}</td>
            </tr>
        @empty
            <tr><td colspan="{{ $canDeleteDirectPayments ? 9 : 8 }}" class="py-8 text-center text-ink/50">No direct-payment transactions match these filters.</td></tr>
        @endforelse
    </tbody>
</table>

@extends('layouts.admin')
@section('content')
<div class="mx-auto max-w-6xl space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <p class="kicker">Promotions</p>
            <h1 class="section-title">Coupon codes</h1>
            <p class="mt-2 text-sm text-ink/55">Discounts apply only to auction participation fees. Each code can have its own date range, auction scope, and participant use limit.</p>
        </div>
        <a class="btn btn-primary" href="{{ route('admin.coupons.create') }}">Create coupon</a>
    </div>

    <div class="card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full min-w-[760px] text-left text-sm">
                <thead class="bg-paper text-xs uppercase tracking-wide text-ink/55">
                    <tr>
                        <th class="px-5 py-3">Code</th>
                        <th class="px-5 py-3">Discount</th>
                        <th class="px-5 py-3">Validity</th>
                        <th class="px-5 py-3">Scope</th>
                        <th class="px-5 py-3">Per participant</th>
                        <th class="px-5 py-3">Redeemed</th>
                        <th class="px-5 py-3">Status</th>
                        <th class="px-5 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    @forelse ($coupons as $coupon)
                        <tr>
                            <td class="px-5 py-4 font-bold tracking-wide">{{ $coupon->code }}</td>
                            <td class="px-5 py-4">{{ number_format((float) $coupon->discount_percent, 2) }}% off fee</td>
                            <td class="px-5 py-4 text-xs text-ink/60">
                                {{ $coupon->starts_at?->format('M j, Y H:i') ?? 'Any start' }}<br>
                                to {{ $coupon->ends_at?->format('M j, Y H:i') ?? 'No expiry' }}
                            </td>
                            <td class="px-5 py-4 text-xs">
                                @if ($coupon->all_auctions)
                                    All auctions
                                @else
                                    {{ $coupon->auctions->count() }} selected
                                @endif
                            </td>
                            <td class="px-5 py-4">{{ $coupon->max_uses_per_user ?? 'Unlimited' }}</td>
                            <td class="px-5 py-4">{{ number_format($coupon->redeemed_count) }}</td>
                            <td class="px-5 py-4">
                                <span class="badge {{ $coupon->active ? 'badge-ok' : 'badge-muted' }}">{{ $coupon->active ? 'Active' : 'Disabled' }}</span>
                            </td>
                            <td class="px-5 py-4 text-right">
                                <a class="btn btn-soft btn-sm" href="{{ route('admin.coupons.edit', $coupon) }}">Edit</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="px-5 py-10 text-center text-ink/55">No coupon codes yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($coupons->hasPages())
            <div class="border-t border-line p-4">{{ $coupons->links() }}</div>
        @endif
    </div>
</div>
@endsection

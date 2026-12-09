@if ($publicCouponPromotions->isNotEmpty())
    @php
        $featuredCoupon = $publicCouponPromotions->first();
        $featuredCouponPercent = rtrim(rtrim(number_format((float) $featuredCoupon->discount_percent, 2, '.', ''), '0'), '.');
    @endphp
    <a
        class="coupon-desktop-ticket hidden sm:flex"
        href="{{ route('auctions.index', ['status' => 'live']) }}"
        aria-label="Coupon: {{ $featuredCouponPercent }} percent off. Use code {{ $featuredCoupon->code }}. Browse live auctions."
    >
        <span class="coupon-desktop-ticket__offer">Coupon: <strong>{{ $featuredCouponPercent }}% OFF</strong></span>
        <span class="coupon-desktop-ticket__code">{{ $featuredCoupon->code }}</span>
    </a>
@endif

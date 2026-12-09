@if ($publicCouponPromotions->isNotEmpty() || $publicBonusPrograms->isNotEmpty())
    <div class="coupon-mobile-shell sm:hidden" data-coupon-mobile-shell>
        <button
            class="coupon-pull-tab"
            type="button"
            data-coupon-toggle
            aria-controls="coupon-bonus-drawer"
            aria-expanded="false"
            data-open-label="{{ $publicCouponPromotions->isNotEmpty() ? 'Open coupon and bonus offers' : 'Open bonus offers' }}"
            data-close-label="{{ $publicCouponPromotions->isNotEmpty() ? 'Close coupon and bonus offers' : 'Close bonus offers' }}"
            aria-label="{{ $publicCouponPromotions->isNotEmpty() ? 'Open coupon and bonus offers' : 'Open bonus offers' }}"
        >
            <svg class="coupon-pull-tab__gift" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                <path d="M20 12v9H4v-9"></path>
                <path d="M2.5 7.5h19v4.5h-19z"></path>
                <path d="M12 7.5v13.5"></path>
                <path d="M12 7.5H8.25a2.25 2.25 0 1 1 2.25-2.25C10.5 6.5 12 7.5 12 7.5Z"></path>
                <path d="M12 7.5h3.75A2.25 2.25 0 1 0 13.5 5.25C13.5 6.5 12 7.5 12 7.5Z"></path>
            </svg>
            <span>Surprise Drop</span>
            <svg class="coupon-pull-tab__chevron" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                <path d="m6 9 6 6 6-6"></path>
            </svg>
        </button>

        <section
            id="coupon-bonus-drawer"
            class="coupon-mobile-drawer"
            data-coupon-drawer
            aria-label="{{ $publicCouponPromotions->isNotEmpty() ? 'Coupon and bonus offers' : 'Bonus offers' }}"
            aria-hidden="true"
            inert
        >
            <div class="coupon-mobile-drawer__glow" aria-hidden="true"></div>
            <div class="coupon-mobile-drawer__content">
                @if ($publicCouponPromotions->isNotEmpty())
                    <section class="coupon-mobile-drawer__coupon" aria-label="Public coupon offers">
                        <p class="coupon-mobile-drawer__eyebrow">Coupon Code</p>
                        <div class="coupon-offer-list">
                            @foreach ($publicCouponPromotions as $couponPromotion)
                                @php($couponPromotionPercent = rtrim(rtrim(number_format((float) $couponPromotion->discount_percent, 2, '.', ''), '0'), '.'))
                                <div class="coupon-offer">
                                    <p class="coupon-offer__discount">{{ $couponPromotionPercent }}% <span>OFF</span></p>
                                    <a class="coupon-offer__code" href="{{ route('auctions.index', ['status' => 'live']) }}" aria-label="Use coupon {{ $couponPromotion->code }} on live auctions">
                                        {{ $couponPromotion->code }}
                                        <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                            <path d="M7 17 17 7M8 7h9v9"></path>
                                        </svg>
                                    </a>
                                </div>
                                <a class="coupon-offer__cta" href="{{ route('auctions.index', ['status' => 'live']) }}">
                                    Use it on live auctions <span aria-hidden="true">→</span>
                                </a>
                            @endforeach
                        </div>
                    </section>
                @endif

                <section class="coupon-mobile-drawer__bonuses" aria-label="Active bonus offers">
                    <hr class="coupon-mobile-drawer__divider" aria-hidden="true">
                    <div class="coupon-mobile-drawer__section-heading">
                        <div>
                            <h3>Bonus offers</h3>
                        </div>
                    </div>

                    @if ($publicBonusPrograms->isNotEmpty())
                        <div class="coupon-bonus-cards">
                            @foreach ($publicBonusPrograms as $bonusProgram)
                                <article class="coupon-bonus-card">
                                    <h4>{{ $bonusProgram->localized('title') }}</h4>

                                    @if ($bonusProgram->type === 'deposit' && is_array($bonusProgram->deposit_tiers) && $bonusProgram->deposit_tiers !== [])
                                        <div class="coupon-bonus-card__amount">
                                            <p class="coupon-bonus-card__value">Tiered rates</p>
                                            <ul class="coupon-bonus-card__tiers">
                                                @foreach (array_slice($bonusProgram->deposit_tiers, 0, 3) as $depositTier)
                                                    <li>
                                                        <span>
                                                            {{ number_format((float) $depositTier['minimum'], 2) }}–{{ filled($depositTier['maximum'] ?? null) ? number_format((float) $depositTier['maximum'], 2) : 'and up' }} ETB
                                                        </span>
                                                        <strong>{{ number_format((float) $depositTier['percentage'], 2) }}%</strong>
                                                    </li>
                                                @endforeach
                                            </ul>
                                        </div>
                                    @elseif ($bonusProgram->type === 'deposit' && $bonusProgram->deposit_percentage !== null)
                                        <div class="coupon-bonus-card__amount">
                                            <p class="coupon-bonus-card__value">{{ number_format((float) $bonusProgram->deposit_percentage, 2) }}%</p>
                                            <p class="coupon-bonus-card__unit">of deposit</p>
                                        </div>
                                    @elseif ($bonusProgram->type === 'deposit')
                                        <div class="coupon-bonus-card__amount">
                                            <p class="coupon-bonus-card__value">{{ number_format((float) $bonusProgram->amount, 2) }}</p>
                                            <p class="coupon-bonus-card__unit">ETB</p>
                                        </div>
                                    @else
                                        <div class="coupon-bonus-card__amount">
                                            <p class="coupon-bonus-card__value">{{ number_format((float) $bonusProgram->amount, 2) }}</p>
                                            <p class="coupon-bonus-card__unit">ETB</p>
                                        </div>
                                    @endif

                                </article>
                            @endforeach
                        </div>
                    @else
                        <p class="coupon-bonus-empty">No bonus campaigns are active right now.</p>
                    @endif
                </section>

                <footer class="coupon-mobile-drawer__footer">
                    <a href="{{ route('bonuses.index') }}">View all bonuses <span aria-hidden="true">→</span></a>
                    <button
                        class="coupon-drawer-swipe-up"
                        type="button"
                        data-coupon-swipe-up
                        aria-label="Swipe up or tap to close offers"
                        title="Swipe up or tap to close offers"
                    >
                        <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                            <path d="m18 15-6-6-6 6"></path>
                        </svg>
                        <span class="sr-only">Swipe up or tap to close offers</span>
                    </button>
                </footer>
            </div>
        </section>

        <button
            class="coupon-slide-up"
            type="button"
            data-coupon-slide-up
            aria-controls="coupon-bonus-drawer"
            aria-hidden="true"
            aria-label="Close offers"
            tabindex="-1"
            inert
        >
            <span>Slide up</span>
            <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                <path d="m18 15-6-6-6 6"></path>
            </svg>
        </button>
    </div>
@endif

@extends('layouts.app')
@section('content')
@php
    $am = app()->getLocale() === 'am';
    $auctionWallet = auth()->check()
        ? (auth()->user()->wallet ?? app(\App\Services\WalletService::class)->provision(auth()->user()))
        : null;
    $walletBalance = $auctionWallet
        ? (string) \Brick\Math\BigDecimal::of((string) $auctionWallet->available_balance)->plus((string) $auctionWallet->bonus_balance)->toScale(2)
        : '0.00';
    $isOpen = $auction->isOpenForBids();
    $myAcceptedBids = ($myBids ?? collect())->where('status', 'accepted')->values();
    $myAcceptedBid = $myAcceptedBids->first();
    $hasBid = $myAcceptedBids->isNotEmpty();
    $itemHandedOver = $auction->delivery && in_array($auction->delivery->status, ['delivered', 'collected'], true);
    $receivingNoteAvailable = $auction->delivery
        && in_array($auction->delivery->status, ['pending', 'preparing', 'ready', 'shipped'], true);
    $allowsMultipleBids = $auction->bids_per_user === 'multiple';
    $isParticipant = (bool) ($participation && $participation->status === 'active') || $hasBid;
    $entryFee = (float) $auction->participation_fee;
    $extraBidFee = 0.0;
    $minSealed = (float) $auction->min_bid;
    // The wallet only needs to cover the participation fee; the winning amount is paid at handover.
    $neededToBid = $entryFee;
    $bidInputMax = (float) $auction->max_bid;
    $canAfford = auth()->check() && (float) $walletBalance >= $neededToBid;
    $canAttemptBid = auth()->check() && auth()->user()->isEligible() && $isOpen && ($allowsMultipleBids || ! $hasBid);
    $canBidWithWallet = $canAttemptBid && $canAfford;
    $canBid = $canBidWithWallet;
    $returnPath = '/auctions/'.$auction->slug.'#participate';
@endphp
<div class="page-shell md:pb-10">
    <div class="mb-6 flex flex-wrap items-center gap-3">
        <a href="{{ route('auctions.index') }}" class="text-sm font-semibold text-brand hover:underline">← All auctions</a>
        <span class="text-ink/25">/</span>
        <span class="text-sm text-ink/50">{{ $auction->category->name }}</span>
    </div>

    <div class="grid items-start gap-8 xl:grid-cols-[1.15fr_0.85fr]">
        <div class="space-y-6">
            <section class="card -mx-4 overflow-hidden rounded-none border-0 sm:mx-0 sm:rounded-[1.75rem] sm:border">
                <div class="relative">
                    <img src="{{ $auction->imageUrl() }}" alt="{{ $auction->title }}" class="h-auto w-full bg-paper sm:aspect-[16/10] sm:object-cover">
                    <div class="absolute inset-x-0 bottom-0 bg-gradient-to-t from-ink/80 via-ink/35 to-transparent p-4 pt-14 sm:p-5 sm:pt-20">
                        <div class="flex flex-wrap items-end justify-between gap-3">
                            <div>
                                <p class="hidden text-xs font-bold tracking-[0.18em] text-accent uppercase sm:block">{{ $auction->category->name }} · {{ ucfirst($auction->condition) }}</p>
                                <h1 class="mt-2 font-display text-[1.3rem] font-extrabold tracking-tight text-white sm:text-3xl md:text-4xl">{{ $auction->title }}</h1>
                            </div>
                            <div class="hidden sm:block">
                                @include('partials.status', ['status' => $auction->publicStatus()])
                            </div>
                        </div>
                    </div>
                </div>
                @if ($auction->images->count() > 1)
                    <div class="grid grid-cols-4 gap-2 p-3">
                        @foreach ($auction->images as $image)
                            <img src="{{ $image->disk === 'public' && str_starts_with($image->path, 'images/') ? asset($image->path) : Storage::disk($image->disk)->url($image->path) }}" alt="" class="h-20 w-full rounded-xl object-cover">
                        @endforeach
                    </div>
                @endif
            </section>

            @php
                $conditionLabel = match ($auction->condition) {
                    'used' => 'Used',
                    'refurbished' => 'Refurbished',
                    default => 'New',
                };
            @endphp
            <div class="grid w-full grid-cols-2 gap-1.5">
                <div class="flex min-w-0 flex-col items-center justify-center gap-0.5 rounded-xl border border-line bg-white px-2 py-1 text-center shadow-sm">
                    <span class="text-[9px] font-semibold text-ink/55">{{ $am ? 'ጨረታዎች' : 'Bids' }}</span>
                    <span class="text-[11px] font-extrabold text-ink">{{ number_format((int) $auction->submitted_bids_count) }} {{ (int) $auction->submitted_bids_count === 1 ? ($am ? 'ጨረታ' : 'Bid') : ($am ? 'ጨረታዎች' : 'Bids') }}</span>
                </div>
                <div class="flex min-w-0 flex-col items-center justify-center gap-0.5 rounded-xl border border-line bg-white px-2 py-1 text-center shadow-sm">
                    <span class="text-[9px] font-semibold text-ink/55">Item ID</span>
                    <span class="inline-flex max-w-full items-center gap-1">
                        <span class="truncate font-mono text-[11px] font-extrabold text-ink">{{ $auction->reference }}</span>
                        <button
                            type="button"
                            class="shrink-0 rounded-md p-0.5 text-brand hover:bg-brand-soft"
                            aria-label="Copy item ID"
                            title="Copy item ID"
                            onclick="navigator.clipboard.writeText(@js($auction->reference))"
                        >
                            <svg class="h-3 w-3" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="8" y="8" width="12" height="12" rx="2"/><path d="M16 8V5a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h3"/></svg>
                        </button>
                    </span>
                </div>
                <div class="flex min-w-0 flex-col items-center justify-center gap-0.5 rounded-xl border border-line bg-white px-2 py-1 text-center shadow-sm">
                    <span class="text-[9px] font-semibold text-ink/55">{{ $am ? 'ሁኔታ' : 'Condition' }}</span>
                    <span class="break-words text-[11px] font-extrabold text-ink">{{ $conditionLabel }}</span>
                </div>
                <div class="flex min-w-0 flex-col items-center justify-center gap-0.5 rounded-xl border border-line bg-white px-2 py-1 text-center shadow-sm">
                    <span class="text-[9px] font-semibold text-ink/55">{{ $am ? 'የመግቢያ ክፍያ' : 'Participation fee' }}</span>
                    <span class="text-[11px] font-extrabold text-ink">{{ money($auction->participation_fee) }}</span>
                </div>
            </div>
            <section class="card p-5">
                <h2 class="text-lg font-bold">{{ $am ? 'ስለዚህ ዕቃ' : 'About this item' }}</h2>
                <div class="mt-3 whitespace-pre-line text-sm leading-6 text-ink/75">{{ $auction->description }}</div>
            </section>
            @if ($publishedResult && $publishedResult->winner && ! $itemHandedOver)
                <!--<section class="overflow-hidden rounded-[1.5rem] bg-gradient-to-br from-[#2a1b4d] via-brand to-[#5b45a0] p-5 text-white shadow-[0_24px_60px_-28px_rgba(62,45,105,0.75)]">-->
                <!--    <div class="flex flex-wrap items-center justify-between gap-3">-->
                <!--        <div>-->
                <!--            <p class="text-sm font-semibold text-indigo-100">Lowest unique bid winner</p>-->
                <!--            <h2 class="mt-1 font-display text-2xl font-extrabold tracking-tight">{{ $publishedResult->winner?->name ?: '—' }}</h2>-->
                <!--            <p class="mt-1 font-mono text-sm text-indigo-100">{{ $publishedResult->winner?->phone ?: '—' }}</p>-->
                <!--        </div>-->
                <!--        <div class="rounded-2xl bg-white/10 px-4 py-3">-->
                <!--            <p class="text-xs font-semibold text-indigo-100">Winning amount</p>-->
                <!--            <p class="mt-1 text-2xl font-extrabold text-accent">{{ money($publishedResult->winning_amount) }}</p>-->
                <!--        </div>-->
                <!--    </div>-->
                <!--    <div class="mt-4 grid gap-2 border-t border-white/15 pt-3 text-xs sm:grid-cols-2">-->
                <!--        <p><span class="text-indigo-100">Item ID:</span> <span class="font-mono font-bold">{{ $auction->reference }}</span></p>-->
                <!--        <p><span class="text-indigo-100">Winning Bid ID:</span> <span class="font-mono font-bold">{{ $publishedResult->winningBid?->reference ?: '—' }}</span></p>-->
                <!--    </div>-->
                <!--    <p class="mt-3 text-xs text-indigo-100">Pay the winning amount to the administrator at pickup; it is not deducted from your wallet.</p>-->
                <!--</section>-->
            @endif
            @if ($publishedResult && $publishedResult->winner_user_id === auth()->id() && $receivingNoteAvailable)
                <div class="card flex flex-col gap-3 p-5 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h2 class="font-bold">Item Receiving Note</h2>
                        <p class="mt-1 text-sm text-ink/55">Bring this winner’s note when collecting the item. Pay the winning bid amount to the administrator at pickup; it is not taken from your wallet.</p>
                    </div>
                    <a class="btn btn-primary shrink-0" href="{{ route('my.winnings.receiving-note', $publishedResult) }}">Download Item Receiving Note PDF</a>
                </div>
            @endif
            @if ($publishedResult)
                @php
                    $iAmWinner = auth()->check() && (int) $publishedResult->winner_user_id === (int) auth()->id();
                @endphp
                <section class="card overflow-hidden">
                    @if ($publishedResult->winner)
                        <div class="bg-brand px-5 py-6 text-white md:px-6">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="inline-flex rounded-full bg-white/15 px-3 py-1 text-[11px] font-bold tracking-[0.16em] text-accent uppercase">Published result</span>
                                @include('partials.status', ['status' => 'completed'])
                                @if ($iAmWinner)
                                    <span class="inline-flex rounded-full bg-accent px-3 py-1 text-[11px] font-bold tracking-wide text-ink uppercase">You won</span>
                                @endif
                            </div>
                            <p class="mt-3 text-sm text-indigo-100">The published result and item identifiers are listed below.</p>
                        </div>
                        <div class="grid gap-px bg-line sm:grid-cols-2">
                            <div class="bg-white px-5 py-4">
                                <p class="text-xs font-semibold text-ink/45">Item ID</p>
                                <p class="mt-1 font-mono text-sm font-bold text-ink">{{ $auction->reference }}</p>
                            </div>
                            <div class="bg-white px-5 py-4">
                                <p class="text-xs font-semibold text-ink/45">Winning Bid ID</p>
                                <p class="mt-1 font-mono text-sm font-bold text-ink">{{ $publishedResult->winningBid?->reference ?: '—' }}</p>
                            </div>
                        </div>

                        <div
                            class="border-t border-line"
                            x-data="bidSummaryModal(@js($bidSummary))"
                        >
                            <button
                                type="button"
                                class="flex w-full items-center justify-between px-5 py-4 text-left hover:bg-brand-soft/40"
                                @click="open = true"
                            >
                                <span>
                                    <span class="block text-sm font-bold text-ink">See bid summary</span>
                                    <span class="mt-0.5 block text-xs text-ink/50">{{ $bidSummary->count() }} participants · names and phones are masked</span>
                                </span>
                                <span class="rounded-full bg-brand-soft px-3 py-1 text-xs font-bold text-brand">Open</span>
                            </button>

                            <div
                                class="fixed inset-0 z-[90] flex items-end justify-center bg-ink/50 p-4 sm:items-center"
                                x-show="open"
                                x-cloak
                                @keydown.escape.window="open = false"
                            >
                                <div class="absolute inset-0" @click="open = false"></div>
                                <div class="relative flex max-h-[85vh] w-full max-w-2xl flex-col overflow-hidden rounded-[1.5rem] border border-line bg-white shadow-2xl" @click.stop>
                                    <div class="border-b border-line px-5 py-4">
                                        <div class="flex flex-wrap items-start justify-between gap-3">
                                            <div>
                                                <p class="text-xs font-semibold tracking-wide text-ink/50 uppercase">Completed auction</p>
                                                <h3 class="mt-1 text-lg font-bold">Bid summary</h3>
                                                <p class="mt-1 text-sm text-ink/55">All accepted bids · {{ $bidSummary->count() }} participants</p>
                                            </div>
                                            <button type="button" class="btn btn-ghost" @click="open = false">Close</button>
                                        </div>
                                        <div class="mt-4">
                                            <label class="label mb-1">Sort</label>
                                            <select class="field w-full sm:w-auto" x-model="sort">
                                                <option value="amount_asc">Amount · low to high</option>
                                                <option value="amount_desc">Amount · high to low</option>
                                                <option value="unique">Unique first</option>
                                                <option value="winner">Winner first</option>
                                                <option value="newest">Newest bid</option>
                                                <option value="oldest">Oldest bid</option>
                                                <option value="alpha">Participant A–Z</option>
                                            </select>
                                        </div>
                                    </div>
                                    <div class="overflow-y-auto">
                                        <table class="w-full text-left text-sm">
                                            <thead class="sticky top-0 bg-paper">
                                                <tr>
                                                    <th class="px-5 py-3 font-semibold text-ink/50">Amount</th>
                                                    <th class="px-3 py-3 font-semibold text-ink/50">Times</th>
                                                    <th class="px-3 py-3 font-semibold text-ink/50">Unique</th>
                                                    <th class="px-5 py-3 font-semibold text-ink/50">Participant</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <template x-for="row in sortedRows" :key="row.bid_id">
                                                    <tr class="border-t border-line" :class="row.is_winning && 'bg-brand-soft/50'">
                                                        <td class="px-5 py-3 font-semibold text-ink" x-text="formatMoney(row.amount)"></td>
                                                        <td class="px-3 py-3" x-text="row.frequency"></td>
                                                        <td class="px-3 py-3">
                                                            <span
                                                                class="inline-flex rounded-full px-2 py-0.5 text-xs font-bold"
                                                                :class="row.is_unique ? 'bg-[#ecfdf8] text-mint' : 'bg-paper text-ink/45'"
                                                                x-text="row.is_unique ? 'Yes' : 'No'"
                                                            ></span>
                                                        </td>
                                                        <td class="px-5 py-3">
                                                            <p class="font-semibold" :class="row.is_winning ? 'text-brand' : 'text-ink'" x-text="row.name"></p>
                                                            <p class="font-mono text-xs text-ink/50" x-show="row.phone" x-text="row.phone"></p>
                                                            <p class="mt-0.5 text-[11px] font-bold tracking-wide text-mint uppercase" x-show="row.is_winning">Winner</p>
                                                            <p class="mt-0.5 font-mono text-[10px] text-ink/35" x-text="row.bid_id"></p>
                                                        </td>
                                                    </tr>
                                                </template>
                                            </tbody>
                                        </table>
                                        <p class="px-5 py-6 text-sm text-ink/50" x-show="!sortedRows.length">No accepted bids were published for this auction.</p>
                                    </div>
                                </div>
                            </div>
                        </div>

                        @if ($iAmWinner && ($auction->pickup_location || $auction->pickup_instructions))
                            <div class="border-t border-line px-5 py-5 md:px-6">
                                <div class="rounded-2xl border border-ink/15 bg-paper px-4 py-4">
                                    <p class="text-xs font-bold tracking-wide text-ink/50 uppercase">Pickup place</p>
                                    @if ($auction->pickup_location)
                                        <p class="mt-2 text-lg font-extrabold text-ink">{{ $auction->pickup_location }}</p>
                                    @endif
                                    @if ($auction->pickup_instructions)
                                        <p class="mt-1 text-sm text-ink/60">{{ $auction->pickup_instructions }}</p>
                                    @endif
                                </div>
                            </div>
                        @endif
                    @else
                        <div class="p-6">
                            <div class="flex flex-wrap items-center gap-2">
                                <h2 class="font-bold text-ink">Published result</h2>
                                @include('partials.status', ['status' => 'completed'])
                            </div>
                            <p class="mt-2 text-sm text-ink/60">No unique bid was found for this auction.</p>
                        </div>
                    @endif
                </section>
            @endif
            @if (auth()->check() && ($myBids ?? collect())->isNotEmpty())
                <section class="card p-5">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <h2 class="text-lg font-bold">My submitted bids</h2>
                            <p class="mt-1 text-xs text-ink/50">Only you can see your sealed bid amounts.</p>
                        </div>
                        <span class="rounded-full bg-brand-soft px-3 py-1 text-xs font-bold text-brand">{{ $myBids->count() }} bid(s)</span>
                    </div>
                    <ul class="mt-4 divide-y divide-line">
                        @foreach ($myBids as $myBid)
                            <li class="flex flex-wrap items-center justify-between gap-3 py-3 first:pt-0 last:pb-0">
                                <div>
                                    <p class="font-mono text-lg font-extrabold text-brand">{{ money($myBid->amount) }}</p>
                                    <p class="text-xs text-ink/50">{{ $myBid->reference }} · {{ $myBid->submitted_at?->timezone(config('app.timezone'))->format('d M Y H:i') }}</p>
                                </div>
                                <span class="rounded-full border border-line px-3 py-1 text-xs font-semibold capitalize">{{ $myBid->status }}</span>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif
            <section class="card overflow-hidden" x-data="{ rulesOpen: false }">
                <button
                    class="flex w-full items-center justify-between gap-4 p-5 text-left transition hover:bg-brand-soft/30"
                    type="button"
                    aria-controls="auction-rules-{{ $auction->id }}"
                    :aria-expanded="rulesOpen.toString()"
                    @click="rulesOpen = !rulesOpen"
                >
                    <span>
                        <span class="block text-lg font-bold">{{ $am ? 'አሸናፊውን የሚወስኑ ደንቦች' : 'Rules that decide the winner' }}</span>
                        <span class="mt-1 block text-sm text-ink/55">Open to review how the lowest unique bid wins.</span>
                    </span>
                    <svg class="h-5 w-5 shrink-0 text-brand transition-transform duration-200" :class="rulesOpen && 'rotate-180'" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
                </button>
                <div
                    id="auction-rules-{{ $auction->id }}"
                    class="border-t border-line px-5 pb-5 pt-4"
                    x-show="rulesOpen"
                    x-cloak
                    x-transition:enter="transition duration-200 ease-out"
                    x-transition:enter-start="-translate-y-2 opacity-0"
                    x-transition:enter-end="translate-y-0 opacity-100"
                    x-transition:leave="transition duration-150 ease-in"
                    x-transition:leave-start="translate-y-0 opacity-100"
                    x-transition:leave-end="-translate-y-2 opacity-0"
                >
                    <ul class="list-disc space-y-2 pl-5 text-sm leading-6 text-ink/70">
                        @foreach ($auction->generatedRules() as $rule)
                            <li>{{ $rule }}</li>
                        @endforeach
                    </ul>
                </div>
            </section>
        </div>

        <aside class="space-y-4 xl:sticky xl:top-24" id="participate">
            @if ($isOpen)
            <section
                class="relative hidden overflow-hidden rounded-[2rem] bg-gradient-to-br from-[#2a1b4d] via-brand to-[#5b45a0] p-5 text-white shadow-[0_30px_80px_-40px_rgba(62,45,105,0.9)] md:block"
                x-data="countdown('{{ $auction->closes_at->toIso8601String() }}')"
            >
                <div class="pointer-events-none absolute -right-10 -top-10 h-40 w-40 rounded-full bg-accent/20 blur-2xl"></div>
                <div class="pointer-events-none absolute -bottom-16 left-8 h-40 w-40 rounded-full bg-white/10 blur-2xl"></div>

                <div class="relative flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <p class="text-[11px] font-bold tracking-[0.2em] text-accent uppercase">Closes in</p>
                        <p class="mt-1 text-sm text-indigo-100">{{ $auction->closes_at->timezone(config('app.timezone'))->format('d M Y, H:i') }} EAT</p>
                    </div>
                    <span class="rounded-full bg-white/10 px-3 py-1 text-xs font-bold tracking-wide uppercase" x-text="expired ? 'Closed' : 'Live clock'"></span>
                </div>

                <div class="relative mt-5 grid grid-cols-4 gap-2">
                    <div class="rounded-2xl bg-white/10 px-2 py-3 text-center ring-1 ring-white/15 backdrop-blur">
                        <p class="font-mono text-3xl font-extrabold tabular-nums tracking-tight text-accent md:text-4xl" x-text="days">00</p>
                        <p class="mt-1 text-[10px] font-bold tracking-[0.16em] text-indigo-100 uppercase">Days</p>
                    </div>
                    <div class="rounded-2xl bg-white/10 px-2 py-3 text-center ring-1 ring-white/15 backdrop-blur">
                        <p class="font-mono text-3xl font-extrabold tabular-nums tracking-tight text-white md:text-4xl" x-text="hours">00</p>
                        <p class="mt-1 text-[10px] font-bold tracking-[0.16em] text-indigo-100 uppercase">Hours</p>
                    </div>
                    <div class="rounded-2xl bg-white/10 px-2 py-3 text-center ring-1 ring-white/15 backdrop-blur">
                        <p class="font-mono text-3xl font-extrabold tabular-nums tracking-tight text-white md:text-4xl" x-text="minutes">00</p>
                        <p class="mt-1 text-[10px] font-bold tracking-[0.16em] text-indigo-100 uppercase">Mins</p>
                    </div>
                    <div class="rounded-2xl bg-accent/20 px-2 py-3 text-center ring-1 ring-accent/40 backdrop-blur">
                        <p class="font-mono text-3xl font-extrabold tabular-nums tracking-tight text-accent md:text-4xl" x-text="seconds">00</p>
                        <p class="mt-1 text-[10px] font-bold tracking-[0.16em] text-indigo-100 uppercase">Secs</p>
                    </div>
                </div>

            </section>
            @else
                <section class="card border-line bg-paper p-5 md:block">
                    <p class="text-[11px] font-bold tracking-[0.2em] text-ink/50 uppercase">{{ $am ? 'የተዘጋበት ቀን' : 'Closed date' }}</p>
                    <p class="mt-2 font-display text-2xl font-extrabold text-ink">{{ $auction->closes_at->timezone(config('app.timezone'))->format('d M Y, H:i') }} EAT</p>
                </section>
            @endif

            @guest
                <div id="place-bid" class="card hidden space-y-4 border-brand/20 p-6 md:block">
                    <p class="text-[11px] font-bold tracking-[0.18em] text-brand uppercase">{{ $am ? 'የታሸገ ጨረታ ያቅርቡ' : 'Place sealed bid' }}</p>
                    <h2 class="font-display text-2xl font-extrabold">{{ $am ? 'ጨረታ ለማቅረብ ዝግጁ ነዎት?' : 'Ready to bid?' }}</h2>
                    <p class="text-sm text-ink/60">{{ $am ? 'ይመዝገቡ እና የመግቢያ ክፍያውን ብቻ ይክፈሉ። ከ' : 'Register and pay only the entry fee. Submit a sealed bid between ' }}{{ money($auction->min_bid) }} {{ $am ? 'እና' : 'and' }} {{ money($auction->max_bid) }}{{ $am ? '። ካሸነፉ የጨረታ መጠኑን በዕቃ ርክክብ ጊዜ ይከፍላሉ።' : '. If you win, pay that amount when the item is handed over.' }}</p>
                    <a class="btn btn-primary w-full py-3.5 text-base" href="{{ route('register') }}" data-mobile-auth-continue="bid">{{ $am ? 'ለመጨረታ ይመዝገቡ' : 'Register to bid' }}</a>
                    <a class="btn btn-ghost w-full" href="{{ route('login') }}" data-mobile-auth-continue="bid">{{ $am ? 'ግባ' : 'Login' }}</a>
                </div>
                @if ($isOpen)
                    <a
                        class="auction-mobile-bar fixed inset-x-0 bottom-0 z-[95] flex items-center justify-between gap-3 rounded-t-[1.25rem] bg-gradient-to-r from-[#1a1230] via-[#3e2d69] to-[#251640] px-4 py-3 text-white shadow-[0_-14px_38px_-18px_rgba(31,22,53,0.75)] md:hidden"
                        href="{{ route('login') }}"
                        data-mobile-auth-continue="bid"
                        x-data="countdown('{{ $auction->closes_at->toIso8601String() }}')"
                        x-show="!expired"
                        x-cloak
                    >
                        <span class="min-w-0 text-left">
                            <span class="block text-[9px] font-extrabold uppercase tracking-[0.16em] text-accent">{{ $am ? 'ይዘጋል በ' : 'Closes in' }}</span>
                            <span class="block truncate font-mono text-base font-extrabold text-white" x-text="label"></span>
                        </span>
                        <span class="shrink-0 rounded-full bg-accent px-4 py-2.5 text-sm font-extrabold text-ink">{{ $am ? 'ለጨረታ ግባ' : 'Login to bid' }}</span>
                    </a>
                @endif
            @else
                @if ($eligibility = auth()->user()->eligibilityErrors())
                    <div class="rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-950">
                        @foreach ($eligibility as $error)<p>{{ $error }}</p>@endforeach
                        @if (!auth()->user()->phone_verified_at)
                            <a class="mt-2 inline-block font-semibold" href="{{ route('profile') }}#phone">Verify phone</a>
                        @endif
                    </div>
                @endif

                @if ($canAttemptBid)
                    <div x-data="{ bidSheetOpen: false, sheetTouchStart: 0 }" class="contents">
                    <button
                        type="button"
                        class="auction-mobile-bar fixed inset-x-0 bottom-0 z-[95] flex items-center justify-between gap-3 rounded-t-[1.25rem] bg-gradient-to-r from-[#1a1230] via-[#3e2d69] to-[#251640] px-4 py-3 text-white shadow-[0_-14px_38px_-18px_rgba(31,22,53,0.75)] md:hidden"
                        @click="bidSheetOpen = true"
                        aria-controls="auction-bid-sheet"
                        :aria-expanded="bidSheetOpen.toString()"
                        x-data="countdown('{{ $auction->closes_at->toIso8601String() }}')"
                        x-show="!expired"
                        x-cloak
                    >
                        <span class="min-w-0 text-left">
                            <span class="block text-[9px] font-extrabold uppercase tracking-[0.16em] text-accent">{{ $am ? 'ይዘጋል በ' : 'Closes in' }}</span>
                            <span class="block truncate font-mono text-base font-extrabold text-white" x-text="label"></span>
                        </span>
                        <span class="flex shrink-0 items-center gap-2 rounded-full bg-accent px-4 py-2.5 text-sm font-extrabold text-ink">
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path d="m6 14 6-6 6 6"/></svg>
                            {{ $am ? 'ጨረታ አቅርብ' : 'Place bid' }}
                        </span>
                    </button>
                    <div
                        class="fixed inset-0 z-[95] bg-ink/55 md:hidden"
                        x-show="bidSheetOpen"
                        x-transition.opacity
                        @click="bidSheetOpen = false"
                        @keydown.escape.window="bidSheetOpen = false"
                        x-cloak
                        aria-hidden="true"
                    ></div>
                    <div
                        id="auction-bid-sheet"
                        class="card auction-bid-sheet space-y-4 border border-line bg-white p-4 shadow-[0_24px_60px_-30px_rgba(62,45,105,0.55)] sm:space-y-5 sm:p-6"
                        :class="{ 'auction-bid-sheet--open': bidSheetOpen }"
                        @touchstart.passive="sheetTouchStart = $event.touches[0].clientY"
                        @touchend.passive="if (sheetTouchStart > 0 && $event.changedTouches[0].clientY - sheetTouchStart > 90 && $el.scrollTop <= 0) bidSheetOpen = false; sheetTouchStart = 0"
                        x-data="directPayBid({
                            directPayUrl: @js(route('auctions.bids.direct-pay', $auction)),
                            institutionsUrl: @js(route('wallet.starpay.institutions', [], false)),
                            arifpayWalletsUrl: @js(route('wallet.arifpay.wallets', [], false)),
                            methods: @js($directPaymentMethods->map(fn ($method) => ['code' => $method->code, 'name' => $method->name, 'driver' => $method->driver, 'fee_percent' => (string) $method->fee_percent, 'fee_flat' => (string) $method->fee_flat])->values()),
                            walletLogos: @js(['TELEBIRR_USSD' => asset('images/wallets/arifpay-telebirr.webp'), 'CBE' => asset('images/wallets/arifpay-cbe-birr.webp'), 'MPESA' => asset('images/wallets/arifpay-mpesa.webp'), 'BOA' => asset('images/wallets/arifpay-bank-of-abyssinia.webp'), 'AWASH_WALLET' => asset('images/wallets/arifpay-awash-wallet.webp')]),
                            couponQuoteUrl: @js(route('auctions.coupons.quote', $auction)),
                            csrf: @js(csrf_token()),
                            phone: @js(auth()->user()->phone),
                            walletBalance: @js((float) $walletBalance),
                            entryFee: @js((float) $entryFee),
                            extraFee: @js((float) $extraBidFee),
                            feePercent: @js((float) ($starPayMethod?->fee_percent ?? 0)),
                            feeFlat: @js((float) ($starPayMethod?->fee_flat ?? 0)),
                        })"
                    >
                        <div class="md:hidden">
                            <div class="relative mb-2 flex h-8 items-center justify-center">
                                <span class="h-1.5 w-12 rounded-full bg-ink/20" aria-hidden="true"></span>
                                <button type="button" class="absolute right-0 inline-flex h-8 w-8 items-center justify-center rounded-full bg-paper text-ink/60 hover:bg-brand-soft hover:text-brand" @click="bidSheetOpen = false" aria-label="Close bidding sheet">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"/></svg>
                                </button>
                            </div>
                        </div>
                        <div class="hidden md:block">
                            <p class="text-[11px] font-bold tracking-[0.18em] text-brand uppercase">{{ $am ? 'እርምጃ' : 'Action' }}</p>
                            <h2 class="mt-1 font-display text-2xl font-extrabold text-ink">{{ $am ? 'የታሸገ ጨረታ ያቅርቡ' : ($hasBid && $allowsMultipleBids ? 'Place another sealed bid' : 'Place sealed bid') }}</h2>
                        </div>
                        <form class="space-y-4 sm:space-y-5" method="POST" action="{{ route('auctions.bids.store', $auction) }}" data-ajax>
                            @csrf
                            <input type="hidden" name="idempotency_key" value="{{ old('idempotency_key', (string) \Illuminate\Support\Str::uuid()) }}">
                            <div>
                                <label class="label text-sm" for="amount">{{ $am ? 'የታሸገ ጨረታ መጠን (ETB)' : 'Sealed bid amount (ETB)' }}</label>
                                <div class="relative">
                                    <span class="pointer-events-none absolute top-1/2 left-4 -translate-y-1/2 text-sm font-bold text-ink/40">ETB</span>
                                    <input
                                        class="field border-2 border-brand/20 bg-white py-2.5 pl-14 text-2xl font-extrabold tracking-tight focus:border-brand focus:ring-brand/20"
                                        id="amount"
                                        name="amount"
                                        data-bid-amount
                                        inputmode="decimal"
                                        required
                                        placeholder="{{ $auction->min_bid }}"
                                        value="{{ old('amount') }}"
                                        min="{{ $auction->min_bid }}"
                                        max="{{ number_format(max($minSealed, $bidInputMax), 2, '.', '') }}"
                                        @input="updateBidAmount($event.target.value)"
                                    >
                                </div>
                            </div>
                            <div class="overflow-hidden rounded-2xl border border-line bg-white" x-data="{ couponOpen: false }">
                                <button
                                    class="flex w-full items-center justify-between gap-3 px-4 py-3.5 text-left transition hover:bg-brand-soft/30"
                                    type="button"
                                    aria-controls="auction-coupon-panel-{{ $auction->id }}"
                                    :aria-expanded="couponOpen.toString()"
                                    @click="couponOpen = !couponOpen"
                                >
                                    <span>
                                        <span class="block text-sm font-bold text-ink">{{ $am ? 'የቅናሽ ኮድ' : 'Coupon code' }}</span>
                                        <span class="mt-0.5 block text-xs text-ink/50">{{ $am ? 'አማራጭ · የመግቢያ ክፍያውን ብቻ ይቀንሳል' : 'Optional · discounts the entry fee only' }}</span>
                                    </span>
                                    <svg class="h-5 w-5 shrink-0 text-brand transition-transform duration-200" :class="couponOpen && 'rotate-180'" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
                                </button>
                                <div
                                    id="auction-coupon-panel-{{ $auction->id }}"
                                    class="border-t border-line px-4 pb-4 pt-3"
                                    x-show="couponOpen"
                                    x-cloak
                                    x-transition:enter="transition duration-200 ease-out"
                                    x-transition:enter-start="-translate-y-2 opacity-0"
                                    x-transition:enter-end="translate-y-0 opacity-100"
                                    x-transition:leave="transition duration-150 ease-in"
                                    x-transition:leave-start="translate-y-0 opacity-100"
                                    x-transition:leave-end="-translate-y-2 opacity-0"
                                >
                                    <div class="flex flex-row gap-2">
                                        <input id="auction-coupon-code" class="field min-w-0 flex-1 uppercase" name="coupon_code" data-coupon-code maxlength="40" autocomplete="off" placeholder="{{ $am ? 'የቅናሽ ኮድ ያስገቡ' : 'Enter coupon code' }}" @input="couponCode = $event.target.value; clearCouponQuote()">
                                        <button class="btn btn-soft shrink-0 whitespace-nowrap px-3" type="button" @click="applyCoupon()" :disabled="couponApplying || !couponCode.trim()" x-text="couponApplying ? '{{ $am ? 'በመፈተሽ ላይ…' : 'Checking…' }}' : '{{ $am ? 'ተግብር' : 'Apply' }}'">{{ $am ? 'ተግብር' : 'Apply' }}</button>
                                    </div>
                                    <p x-show="couponError" x-text="couponError" class="mt-2 text-xs font-semibold text-rose-700" role="alert"></p>
                                    <div x-show="activeCouponQuote" class="mt-3 space-y-1 rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-xs">
                                        <p class="font-semibold text-emerald-900">{{ $am ? 'የመግቢያ ክፍያ፡' : 'Participation fee:' }} <span class="font-normal line-through text-emerald-900/55" x-text="`ETB ${Number(activeCouponQuote?.participation_fee || 0).toFixed(2)}`"></span> <span x-text="`ETB ${Number(activeCouponQuote?.charged_fee || 0).toFixed(2)}`"></span> <span class="text-emerald-800/75">({{ $am ? 'ከቅናሽ በኋላ' : 'after discount' }})</span></p>
                                    </div>
                                </div>
                            </div>
                            <p class="hidden rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-semibold text-rose-700" data-bid-message role="alert" aria-live="assertive"></p>
                            <div class="grid gap-2">
                                <button class="btn btn-primary w-full py-3 text-sm shadow-lg shadow-brand/20 disabled:cursor-not-allowed disabled:opacity-50" type="submit" data-bid-submit x-show="walletBalance >= feeTotal" x-cloak :disabled="!walletCanPay">
                                    <span data-bid-label>{{ $am ? 'ከዋሌት ቀንስ እና ጨረታ አቅርብ' : 'Deduct Wallet & Place Bid' }}</span>
                                    <span data-bid-spinner class="hidden items-center gap-2">
                                        <svg class="h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"/></svg>
                                        Processing…
                                    </span>
                                </button>
                                <button class="btn btn-soft w-full py-3 text-sm" type="button" @click="$dispatch('wallet-deposit-open')" x-show="walletBalance < feeTotal" x-cloak>
                                    {{ $am ? 'ወደ ዋሌት ገንዘብ ያስገቡ' : 'Deposit On Wallet To Bid' }}
                                </button>
                                @if ($directPaymentMethods->isNotEmpty())
                                    <div class="flex items-center gap-3 py-1 text-[10px] font-bold uppercase tracking-[0.16em] text-ink/40" role="separator" aria-label="{{ $am ? 'ወይም' : 'OR' }}">
                                        <span class="h-px flex-1 bg-line" aria-hidden="true"></span>
                                        <span aria-hidden="true">{{ $am ? 'ወይም' : 'OR' }}</span>
                                        <span class="h-px flex-1 bg-line" aria-hidden="true"></span>
                                    </div>
                                    <button class="btn btn-accent w-full py-3 text-sm" type="button" @click="openModal()" :disabled="submitting">
                                        {{ $am ? 'በቀጥታ ክፈል እና ጨረታ አቅርብ' : 'Direct Pay & Place Bid' }}
                                    </button>
                                @endif
                            </div>
                            <p class="text-center text-[10px] leading-relaxed text-ink/45">{{ $am ? 'የጨረታ መጠኑን የሚከፍሉት ካሸነፉ ብቻ ነው፣ በዕቃ ርክክብ ጊዜ።' : 'Your sealed bid amount is only due if you win, at item handover.' }}</p>
                        </form>

                        <div
                            class="fixed inset-0 z-[120] flex items-end justify-center bg-ink/50 p-4 sm:items-center"
                            x-show="open"
                            x-cloak
                            @keydown.escape.window="close()"
                        >
                            <div class="absolute inset-0" @click="close()"></div>
                            <div class="relative w-full max-w-2xl overflow-hidden rounded-[1.5rem] border border-line bg-white shadow-2xl" @click.stop>
                                <div class="flex items-start justify-between gap-3 border-b border-line px-5 py-4">
                                    <div class="min-w-0">
                                        <p class="text-xs font-semibold tracking-wide text-ink/50 uppercase">Direct Pay</p>
                                        <h3 class="mt-1 text-lg font-bold" x-text="({ wallets: 'Choose wallet', amount: 'Payment details', otp: 'Verify payment', waiting: 'Confirm on phone', pending: 'Payment still pending', success: 'Bid placed', bid_error: 'Payment confirmed', failed: 'Payment failed' })[step] || 'Direct Pay'"></h3>
                                        <p class="mt-1 text-sm text-ink/55" x-show="step === 'wallets'">Choose a supported wallet or bank and approve the USSD payment prompt on your phone.</p>
                                    </div>
                                    <button type="button" class="grid h-9 w-9 shrink-0 place-items-center rounded-full border border-line text-ink/60 transition hover:bg-paper hover:text-ink disabled:cursor-not-allowed disabled:opacity-50" @click="close()" :disabled="submitting" aria-label="Close Direct Pay" title="Close">
                                        <svg class="h-4 w-4" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="m6 6 12 12M18 6 6 18"></path></svg>
                                    </button>
                                </div>
                                <div class="max-h-[min(78dvh,42rem)] space-y-3 overflow-y-auto px-4 py-3 sm:px-5 sm:py-4">
                                    <template x-if="step === 'wallets'">
                                        <div class="grid grid-cols-2 gap-1.5 sm:grid-cols-3 sm:gap-2">
                                            <div class="col-span-full flex gap-2" role="tablist" aria-label="Direct payment provider" x-show="walletProviders.length > 1">
                                                <template x-for="provider in walletProviders" :key="provider.code">
                                                    <button type="button" role="tab" class="btn min-w-0 flex-1 text-xs" :class="activeProvider?.code === provider.code ? 'btn-primary' : 'btn-ghost'" :aria-selected="(activeProvider?.code === provider.code).toString()" :disabled="loading || submitting" @click="switchWalletProvider(provider)" x-text="provider.name"></button>
                                                </template>
                                            </div>
                                            <p class="col-span-full text-sm text-ink/55" x-show="loading">Loading wallets…</p>
                                            <template x-for="wallet in institutions" :key="wallet.swift_code">
                                                <button
                                                    type="button"
                                                    class="flex min-h-24 min-w-0 flex-col items-start justify-between gap-1.5 rounded-xl border border-line px-2 py-1.5 text-left hover:border-brand hover:bg-brand-soft/40 sm:gap-2 sm:px-2.5 sm:py-2"
                                                    @click="payWith(wallet)"
                                                    :disabled="submitting || loading"
                                                >
                                                    <span class="flex min-w-0 items-start gap-1.5">
                                                        <img x-show="wallet.logo" :src="wallet.logo" alt="" class="h-6 w-6 shrink-0 rounded-lg bg-paper object-contain">
                                                        <span class="min-w-0">
                                                            <span class="block line-clamp-2 text-[11px] font-semibold leading-tight text-ink sm:text-xs" x-text="wallet.name"></span>
                                                            <span class="mt-0.5 block truncate text-[9px] text-ink/45" x-text="wallet.swift_code"></span>
                                                            <span class="mt-0.5 block line-clamp-2 text-[9px] leading-tight text-ink/45" x-text="walletSupport(wallet)"></span>
                                                        </span>
                                                    </span>
                                                    <span class="w-full rounded-full bg-brand-soft px-1.5 py-1 text-center text-[9px] font-semibold text-brand" x-text="submitting ? 'Starting…' : 'Choose'"></span>
                                                </button>
                                            </template>
                                            <div x-show="error && !loading" class="col-span-full space-y-2 rounded-2xl border border-rose-200 bg-rose-50 p-4">
                                                <p class="text-sm text-rose-800" x-text="error"></p>
                                                <button type="button" class="btn btn-ghost" @click="loadInstitutions()" :disabled="loading" x-show="!institutions.length">Retry wallet list</button>
                                            </div>
                                        </div>
                                    </template>
                                    <template x-if="step === 'paymentTypes'">
                                        <div class="space-y-3">
                                            <p class="text-sm text-ink/60">Choose a payment method supported by <strong x-text="selectedInstitution?.name"></strong>.</p>
                                            <template x-for="type in paymentOptions(selectedInstitution)" :key="type">
                                                <button type="button" class="flex min-h-14 w-full items-center justify-between gap-3 rounded-2xl border border-line px-4 py-3 text-left hover:border-brand hover:bg-brand-soft/40" @click="choosePaymentType(type)">
                                                    <span>
                                                        <span class="block text-sm font-semibold text-ink" x-text="paymentTypeLabel(type)"></span>
                                                        <span class="mt-0.5 block text-xs text-ink/50" x-text="paymentTypeDescription(type)"></span>
                                                    </span>
                                                    <span class="shrink-0 text-xs font-semibold text-brand">Choose</span>
                                                </button>
                                            </template>
                                            <p class="text-sm text-rose-700" x-show="error" x-text="error"></p>
                                        </div>
                                    </template>
                                    <template x-if="step === 'amount'">
                                        <div class="space-y-3">
                                            <div>
                                                <label class="label" for="direct-entry-fee">Amount to credit (ETB)</label>
                                                <input id="direct-entry-fee" class="field" type="number" step="0.01" :value="directFeeTotal.toFixed(2)" readonly aria-readonly="true">
                                                <p class="mt-1 text-xs text-ink/50">Participation fee paid directly to 5Santim. This payment does not add funds to your wallet.</p>
                                            </div>
                                             <p class="rounded-2xl bg-paper p-4 text-sm text-ink/65">Selected wallet: <strong x-text="selectedInstitution?.name"></strong> · <strong x-text="paymentTypeLabel(selectedPaymentType)"></strong></p>
                                            <label class="label" for="direct-phone">Mobile number for this wallet</label>
                                            <input id="direct-phone" class="field" type="tel" inputmode="tel" autocomplete="tel" x-model="phone" placeholder="+2519…">
                                            <p class="text-sm text-rose-700" x-show="error" x-text="error"></p>
                                        </div>
                                    </template>
                                    <template x-if="step === 'otp'">
                                        <div class="space-y-3">
                                            <p class="text-sm text-ink/65">Enter the payment verification code from your provider. It is sent directly and is not stored. Never enter your wallet PIN.</p>
                                            <label class="label" for="direct-otp">Payment verification code</label>
                                            <input id="direct-otp" class="field" type="text" inputmode="numeric" autocomplete="one-time-code" x-model="otpCode">
                                            <p class="text-sm text-rose-700" x-show="error" x-text="error"></p>
                                        </div>
                                    </template>
                                    <template x-if="step === 'waiting'">
                                        <div class="space-y-3 text-center">
                                            <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-brand-soft text-brand">
                                                <svg class="h-6 w-6 animate-spin" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-opacity="0.25" stroke-width="3"/><path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg>
                                            </div>
                                             <p class="text-sm font-semibold text-ink" x-text="payment?.initiation_type === 'REFERENCE' ? 'Use the StarPay bill reference to complete payment' : (payment?.initiation_type === 'USSD_PUSH' ? 'Approve the USSD prompt on your phone' : (payment?.initiation_type === 'IN_APP_PUSH' ? 'Approve the request in your wallet app' : 'Approve the payment on your phone'))"></p>
                                            <p class="text-sm text-ink/55">
                                                <span x-text="selectedInstitution?.name"></span>
                                                · <span class="font-mono" x-text="payment?.provider_reference"></span>
                                            </p>
                                            <p class="text-sm font-semibold text-ink" x-show="payment?.charged_amount != null">Charged total: <span x-text="formatMoney(payment?.charged_amount)"></span></p>
                                             <p class="text-xs text-ink/55" x-show="payment?.initiation_type === 'REFERENCE'">Give this bill reference to your bank or follow its bill-payment instructions.</p>
                                            <p class="text-xs text-ink/45">{{ $am ? 'የክፍያ ጥያቄው የመግቢያ ክፍያውን ብቻ ይሸፍናል። ክፍያው ከተረጋገጠ በኋላ ጨረታዎ በሰርቨሩ ይመዘገባል።' : 'This payment request covers only the entry fee. The bid is recorded by the server after payment is confirmed.' }}</p>
                                            <p class="text-xs text-ink/50" x-show="pollBusy">Checking payment status…</p>
                                            <p class="text-xs text-rose-700" x-show="pollError" x-text="pollError"></p>
                                        </div>
                                    </template>
                                    <template x-if="step === 'pending'">
                                        <div class="space-y-3 text-center">
                                            <p class="text-lg font-bold text-amber-800">Awaiting provider confirmation</p>
                                            <p class="text-sm text-ink/60">This payment is still pending, not failed. Check again or return later with the payment reference.</p>
                                            <p class="font-mono text-xs text-ink/50" x-text="payment?.reference"></p>
                                            <p class="text-sm text-rose-700" x-show="pollError" x-text="pollError"></p>
                                        </div>
                                    </template>
                                    <template x-if="step === 'bid_error'">
                                        <div class="space-y-3 text-center">
                                            <p class="text-lg font-bold text-amber-800">Payment confirmed; bid needs attention</p>
                                            <p class="text-sm text-ink/60">Your payment succeeded, but the bid could not be confirmed automatically. Contact support with these references before trying to pay again.</p>
                                            <p class="font-mono text-xs text-ink/50" x-text="payment?.reference"></p>
                                            <p class="text-sm text-rose-700" x-text="error"></p>
                                            <p class="font-mono text-xs text-ink/50" x-show="payment?.bid_reference" x-text="payment?.bid_reference"></p>
                                        </div>
                                    </template>
                                    <template x-if="step === 'success'">
                                        <div class="space-y-2 text-center">
                                            <p class="text-lg font-bold text-emerald-700">Payment confirmed</p>
                                            <p class="text-sm text-ink/60">
                                                Sealed bid
                                                <span class="font-mono font-semibold" x-text="payment?.bid_reference || 'accepted'"></span>
                                                was placed.
                                            </p>
                                        </div>
                                    </template>
                                    <template x-if="step === 'failed'">
                                        <div class="space-y-2 text-center">
                                            <p class="text-lg font-bold text-rose-700">Could not complete</p>
                                            <p class="text-sm text-ink/60" x-text="error || 'Payment was not completed.'"></p>
                                        </div>
                                    </template>
                                </div>
                                <div class="border-t border-line px-3 py-3 sm:px-4">
                                    <div class="flex flex-nowrap gap-1.5 sm:gap-2">
                                        <button type="button" class="btn btn-ghost min-w-0 flex-1 px-2 py-2 text-xs sm:px-3" @click="step = paymentOptions(selectedInstitution).length > 1 ? 'paymentTypes' : 'wallets'; error = ''" x-show="step === 'amount'">Back</button>
                                        <button type="button" class="btn btn-ghost min-w-0 flex-1 px-2 py-2 text-xs sm:px-3" @click="step = 'wallets'; selectedInstitution = null; selectedPaymentType = ''; error = ''" x-show="step === 'paymentTypes'">Back</button>
                                        <button type="button" class="btn btn-primary min-w-0 flex-1 px-2 py-2 text-xs sm:px-3" @click="confirmPayment()" :disabled="submitting || !phone.trim()" x-show="step === 'amount'" x-text="submitting ? 'Starting…' : 'Confirm & pay'"></button>
                                        <button type="button" class="btn btn-primary min-w-0 flex-1 px-2 py-2 text-xs sm:px-3" @click="submitOtp()" :disabled="submitting" x-show="step === 'otp'" x-text="submitting ? 'Verifying…' : 'Verify payment'"></button>
                                        <button type="button" class="btn btn-ghost min-w-0 flex-1 px-2 py-2 text-xs sm:px-3" @click="stopProcess()" x-show="step === 'waiting'">Stop process</button>
                                        <button type="button" class="btn btn-ghost min-w-0 flex-1 px-2 py-2 text-xs sm:px-3" @click="checkStatus()" x-show="step === 'pending'">Check status</button>
                                        <button type="button" class="btn btn-ghost min-w-0 flex-1 px-2 py-2 text-xs sm:px-3" @click="beginNewAttempt()" x-show="step === 'failed'">New attempt</button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    </div>
                @elseif (! $isOpen && ! $hasBid)
                    <div class="rounded-2xl border border-line bg-paper p-4 text-sm text-ink/60">Bidding is closed on this auction.</div>
                @endif

                @if ($publishedResult && $publishedResult->winner_user_id === auth()->id() && $auction->delivery && in_array($auction->delivery->status, ['delivered', 'collected'], true))
                    <div class="rounded-[1.5rem] border border-emerald-200 bg-emerald-50 p-5">
                        <p class="text-xs font-bold tracking-[0.14em] text-emerald-800 uppercase">Fulfillment</p>
                        <h2 class="mt-1 font-bold text-emerald-950">Your item has been {{ $auction->delivery->status }}</h2>
                        <p class="mt-2 text-sm text-emerald-900/80">
                            @if ($auction->delivery->method === 'delivery')
                                The prize for {{ $auction->title }} was marked delivered to you.
                            @else
                                The prize for {{ $auction->title }} was marked collected.
                            @endif
                            @if ($auction->pickup_location)
                                Pickup reference: {{ $auction->pickup_location }}.
                            @endif
                        </p>
                    </div>
                @endif

            @endguest
        </aside>
    </div>
</div>

@auth
    @if ($publishedResult && $publishedResult->winner_user_id === auth()->id())
        <div
            x-data="{
                open: false,
                key: 'santim-won-v4-{{ $auction->id }}-{{ $publishedResult->id }}',
                init() {
                    if (!localStorage.getItem(this.key)) {
                        this.open = true;
                    }
                },
                dismiss() {
                    localStorage.setItem(this.key, '1');
                    this.open = false;
                }
            }"
            x-show="open"
            x-cloak
            class="fixed inset-0 z-[90] flex items-end justify-center p-4 sm:items-center"
            @keydown.escape.window="dismiss()"
        >
            <div class="absolute inset-0 bg-ink/55 backdrop-blur-sm" @click="dismiss()"></div>
            <div
                class="relative w-full max-w-md overflow-hidden rounded-[2rem] bg-white shadow-[0_48px_120px_-40px_rgba(31,22,53,0.7)]"
                x-show="open"
                x-transition:enter="transition ease-out duration-300"
                x-transition:enter-start="translate-y-8 opacity-0 sm:scale-95"
                x-transition:enter-end="translate-y-0 opacity-100 sm:scale-100"
                @click.stop
            >
                <div class="h-1.5 w-full bg-gradient-to-r from-accent via-brand to-mint"></div>
                <div class="relative px-6 pb-2 pt-8 text-center">
                    <div class="pointer-events-none absolute -right-8 top-6 h-28 w-28 rounded-full bg-accent/10"></div>
                    <div class="pointer-events-none absolute -left-10 top-20 h-24 w-24 rounded-full bg-brand/10"></div>
                    <div class="relative mx-auto flex h-16 w-16 items-center justify-center rounded-full bg-gradient-to-br from-brand-soft to-white shadow-inner ring-4 ring-brand/10">
                        <svg xmlns="http://www.w3.org/2000/svg" width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" class="text-accent"><path d="M8 21h8"/><path d="M12 17v4"/><path d="M7 4h10v4a5 5 0 0 1-10 0V4Z"/><path d="M17 8a5 5 0 0 0 5-5h-5"/><path d="M7 8a5 5 0 0 1-5-5h5"/></svg>
                    </div>
                    <span class="relative mt-5 inline-flex rounded-full bg-brand px-3.5 py-1 text-[11px] font-bold tracking-[0.2em] text-white uppercase shadow-sm">You won</span>
                    <h2 class="relative mt-3 font-display text-[2.05rem] font-extrabold leading-none text-ink">Congratulations!</h2>
                    <p class="relative mx-auto mt-3 max-w-sm text-[15px] leading-relaxed text-ink/65">
                        Your unique bid of <span class="font-extrabold text-brand">{{ money($publishedResult->winning_amount) }}</span> won {{ $auction->title }}.
                    </p>
                    <div class="relative mt-5 flex flex-wrap justify-center gap-2">
                        <span class="rounded-full border border-line bg-paper px-3 py-1.5 font-mono text-[11px] font-semibold text-ink/70">Item {{ $auction->reference }}</span>
                        <span class="rounded-full border border-line bg-paper px-3 py-1.5 font-mono text-[11px] font-semibold text-ink/70">Bid {{ $myAcceptedBid?->reference }}</span>
                    </div>
                </div>
                <div class="space-y-3 px-6 pb-6 pt-4">
                    @if ($auction->pickup_location || $auction->pickup_instructions)
                        <div class="rounded-[1.25rem] border border-line bg-gradient-to-br from-paper to-white px-4 py-4 text-left shadow-sm">
                            <div class="flex items-start gap-3">
                                <span class="mt-0.5 inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-brand-soft text-brand">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/></svg>
                                </span>
                                <div>
                                    <p class="text-[11px] font-bold tracking-[0.14em] text-ink/45 uppercase">Pickup place</p>
                                    @if ($auction->pickup_location)
                                        <p class="mt-1 text-lg font-extrabold text-ink">{{ $auction->pickup_location }}</p>
                                    @endif
                                    @if ($auction->pickup_instructions)
                                        <p class="mt-1 text-sm text-ink/55">{{ $auction->pickup_instructions }}</p>
                                    @endif
                                </div>
                            </div>
                        </div>
                    @else
                        <p class="rounded-[1.25rem] border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">Pickup details will follow from the administrator.</p>
                    @endif
                    <button type="button" class="btn btn-primary w-full py-3.5 text-base shadow-lg shadow-brand/20" @click="dismiss()">Awesome</button>
                </div>
            </div>
        </div>
    @endif
@endauth

<script>
document.querySelectorAll('form[data-ajax]').forEach((form) => {
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const message = form.querySelector('[data-bid-message]');
        const key = form.querySelector('[name="idempotency_key"]');
        const submit = form.querySelector('[data-bid-submit]');
        const label = form.querySelector('[data-bid-label]');
        const spinner = form.querySelector('[data-bid-spinner]');
        if (submit) {
            submit.disabled = true;
            label?.classList.add('hidden');
            spinner?.classList.remove('hidden');
            spinner?.classList.add('inline-flex');
        }
        try {
            const response = await fetch(form.action, {
                method: 'POST',
                headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
                body: new FormData(form),
            });
            const payload = await response.json().catch(() => ({}));
            if (message) {
                const validationMessage = Object.values(payload.errors || {}).flat().find(Boolean);
                message.textContent = payload.message || validationMessage
                    || (response.ok
                        ? ('Bid ID '+(payload.bid_id || payload.reference || '')+' submitted. Only the entry fee was charged.')
                        : 'Bid could not be submitted.');
                message.className = response.ok
                    ? 'rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-800'
                    : 'rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-semibold text-rose-700';
            }
            if (response.ok) {
                form.reset();
                if (key) key.value = crypto.randomUUID();
                setTimeout(() => window.location.reload(), 700);
                return;
            }
        } catch (error) {
            if (message) {
                message.textContent = 'Network error. Try again.';
                message.className = 'text-sm font-semibold text-rose-700';
            }
        }
        if (submit) {
            submit.disabled = false;
            label?.classList.remove('hidden');
            spinner?.classList.add('hidden');
            spinner?.classList.remove('inline-flex');
        }
    });
});
</script>
@endsection

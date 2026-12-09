@extends('layouts.admin')
@section('content')
<div class="mx-auto max-w-4xl space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <p class="kicker">Promotions</p>
            <h1 class="section-title">{{ $editing ? 'Edit coupon' : 'Create coupon' }}</h1>
            <p class="mt-2 text-sm text-ink/55">The discount applies to the entry fee only. Sealed bid amounts are not charged when submitted and are never discounted.</p>
        </div>
        <a class="btn btn-ghost" href="{{ route('admin.coupons.index') }}">Back to coupons</a>
    </div>

    @if ($errors->any())
        <div class="card border-rose-200 bg-rose-50 p-4 text-sm text-rose-800">
            <ul class="list-disc space-y-1 pl-5">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    <form class="card space-y-6 p-5 md:p-7" method="POST" action="{{ $editing ? route('admin.coupons.update', $coupon) : route('admin.coupons.store') }}">
        @csrf
        @if ($editing) @method('PUT') @endif

        <div class="grid gap-4 md:grid-cols-2">
            <div>
                <label class="label" for="coupon-code">Code</label>
                <input id="coupon-code" class="field uppercase" name="code" value="{{ old('code', $coupon->code) }}" maxlength="40" pattern="[A-Za-z0-9_-]{3,40}" autocomplete="off" required>
                <p class="mt-1 text-xs text-ink/50">Use 3–40 letters, numbers, dashes, or underscores.</p>
            </div>
            <div>
                <label class="label" for="coupon-discount">Fee discount (%)</label>
                <input id="coupon-discount" class="field" name="discount_percent" type="number" min="0.01" max="100" step="0.01" value="{{ old('discount_percent', $coupon->discount_percent) }}" required>
            </div>
        </div>

        <div class="grid gap-4 md:grid-cols-2">
            <div>
                <label class="label" for="coupon-start">Starts</label>
                <input id="coupon-start" class="field" name="starts_at" type="datetime-local" value="{{ old('starts_at', $coupon->starts_at?->format('Y-m-d\TH:i')) }}">
                <p class="mt-1 text-xs text-ink/50">Leave blank to make it available immediately.</p>
            </div>
            <div>
                <label class="label" for="coupon-end">Ends</label>
                <input id="coupon-end" class="field" name="ends_at" type="datetime-local" value="{{ old('ends_at', $coupon->ends_at?->format('Y-m-d\TH:i')) }}">
                <p class="mt-1 text-xs text-ink/50">Leave blank for no expiry.</p>
            </div>
        </div>

        <div class="grid gap-4 md:grid-cols-2">
            <div>
                <label class="label" for="coupon-limit">Uses per participant</label>
                <input id="coupon-limit" class="field" name="max_uses_per_user" type="number" min="1" max="1000000" step="1" value="{{ old('max_uses_per_user', $coupon->max_uses_per_user) }}" placeholder="Unlimited">
                <p class="mt-1 text-xs text-ink/50">Blank means unlimited. Pending Direct Pay attempts count toward the limit for up to 30 minutes.</p>
            </div>
            <div class="space-y-3">
                <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-line bg-white p-3 text-sm font-semibold">
                    <input type="hidden" name="active" value="0">
                    <input class="mt-0.5" type="checkbox" name="active" value="1" @checked(old('active', $coupon->active ?? true))>
                    <span>
                        <span class="block">Coupon is active</span>
                        <span class="mt-1 block text-xs font-normal text-ink/55">Inactive coupons cannot be used or shown publicly.</span>
                    </span>
                </label>
                <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-line bg-white p-3 text-sm font-semibold">
                    <input type="hidden" name="show_on_website" value="0">
                    <input class="mt-0.5" type="checkbox" name="show_on_website" value="1" @checked(old('show_on_website', $coupon->show_on_website ?? false))>
                    <span>
                        <span class="block">Show coupon on website</span>
                        <span class="mt-1 block text-xs font-normal text-ink/55">Only active coupons within their date range are displayed.</span>
                    </span>
                </label>
            </div>
        </div>

        <section class="space-y-4 rounded-2xl border border-line bg-paper/60 p-4">
            <div>
                <h2 class="font-bold">Where can it be used?</h2>
                <p class="mt-1 text-xs text-ink/55">Choose all auctions or limit the coupon to selected auctions.</p>
            </div>
            @php
                $selectedAuctionIds = old('auction_ids', $coupon->exists ? $coupon->auctions->pluck('id')->all() : []);
                $auctionOptions = $auctions->map(fn ($auction) => [
                    'id' => $auction->id,
                    'title' => $auction->title,
                    'reference' => $auction->reference,
                    'status' => $auction->status,
                ])->values();
            @endphp
            <div
                class="space-y-4"
                x-data="{
                    allAuctions: @js((bool) old('all_auctions', $coupon->all_auctions ?? true)),
                    selectedIds: @js(array_values(array_map('strval', $selectedAuctionIds))),
                    auctions: @js($auctionOptions),
                    search: '',
                    statusFilter: 'all',
                    filteredAuctions() {
                        const term = this.search.trim().toLowerCase();
                        return this.auctions.filter((auction) => {
                            const matchesSearch = !term || `${auction.title} ${auction.reference} ${auction.status}`.toLowerCase().includes(term);
                            const matchesStatus = this.statusFilter === 'all' || auction.status === this.statusFilter;
                            return matchesSearch && matchesStatus;
                        });
                    },
                    selectVisible() {
                        this.selectedIds = [...new Set([...this.selectedIds, ...this.filteredAuctions().map((auction) => String(auction.id))])];
                    },
                    clearSelection() {
                        this.selectedIds = [];
                    }
                }"
            >
                <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-line bg-white p-4 text-sm font-semibold">
                    <input type="hidden" name="all_auctions" value="0">
                    <input type="checkbox" name="all_auctions" value="1" x-model="allAuctions" @checked(old('all_auctions', $coupon->all_auctions ?? true)) class="mt-0.5">
                    <span>
                        <span class="block">Apply to all auctions</span>
                        <span class="mt-1 block text-xs font-normal text-ink/55">The coupon can be used on every auction, including future auctions.</span>
                    </span>
                </label>

                <div x-show="!allAuctions" x-cloak class="space-y-3 rounded-xl border border-line bg-white p-4">
                    <div class="flex flex-wrap items-end justify-between gap-3">
                        <div>
                            <label class="label" for="coupon-auction-search">Selected auctions</label>
                            <p class="text-xs text-ink/55"><span x-text="selectedIds.length"></span> selected. Live and paused auctions are included.</p>
                        </div>
                        <div class="flex gap-2">
                            <button class="btn btn-soft btn-sm" type="button" @click="selectVisible()">Select shown</button>
                            <button class="btn btn-ghost btn-sm" type="button" @click="clearSelection()">Clear selection</button>
                        </div>
                    </div>
                    <input id="coupon-auction-search" class="field" type="search" x-model="search" placeholder="Search auctions by name or reference" autocomplete="off">
                    <div class="flex flex-wrap gap-2" role="group" aria-label="Filter auctions by status">
                        <button type="button" class="rounded-full border px-3 py-2 text-xs font-semibold" :class="statusFilter === 'all' ? 'border-brand bg-brand text-white' : 'border-line bg-white text-ink/70'" @click="statusFilter = 'all'">All auctions</button>
                        <button type="button" class="rounded-full border px-3 py-2 text-xs font-semibold" :class="statusFilter === 'live' ? 'border-brand bg-brand text-white' : 'border-line bg-white text-ink/70'" @click="statusFilter = 'live'">Live</button>
                        <button type="button" class="rounded-full border px-3 py-2 text-xs font-semibold" :class="statusFilter === 'paused' ? 'border-brand bg-brand text-white' : 'border-line bg-white text-ink/70'" @click="statusFilter = 'paused'">Paused</button>
                    </div>
                    <div class="max-h-80 space-y-2 overflow-y-auto rounded-lg border border-line bg-paper/40 p-2">
                        <template x-for="auction in filteredAuctions()" :key="auction.id">
                            <label class="flex cursor-pointer items-start gap-3 rounded-lg border border-line bg-white p-3 hover:border-brand/40">
                                <input type="checkbox" name="auction_ids[]" :value="String(auction.id)" x-model="selectedIds" class="mt-0.5">
                                <span class="min-w-0 flex-1">
                                    <span class="block font-semibold text-ink" x-text="auction.title"></span>
                                    <span class="mt-1 flex flex-wrap items-center gap-2 text-xs text-ink/55">
                                        <span x-text="auction.reference"></span>
                                        <span class="rounded-full bg-paper px-2 py-0.5 capitalize" x-text="auction.status"></span>
                                    </span>
                                </span>
                            </label>
                        </template>
                        <p x-show="filteredAuctions().length === 0" class="px-3 py-6 text-center text-sm text-ink/55">No auctions match this search and status.</p>
                    </div>
                    @error('auction_ids')<p class="text-xs font-semibold text-rose-700">{{ $message }}</p>@enderror
                    <p class="text-xs text-ink/50">Choose one or more auctions. The coupon is available only on the selected auctions.</p>
                </div>
            </div>
        </section>

        <div class="flex flex-wrap justify-end gap-3">
            <a class="btn btn-ghost" href="{{ route('admin.coupons.index') }}">Cancel</a>
            <button class="btn btn-primary" type="submit">{{ $editing ? 'Save coupon' : 'Create coupon' }}</button>
        </div>
    </form>
</div>
@endsection

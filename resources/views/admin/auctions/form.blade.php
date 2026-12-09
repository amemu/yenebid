@extends('layouts.admin')
@php
    $editing = $auction->exists;
    $opensValue = old(
        'opens_at',
        $auction->opens_at?->timezone(config('app.timezone'))->format('Y-m-d\TH:i')
            ?? now()->timezone(config('app.timezone'))->format('Y-m-d\TH:i')
    );
    $closesValue = old(
        'closes_at',
        $auction->closes_at?->timezone(config('app.timezone'))->format('Y-m-d\TH:i')
            ?? now()->timezone(config('app.timezone'))->addDays(7)->format('Y-m-d\TH:i')
    );
    $bidsPerUser = old('bids_per_user', $auction->bids_per_user ?? 'multiple');
@endphp
@section('content')
<div class="mx-auto max-w-3xl">
    <h1 class="font-display text-4xl">{{ $editing ? 'Edit auction' : 'New auction' }}</h1>
    @if ($editing && $auction->lockedFinancialFields() && $auction->status === 'live')
        <p class="mt-3 rounded-2xl bg-amber-50 p-3 text-sm">Participants have joined. All auction settings can be updated while it is live. New bids use the updated fees and rules; accepted bids and recorded payments are unchanged. The lowest-unique-bid evaluation method stays the same, and participants will be notified.</p>
    @elseif ($editing && $auction->lockedFinancialFields())
        <p class="mt-3 rounded-2xl bg-amber-50 p-3 text-sm">People have already joined. The participation fee, bid range, and winner policy stay locked. You can extend the closing time.</p>
    @endif
    <form class="card mt-6 grid gap-4 p-6 md:grid-cols-2" method="POST" action="{{ $editing ? route('admin.auctions.update', $auction) : route('admin.auctions.store') }}" enctype="multipart/form-data">
        @csrf @if($editing) @method('PUT') @endif
        <div class="md:col-span-2"><label class="label">Title</label><input class="field" name="title" value="{{ old('title', $auction->title) }}" required></div>
        <div><label class="label">Category</label><select class="field" name="category_id" required>@foreach($categories as $category)<option value="{{ $category->id }}" @selected(old('category_id', $auction->category_id) == $category->id)>{{ $category->name }}</option>@endforeach</select></div>
        <div><label class="label">Condition</label><select class="field" name="condition">@foreach(['new','used','refurbished'] as $condition)<option value="{{ $condition }}" @selected(old('condition', $auction->condition ?? 'new') === $condition)>{{ ucfirst($condition) }}</option>@endforeach</select></div>
        <div class="md:col-span-2"><label class="label">Description</label><textarea class="field" name="description" rows="5" required>{{ old('description', $auction->description) }}</textarea></div>
        <div><label class="label">Location</label><input class="field" name="location" value="{{ old('location', $auction->location) }}"></div>
        <div><label class="label">Estimated value</label><input class="field" name="estimated_value" value="{{ old('estimated_value', $auction->estimated_value) }}"></div>
        <div><label class="label">Minimum sealed bid</label><input class="field" name="min_bid" value="{{ old('min_bid', $auction->min_bid ?? '1.00') }}" required><p class="mt-1 text-xs text-ink/50">Lowest sealed amount allowed. It is due only if this bid wins, at item handover.</p></div>
        <div><label class="label">Maximum sealed bid</label><input class="field" name="max_bid" value="{{ old('max_bid', $auction->max_bid ?? '250.00') }}" required><p class="mt-1 text-xs text-ink/50">Highest sealed amount allowed. It is due only if this bid wins, at item handover.</p></div>
        <div><label class="label">Decimal places</label><input class="field" name="bid_precision" type="number" min="0" max="2" value="{{ old('bid_precision', $auction->bid_precision ?? 2) }}" required></div>
        <div><label class="label">Entry fee per sealed bid</label><input class="field" name="participation_fee" value="{{ old('participation_fee', $auction->participation_fee ?? '75.00') }}" required><p class="mt-1 text-xs text-ink/50">Charged for each bid submitted. Previously recorded charges are not changed.</p></div>
        <p class="rounded-xl bg-paper p-3 text-sm text-ink/65">Only the entry fee is charged when a bid is submitted. The winning bid amount is collected by an administrator at item handover.</p>
        <div><label class="label">Opens</label><input class="field" type="datetime-local" name="opens_at" value="{{ $opensValue }}" required></div>
        <div><label class="label">Closes</label><input class="field" type="datetime-local" name="closes_at" value="{{ $closesValue }}" required></div>
        <div><label class="label">Winner payment window (hours)</label><input class="field" name="winner_payment_hours" value="{{ old('winner_payment_hours', $auction->winner_payment_hours ?? 72) }}" required></div>
        <div><label class="label">Grace hours</label><input class="field" name="grace_hours" value="{{ old('grace_hours', $auction->grace_hours ?? 24) }}" required></div>
        <div>
            <label class="label">Result publication</label>
            <select class="field" name="result_publication">
                <option value="admin_approval" @selected(old('result_publication', $auction->result_publication ?? 'admin_approval') === 'admin_approval')>Administrator approval</option>
                <option value="auto" @selected(old('result_publication', $auction->result_publication ?? 'admin_approval') === 'auto')>Publish automatically</option>
            </select>
            <p class="mt-1 text-xs text-ink/50">Default: admin confirms the winner after close and calculate.</p>
        </div>
        <div class="md:col-span-2"><label class="label">Collection or delivery</label><textarea class="field" name="collection_terms" rows="3">{{ old('collection_terms', $auction->collection_terms) }}</textarea></div>
        <div><label class="label">Winner pickup place</label><input class="field" name="pickup_location" value="{{ old('pickup_location', $auction->pickup_location) }}" placeholder="e.g. Bole warehouse desk"></div>
        <div><label class="label">Pickup instructions</label><input class="field" name="pickup_instructions" value="{{ old('pickup_instructions', $auction->pickup_instructions) }}" placeholder="Bring ID and Bid ID"></div>
        <div>
            <label class="label">If no unique bid is found</label>
            <select class="field" name="no_winner_policy">
                <option value="retain_participation_fee" @selected(old('no_winner_policy', $auction->no_winner_policy ?? 'retain_participation_fee') === 'retain_participation_fee')>Keep participation fees</option>
                <option value="refund_participation_fee" @selected(old('no_winner_policy', $auction->no_winner_policy ?? 'retain_participation_fee') === 'refund_participation_fee')>Refund participation fees</option>
            </select>
        </div>
        <div>
            <label class="label">If the auction is cancelled</label>
            <select class="field" name="cancellation_policy">
                <option value="retain_participation_fee" @selected(old('cancellation_policy', $auction->cancellation_policy ?? 'retain_participation_fee') === 'retain_participation_fee')>Keep participation fees</option>
                <option value="refund_participation_fee" @selected(old('cancellation_policy', $auction->cancellation_policy ?? 'retain_participation_fee') === 'refund_participation_fee')>Refund participation fees</option>
            </select>
        </div>
        <div class="md:col-span-2 rounded-2xl border border-line bg-paper p-4 text-sm text-ink/70">
            <p class="font-semibold text-ink">Rules shown to participants (auto-generated)</p>
            <p class="mt-1 text-xs text-ink/50">Built from entry fee, sealed bid min/max, and closing deadline. No separate terms text to edit.</p>
            <ul class="mt-3 list-disc space-y-1.5 pl-5">
                <li>Pay the entry fee of <span class="font-semibold" data-preview-fee>{{ money(old('participation_fee', $auction->participation_fee ?? '75.00')) }}</span> from your wallet for each sealed bid.</li>
                <li>Then submit sealed bid(s) between the published minimum and maximum (<span class="font-semibold" data-preview-min>{{ money(old('min_bid', $auction->min_bid ?? '1.00')) }}</span> – <span class="font-semibold" data-preview-max>{{ money(old('max_bid', $auction->max_bid ?? '250.00')) }}</span>). The lowest unique amount wins.</li>
                <li>The sealed amount is not deducted when submitted. If you win, an administrator records payment at item handover.</li>
                <li>Bids close at the published deadline (East Africa Time).</li>
                <li>Other participants' amounts stay hidden until the result is published.</li>
            </ul>
        </div>
        <div class="md:col-span-2 space-y-3">
            <label class="label">Main image</label>
            @if ($editing && $auction->primaryImage())
                <div class="overflow-hidden rounded-2xl border border-line bg-paper">
                    <img src="{{ $auction->imageUrl() }}" alt="{{ $auction->title }}" class="h-48 w-full object-cover">
                    <p class="px-3 py-2 text-xs text-ink/50">Current main image. Choose a library image or upload a new file to replace it.</p>
                </div>
            @endif
            <div data-auction-image-picker data-endpoint="{{ route('admin.auctions.media-library') }}">
                <input type="hidden" name="image_asset_id" value="{{ old('image_asset_id') }}">
                <button type="button" class="btn btn-ghost" data-open-media-picker>Choose from Media Library</button>
                <div class="mt-3 hidden items-center gap-3 rounded-xl border border-line bg-paper p-2" data-selected-image>
                    <img class="h-14 w-14 rounded-lg object-cover" src="" alt="" data-selected-image-preview>
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-sm font-semibold" data-selected-image-name></p>
                        <p class="text-xs text-ink/50">This image will be copied to this auction when saved.</p>
                    </div>
                    <button type="button" class="btn btn-ghost" data-clear-media-image>Clear</button>
                </div>
                <dialog class="w-[min(96vw,56rem)] max-h-[88dvh] rounded-2xl border border-line bg-white p-0 shadow-2xl backdrop:bg-ink/60" data-media-picker-dialog aria-labelledby="auction-media-picker-title">
                    <div class="flex max-h-[88dvh] flex-col">
                        <div class="flex items-center justify-between gap-3 border-b border-line px-4 py-3 sm:px-5">
                            <div>
                                <h2 id="auction-media-picker-title" class="text-lg font-bold">Choose a main image</h2>
                                <p class="mt-1 text-xs text-ink/55">Select an image already uploaded to the Media Library.</p>
                            </div>
                            <button type="button" class="btn btn-ghost" data-close-media-picker aria-label="Close image picker">Close</button>
                        </div>
                        <div class="space-y-3 overflow-y-auto p-4 sm:p-5">
                            <label class="sr-only" for="auction-media-search">Search library images</label>
                            <input id="auction-media-search" class="field" type="search" placeholder="Search by file name" data-media-search>
                            <p class="text-sm text-ink/55" role="status" aria-live="polite" data-media-picker-status>Loading library images…</p>
                            <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 md:grid-cols-4" data-media-picker-grid></div>
                            <button type="button" class="btn btn-ghost hidden w-full" data-media-load-more>Load more images</button>
                        </div>
                    </div>
                </dialog>
            </div>
            <label class="label mt-3" for="auction-main-image-upload">Or upload a new image</label>
            <input id="auction-main-image-upload" class="field" type="file" name="image" accept="image/jpeg,image/png,image/webp,image/jpg">
            <p class="text-xs text-ink/50">JPG, PNG, or WebP up to 4 MB. Replaces the main catalog image on save.</p>
            @error('image_asset_id')
                <p class="text-sm text-rose-600">{{ $message }}</p>
            @enderror
            @error('image')
                <p class="text-sm text-rose-600">{{ $message }}</p>
            @enderror
        </div>
        <div>
            <label class="label">Bids per participant</label>
            <select class="field" name="bids_per_user">
                <option value="one" @selected($bidsPerUser === 'one')>One bid only</option>
                <option value="multiple" @selected($bidsPerUser === 'multiple')>Multiple bids</option>
            </select>
            <p class="mt-1 text-xs text-ink/50">Default is multiple — a joined participant can place more than one sealed amount.</p>
        </div>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="allow_repeated_amounts" value="1" @checked(old('allow_repeated_amounts', $auction->allow_repeated_amounts ?? false))> Allow a participant to repeat an amount</label>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_featured" value="1" @checked(old('is_featured', $auction->is_featured))> Feature on the homepage</label>
        <div class="md:col-span-2 rounded-2xl border border-line bg-paper p-4">
            <label class="flex items-start gap-2 text-sm">
                <input class="mt-1" type="checkbox" name="reauction_on_default" value="1" @checked(old('reauction_on_default', $auction->reauction_on_default))>
                <span>
                    <span class="font-semibold text-ink">Auto-draft if winner defaults</span>
                    <span class="mt-1 block text-ink/60">If the published winner does not pay within the payment window + grace hours, create a new draft copy of this item for staff to republish. Second-place / next unique bids are never made the winner automatically.</span>
                </span>
            </label>
        </div>
        <div class="md:col-span-2"><button class="btn btn-primary" type="submit">Save</button></div>
    </form>
</div>
<script>
    document.addEventListener('DOMContentLoaded', () => {
        const picker = document.querySelector('[data-auction-image-picker]');
        if (!picker) return;

        const dialog = picker.querySelector('[data-media-picker-dialog]');
        const endpoint = picker.dataset.endpoint;
        const search = picker.querySelector('[data-media-search]');
        const grid = picker.querySelector('[data-media-picker-grid]');
        const status = picker.querySelector('[data-media-picker-status]');
        const loadMore = picker.querySelector('[data-media-load-more]');
        const hiddenAsset = picker.querySelector('input[name="image_asset_id"]');
        const preview = picker.querySelector('[data-selected-image]');
        const previewImage = picker.querySelector('[data-selected-image-preview]');
        const previewName = picker.querySelector('[data-selected-image-name]');
        const upload = document.querySelector('#auction-main-image-upload');
        let currentPage = 0;
        let lastPage = 1;
        let timer;
        let activeRequest;

        const showSelected = (asset) => {
            hiddenAsset.value = asset ? asset.id : '';
            preview.classList.toggle('hidden', !asset);
            preview.classList.toggle('flex', Boolean(asset));
            if (asset) {
                previewImage.src = asset.url;
                previewImage.alt = asset.label;
                previewName.textContent = asset.label;
                if (upload) upload.value = '';
            }
        };

        const renderItems = (items, append) => {
            if (!append) grid.replaceChildren();
            items.forEach((asset) => {
                const card = document.createElement('div');
                card.className = 'overflow-hidden rounded-xl border border-line bg-paper';
                const image = document.createElement('img');
                image.src = asset.url;
                image.alt = '';
                image.loading = 'lazy';
                image.className = 'aspect-square w-full object-cover';
                const caption = document.createElement('p');
                caption.className = 'truncate px-2 pt-2 text-xs font-semibold';
                caption.textContent = asset.label;
                const choose = document.createElement('button');
                choose.type = 'button';
                choose.className = 'btn btn-primary m-2 w-[calc(100%-1rem)] px-2 py-2 text-xs';
                choose.textContent = 'Use this image';
                choose.setAttribute('aria-label', `Use ${asset.label} as the main image`);
                choose.addEventListener('click', () => {
                    showSelected(asset);
                    dialog.close();
                });
                card.append(image, caption, choose);
                grid.append(card);
            });
        };

        const loadImages = async (page = 1, append = false) => {
            if (activeRequest) activeRequest.abort();
            activeRequest = new AbortController();
            status.textContent = 'Loading library images…';
            loadMore.classList.add('hidden');
            const url = new URL(endpoint, window.location.href);
            url.searchParams.set('page', String(page));
            if (search.value.trim()) url.searchParams.set('q', search.value.trim());

            try {
                const response = await fetch(url, {
                    headers: { Accept: 'application/json' },
                    credentials: 'same-origin',
                    signal: activeRequest.signal,
                });
                if (!response.ok) throw new Error('The Media Library could not be loaded.');
                const result = await response.json();
                renderItems(result.data || [], append);
                currentPage = result.current_page || page;
                lastPage = result.last_page || 1;
                status.textContent = grid.children.length
                    ? `${grid.children.length} image${grid.children.length === 1 ? '' : 's'} shown`
                    : 'No matching images found. Upload images in the Media Library first.';
                loadMore.classList.toggle('hidden', currentPage >= lastPage);
            } catch (error) {
                if (error.name !== 'AbortError') {
                    status.textContent = error.message || 'The Media Library could not be loaded.';
                }
            }
        };

        picker.querySelector('[data-open-media-picker]').addEventListener('click', () => {
            dialog.showModal();
            loadImages(1);
        });
        picker.querySelector('[data-close-media-picker]').addEventListener('click', () => dialog.close());
        picker.querySelector('[data-clear-media-image]').addEventListener('click', () => showSelected(null));
        loadMore.addEventListener('click', () => loadImages(currentPage + 1, true));
        search.addEventListener('input', () => {
            window.clearTimeout(timer);
            timer = window.setTimeout(() => loadImages(1), 250);
        });
        upload?.addEventListener('change', () => {
            if (upload.files.length) showSelected(null);
        });
    });
</script>
@endsection

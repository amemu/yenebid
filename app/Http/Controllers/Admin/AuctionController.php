<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Auction;
use App\Models\MediaAsset;
use App\Models\Category;
use App\Services\AuctionManager;
use App\Services\ImageOptimizer;
use App\Support\AdminListFilters;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AuctionController extends Controller
{
    public function __construct(private readonly AuctionManager $auctions) {}

    public function index(Request $request)
    {
        $statuses = ['draft', 'scheduled', 'live', 'paused', 'awaiting_approval', 'completed', 'completed_no_winner', 'cancelled', 'archived'];
        $filters = AdminListFilters::validated($request, [
            'status' => ['nullable', 'string', Rule::in($statuses)],
        ]);
        $status = (string) ($filters['status'] ?? '');

        $auctions = Auction::query()
            ->with(['category', 'delivery', 'result.winner'])
            ->withCount(['participants', 'bids'])
            ->when(in_array($status, $statuses, true), fn ($query) => $query->where('status', $status))
            ->when(AdminListFilters::term($filters), function ($query) use ($filters): void {
                $term = AdminListFilters::term($filters);
                $query->where(function ($inner) use ($term): void {
                    $inner->where('title', 'like', $term)
                        ->orWhere('reference', 'like', $term)
                        ->orWhereHas('result.winner', function ($user) use ($term): void {
                            $user->where('name', 'like', $term)
                                ->orWhere('first_name', 'like', $term)
                                ->orWhere('last_name', 'like', $term)
                                ->orWhere('phone', 'like', $term);
                        });
                });
            })
            ->when(filled($filters['from'] ?? null), fn ($query) => $query->whereDate('closes_at', '>=', $filters['from']))
            ->when(filled($filters['to'] ?? null), fn ($query) => $query->whereDate('closes_at', '<=', $filters['to']))
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('admin.auctions.index', [
            'auctions' => $auctions,
            'status' => $status,
            'statuses' => $statuses,
            'filters' => AdminListFilters::bag($filters, ['q', 'from', 'to', 'status']),
        ]);
    }

    public function create()
    {
        return view('admin.auctions.form', ['auction' => new Auction, 'categories' => $this->categories()]);
    }

    public function mediaLibrary(Request $request)
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'page' => ['nullable', 'integer', 'min:1', 'max:10000'],
        ]);

        $page = (int) ($filters['page'] ?? 1);
        $images = MediaAsset::query()
            ->whereIn('mime_type', ['image/jpeg', 'image/png', 'image/webp', 'image/gif'])
            ->where('path', 'like', 'media-library/%')
            ->when(filled($filters['q'] ?? null), fn ($query) => $query->where('original_name', 'like', '%'.addcslashes($filters['q'], '\\%_').'%'))
            ->latest('updated_at')
            ->paginate(24, ['id', 'original_name', 'path'], 'page', $page);

        $disk = Storage::disk('public');
        $items = $images->getCollection()
            ->filter(fn (MediaAsset $asset) => $disk->exists($asset->path))
            ->map(fn (MediaAsset $asset) => [
                'id' => $asset->id,
                'label' => $asset->original_name,
                'url' => $disk->url($asset->path),
            ])
            ->values();

        return response()->json([
            'data' => $items,
            'current_page' => $images->currentPage(),
            'last_page' => $images->lastPage(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $imageAssetId = $data['image_asset_id'] ?? null;
        unset($data['image_asset_id']);

        $auction = $this->auctions->create($request->user(), $data);
        $this->storeImage($request, $auction, $imageAssetId);

        return redirect()->route('admin.auctions.show', $auction)->with('success', 'Draft auction saved.');
    }

    public function show(Auction $auction)
    {
        $auction->load([
            'category',
            'images',
            'participants.user',
            'result.winner',
            'result.winningBid',
            'result.details',
            'settlement',
            'delivery.user',
            'bids.user',
        ]);

        return view('admin.auctions.show', ['auction' => $auction]);
    }

    public function edit(Auction $auction)
    {
        $auction->load('images');

        return view('admin.auctions.form', ['auction' => $auction, 'categories' => $this->categories()]);
    }

    public function update(Request $request, Auction $auction)
    {
        $data = $this->validated($request);
        $imageAssetId = $data['image_asset_id'] ?? null;
        unset($data['image_asset_id']);

        $this->storeImage($request, $auction, $imageAssetId);
        $this->auctions->update($auction->fresh(), $data, $request->user());

        return redirect()->route('admin.auctions.show', $auction)->with('success', 'Auction updated.');
    }

    public function duplicate(Request $request, Auction $auction)
    {
        $copy = $this->auctions->duplicate($auction, $request->user());

        return redirect()
            ->route('admin.auctions.edit', $copy)
            ->with('success', 'Auction duplicated as a draft. Review details, then publish when ready.');
    }

    public function publish(Request $request, Auction $auction)
    {
        $this->auctions->publish($auction, $request->user());

        return back()->with('success', 'Auction published.');
    }

    public function transition(Request $request, Auction $auction)
    {
        $data = $request->validate(['status' => ['required', 'in:live,paused,archived,cancelled']]);

        if ($data['status'] === 'cancelled') {
            $reason = $request->validate(['reason' => ['required', 'string', 'min:8', 'max:1000']])['reason'];
            $this->auctions->cancel($auction, $request->user(), $reason);

            return back()->with('success', 'Auction cancelled. Bid deposits are not refunded.');
        }

        $this->auctions->transition($auction, $data['status'], $request->user());

        return back()->with('success', 'Auction status updated.');
    }

    public function cancel(Request $request, Auction $auction)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:8', 'max:1000']]);
        $this->auctions->cancel($auction, $request->user(), $data['reason']);

        return back()->with('success', 'Auction cancelled. Bid deposits are not refunded.');
    }

    public function close(Request $request, Auction $auction)
    {
        if (blank($auction->pickup_location)) {
            return back()->with('error', 'Save a winner pickup place before closing and calculating.');
        }

        $result = $this->auctions->closeNow($auction, $request->user());

        $message = $result->winner_user_id
            ? 'Auction closed early or on time. Winner: '.money($result->winning_amount).'. Settlement opened and participants notified.'
            : 'Auction closed. No unique bid was found. Participants have been notified.';

        return back()->with('success', $message);
    }

    public function destroy(Request $request, Auction $auction)
    {
        $this->auctions->delete($auction, $request->user());

        return redirect()
            ->route('admin.auctions.index')
            ->with('success', 'Auction hidden from active listings. Historical bids and financial records were retained.');
    }

    public function feature(Request $request, Auction $auction)
    {
        $data = $request->validate([
            'featured' => ['required', 'boolean'],
        ]);

        $this->auctions->setFeatured($auction, $request->boolean('featured'), $request->user());

        return back()->with('success', $request->boolean('featured')
            ? 'Auction marked as featured.'
            : 'Featured flag removed.');
    }

    public function updatePickup(Request $request, Auction $auction)
    {
        $data = $request->validate([
            'pickup_location' => ['required', 'string', 'max:255'],
            'pickup_instructions' => ['nullable', 'string', 'max:2000'],
        ]);

        $this->auctions->updatePickup($auction, $data, $request->user());

        return back()->with('success', 'Winner pickup place saved.'.($auction->fresh()->result?->published_at ? ' The winner was notified.' : ''));
    }

    public function bulk(Request $request)
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:auction_items,id'],
            'bulk_action' => ['required', 'in:pause,live,archive,cancel,feature,unfeature'],
            'reason' => ['nullable', 'string', 'min:8', 'max:1000'],
        ]);

        if ($data['bulk_action'] === 'cancel' && blank($data['reason'] ?? null)) {
            return back()->with('error', 'Enter a cancellation reason (at least 8 characters) before cancelling auctions.');
        }

        $auctions = Auction::query()->whereIn('id', $data['ids'])->get();
        $count = 0;
        $skipped = 0;

        foreach ($auctions as $auction) {
            try {
                match ($data['bulk_action']) {
                    'pause' => $this->auctions->transition($auction, 'paused', $request->user()),
                    'live' => $this->auctions->transition($auction, 'live', $request->user()),
                    'archive' => $this->auctions->transition($auction, 'archived', $request->user()),
                    'cancel' => $this->auctions->cancel($auction, $request->user(), (string) $data['reason']),
                    'feature' => $this->auctions->setFeatured($auction, true, $request->user()),
                    'unfeature' => $this->auctions->setFeatured($auction, false, $request->user()),
                };
                $count++;
            } catch (\Throwable) {
                $skipped++;
            }
        }

        if ($count === 0) {
            $hint = match ($data['bulk_action']) {
                'live' => 'Cancelled/paused/scheduled auctions can be set live if their closing time is still in the future. Edit the schedule first if needed.',
                'cancel' => 'Completed, archived, or already cancelled auctions cannot be cancelled again. Provide a reason of at least 8 characters.',
                'archive' => 'Only eligible statuses can be archived.',
                'pause' => 'Only live or reopenable auctions can be paused.',
                default => 'Check each auction status and try again.',
            };

            return back()->with('error', 'No auctions were updated. '.$hint);
        }

        $message = "Updated {$count} auction(s).";
        if ($skipped > 0) {
            $message .= " {$skipped} ineligible change(s) were skipped.";
        }

        return back()->with('success', $message);
    }

    private function categories()
    {
        return Category::query()->where('is_active', true)->orderBy('name')->get();
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:180'],
            'category_id' => ['required', 'exists:categories,id'],
            'description' => ['required', 'string', 'max:10000'],
            'condition' => ['required', Rule::in(['new', 'used', 'refurbished'])],
            'location' => ['nullable', 'string', 'max:160'],
            'estimated_value' => ['nullable', 'numeric', 'min:0'],
            'min_bid' => ['required', 'numeric', 'min:0.01'],
            'max_bid' => ['required', 'numeric', 'gte:min_bid'],
            'bid_precision' => ['required', 'integer', 'between:0,2'],
            'participation_fee' => ['required', 'numeric', 'min:0'],
            'bid_fee' => ['nullable', 'numeric', 'min:0'],
            'opens_at' => ['required', 'date'],
            'closes_at' => ['required', 'date', 'after:opens_at'],
            'winner_payment_hours' => ['required', 'integer', 'min:1', 'max:720'],
            'grace_hours' => ['required', 'integer', 'min:0', 'max:720'],
            'collection_terms' => ['nullable', 'string', 'max:5000'],
            'pickup_location' => ['nullable', 'string', 'max:255'],
            'pickup_instructions' => ['nullable', 'string', 'max:2000'],
            'result_publication' => ['required', Rule::in(['auto', 'admin_approval'])],
            'no_winner_policy' => ['nullable', Rule::in(['refund_participation_fee', 'retain_participation_fee'])],
            'cancellation_policy' => ['nullable', Rule::in(['refund_participation_fee', 'retain_participation_fee'])],
            'bids_per_user' => ['required', Rule::in(['one', 'multiple'])],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'image_asset_id' => ['nullable', 'integer', 'exists:media_assets,id'],
        ]);

        if (filled($data['image_asset_id'] ?? null)) {
            $asset = MediaAsset::query()->find($data['image_asset_id']);
            if (
                ! $asset
                || ! Str::startsWith($asset->path, 'media-library/')
                || ! in_array($asset->mime_type, ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true)
                || ! Storage::disk('public')->exists($asset->path)
            ) {
                throw ValidationException::withMessages([
                    'image_asset_id' => 'Choose an available image from the Media Library.',
                ]);
            }
        }

        $data['no_winner_policy'] = $data['no_winner_policy'] ?? 'retain_participation_fee';
        $data['cancellation_policy'] = $data['cancellation_policy'] ?? 'retain_participation_fee';

        $data['allow_repeated_amounts'] = $request->boolean('allow_repeated_amounts');
        $data['reauction_on_default'] = $request->boolean('reauction_on_default');
        $data['is_featured'] = $request->boolean('is_featured');
        // The sealed bid amount is payable only by the winner at handover.
        // Keep the legacy column for compatibility, but do not configure new bid fees.
        $data['bid_fee'] = '0.00';

        return $data;
    }

    private function storeImage(Request $request, Auction $auction, ?int $assetId = null): void
    {
        if ($request->hasFile('image')) {
            $path = app(ImageOptimizer::class)->store($request->file('image'), 'auctions/'.$auction->id);
            $this->savePrimaryImage($auction, $path);

            return;
        }

        if (! $assetId) {
            return;
        }

        $asset = MediaAsset::query()->findOrFail($assetId);
        $disk = Storage::disk('public');
        if (! Str::startsWith($asset->path, 'media-library/') || ! $disk->exists($asset->path)) {
            throw ValidationException::withMessages([
                'image_asset_id' => 'Choose an available image from the Media Library.',
            ]);
        }

        $extension = strtolower(pathinfo($asset->path, PATHINFO_EXTENSION));
        if (! in_array($extension, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true)) {
            throw ValidationException::withMessages([
                'image_asset_id' => 'Choose an available image from the Media Library.',
            ]);
        }

        $path = 'auctions/'.$auction->id.'/'.Str::uuid().'.'.$extension;
        if (! $disk->copy($asset->path, $path)) {
            throw new \RuntimeException('The selected Media Library image could not be copied to the auction.');
        }

        $this->savePrimaryImage($auction, $path);
    }

    private function savePrimaryImage(Auction $auction, string $path): void
    {
        if ($auction->exists && $auction->images()->exists()) {
            $this->auctions->replacePrimaryImage($auction, $path);

            return;
        }

        $this->auctions->addImage($auction, $path, true);
    }
}

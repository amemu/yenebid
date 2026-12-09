<?php

namespace App\Services;

use App\Exceptions\AuctionRuleException;
use App\Models\Auction;
use App\Models\AuctionImage;
use App\Models\AuctionResult;
use App\Models\User;
use App\Support\Money;
use App\Support\Reference;
use Brick\Math\BigDecimal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class AuctionManager
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly NotificationService $notifications,
        private readonly WinnerCalculator $calculator,
    ) {}

    public function create(User $actor, array $data): Auction
    {
        $this->assertSchedule($data);

        $auction = Auction::query()->create($this->attributes($data, $actor) + [
            'reference' => Reference::make('AUC'),
            'slug' => $this->slug($data['title']),
            'created_by' => $actor->id,
            'status' => 'draft',
            'alternate_winner_allowed' => false,
        ]);

        $this->audit->log('auction.created', $auction, [], $auction->only(['title', 'status']), $actor);

        return $auction;
    }

    public function update(Auction $auction, array $data, User $actor): Auction
    {
        $lockedStatuses = ['completed', 'completed_no_winner', 'cancelled', 'archived', 'awaiting_approval'];
        if (in_array($auction->status, $lockedStatuses, true) || $auction->result()->exists()) {
            return $this->updatePickup($auction, $data, $actor);
        }

        $this->assertSchedule($data, $auction);

        $hasParticipants = $auction->lockedFinancialFields();
        if ($hasParticipants && $auction->status !== 'live') {
            $moneyFields = ['participation_fee', 'min_bid', 'max_bid', 'bid_fee'];
            foreach (['participation_fee', 'min_bid', 'max_bid', 'bid_precision', 'bid_fee', 'no_winner_policy', 'cancellation_policy', 'auction_type'] as $field) {
                if (! array_key_exists($field, $data)) {
                    continue;
                }

                $incoming = in_array($field, $moneyFields, true)
                    ? Money::format($data[$field] ?? 0)
                    : (string) $data[$field];
                $current = in_array($field, $moneyFields, true)
                    ? Money::format($auction->{$field} ?? 0)
                    : (string) $auction->{$field};

                if ($incoming !== $current) {
                    throw new AuctionRuleException('Participation fee, bid limits, and winner rules are locked after someone has joined. Cancel the auction if the published terms must change.');
                }
            }

            if (isset($data['closes_at']) && Carbon::parse($data['closes_at'])->lt($auction->closes_at)) {
                throw new AuctionRuleException('The closing time can be extended, but it cannot be brought forward after participation has started.');
            }
        }

        $trackedFields = [
            'category_id',
            'title',
            'description',
            'condition',
            'location',
            'estimated_value',
            'min_bid',
            'max_bid',
            'bid_precision',
            'participation_fee',
            'bid_fee',
            'opens_at',
            'closes_at',
            'winner_payment_hours',
            'grace_hours',
            'collection_terms',
            'pickup_location',
            'pickup_instructions',
            'terms',
            'bids_per_user',
            'allow_repeated_amounts',
            'result_publication',
            'no_winner_policy',
            'cancellation_policy',
            'reauction_on_default',
            'is_featured',
            'status',
        ];
        $before = $auction->only($trackedFields);
        $auction->fill($this->attributes($data, $actor, $auction));
        $auction->alternate_winner_allowed = false;
        $auction->save();
        $after = $auction->only($trackedFields);
        $this->audit->log('auction.updated', $auction, $before, $after, $actor);

        $changedFields = array_values(array_filter(
            $trackedFields,
            fn (string $field): bool => (string) ($before[$field] ?? '') !== (string) ($after[$field] ?? ''),
        ));
        $notifyParticipants = $hasParticipants
            && ($auction->status === 'live'
                ? $changedFields !== []
                : in_array('closes_at', $changedFields, true));

        if ($notifyParticipants) {
            $body = 'Auction terms were updated. New bid submissions use an entry fee of '.money($auction->participation_fee)
                .' per bid and the current bid range of '.money($auction->min_bid).' to '.money($auction->max_bid)
                .'. Previously accepted bids and recorded payments remain unchanged. Please review the updated auction details.';

            foreach ($auction->participants()->with('user')->where('status', 'active')->get() as $participant) {
                $this->notifications->send(
                    $participant->user,
                    'auction_amended',
                    'Auction details updated',
                    $auction->title.'. '.$body,
                    route('auctions.show', $auction),
                );
            }
        }

        $pickupChanged = ($before['pickup_location'] ?? null) !== $auction->pickup_location
            || ($before['pickup_instructions'] ?? null) !== $auction->pickup_instructions;
        if ($pickupChanged && filled($auction->pickup_location)) {
            $result = $auction->result;
            if ($result?->published_at && $result->winner_user_id) {
                $winner = User::query()->find($result->winner_user_id);
                if ($winner) {
                    $pickup = trim(collect([$auction->pickup_location, $auction->pickup_instructions])->filter()->implode(' — '));
                    $this->notifications->send(
                        $winner,
                        'auction_pickup',
                        'Pickup details for '.$auction->title,
                        'Collect your item at: '.$pickup,
                        route('auctions.show', $auction),
                    );
                }
            }
        }

        return $auction;
    }

    public function updatePickup(Auction $auction, array $data, User $actor): Auction
    {
        $before = $auction->only(['pickup_location', 'pickup_instructions']);
        $auction->forceFill([
            'pickup_location' => $data['pickup_location'] ?? $auction->pickup_location,
            'pickup_instructions' => $data['pickup_instructions'] ?? $auction->pickup_instructions,
        ])->save();

        $this->audit->log('auction.pickup_updated', $auction, $before, $auction->only(array_keys($before)), $actor);

        $pickupChanged = ($before['pickup_location'] ?? null) !== $auction->pickup_location
            || ($before['pickup_instructions'] ?? null) !== $auction->pickup_instructions;
        if ($pickupChanged && filled($auction->pickup_location)) {
            $result = $auction->result;
            if ($result?->published_at && $result->winner_user_id) {
                $winner = User::query()->find($result->winner_user_id);
                if ($winner) {
                    $pickup = trim(collect([$auction->pickup_location, $auction->pickup_instructions])->filter()->implode(' — '));
                    $this->notifications->send(
                        $winner,
                        'auction_pickup',
                        'Pickup details for '.$auction->title,
                        'Collect your item at: '.$pickup,
                        route('auctions.show', $auction),
                    );
                }
            }
        }

        return $auction;
    }

    public function publish(Auction $auction, User $actor): Auction
    {
        if ($auction->images()->count() === 0) {
            throw new AuctionRuleException('Add an item image before publishing.');
        }

        $auction->terms = $auction->generatedTermsText();

        $this->assertSchedule($auction->toArray());

        $auction->status = now()->lt($auction->opens_at) ? 'scheduled' : 'live';
        $auction->published_at = now();
        $auction->save();
        $this->audit->log('auction.published', $auction, [], ['status' => $auction->status], $actor);

        return $auction;
    }

    public function transition(Auction $auction, string $status, User $actor, ?string $reason = null): Auction
    {
        $allowed = [
            'live' => ['paused', 'archived'],
            'paused' => ['live', 'archived'],
            'draft' => ['archived', 'live', 'scheduled'],
            'scheduled' => ['paused', 'archived', 'live'],
            'completed' => ['archived'],
            'completed_no_winner' => ['archived'],
            'cancelled' => ['archived', 'live', 'paused', 'scheduled'],
        ];

        if (! in_array($status, $allowed[$auction->status] ?? [], true)) {
            throw new AuctionRuleException('That status change is not available for '.$auction->status.' auctions.');
        }

        if ($status === 'live' && now()->greaterThanOrEqualTo($auction->closes_at)) {
            throw new AuctionRuleException('The closing time has passed. Edit the auction schedule, then set it live again.');
        }

        $before = $auction->only(['status', 'cancelled_at', 'cancellation_reason']);
        $auction->status = $status;

        if (in_array($status, ['live', 'paused', 'scheduled'], true) && $before['status'] === 'cancelled') {
            $auction->cancelled_at = null;
            $auction->cancellation_reason = null;
        }

        $auction->save();
        $this->audit->log('auction.transition', $auction, $before, ['status' => $status, 'reason' => $reason], $actor);

        return $auction;
    }

    public function cancel(Auction $auction, User $actor, string $reason): Auction
    {
        if (trim($reason) === '') {
            throw new AuctionRuleException('A cancellation reason is required.');
        }

        if ($auction->result()->exists() || in_array($auction->status, ['completed', 'completed_no_winner', 'cancelled', 'archived'], true)) {
            throw new AuctionRuleException('This auction can no longer be cancelled.');
        }

        $auction->status = 'cancelled';
        $auction->cancelled_at = now();
        $auction->cancellation_reason = $reason;
        $auction->save();

        foreach ($auction->participants()->with('user')->get() as $participant) {
            $this->notifications->send(
                $participant->user,
                'auction_cancelled',
                'Auction cancelled',
                $auction->title.' was cancelled. '.$reason.' Bid deposits are not refunded.',
                route('auctions.show', $auction),
            );
        }

        $this->audit->log('auction.cancelled', $auction, [], ['reason' => $reason], $actor);

        return $auction;
    }

    public function closeNow(Auction $auction, User $actor): AuctionResult
    {
        if (in_array($auction->status, ['cancelled', 'draft', 'archived', 'completed', 'completed_no_winner'], true)) {
            throw new AuctionRuleException('This auction cannot be closed from its current status.');
        }

        $beforeClose = $auction->closes_at?->toIso8601String();
        $early = now()->lessThan($auction->closes_at);

        if ($early) {
            $auction->closes_at = now();
            $auction->save();
            $this->audit->log(
                'auction.closed_early',
                $auction,
                ['closes_at' => $beforeClose],
                ['closes_at' => $auction->closes_at?->toIso8601String()],
                $actor,
            );
        }

        $result = $this->calculator->calculate($auction->fresh(), allowEarlyClose: true);

        if (! $result->published_at) {
            $result = $this->calculator->publish($result, $actor);
        }

        return $result;
    }

    public function setFeatured(Auction $auction, bool $featured, User $actor): Auction
    {
        $before = $auction->is_featured;
        $auction->forceFill(['is_featured' => $featured])->save();
        $this->audit->log(
            $featured ? 'auction.featured' : 'auction.unfeatured',
            $auction,
            ['is_featured' => $before],
            ['is_featured' => $featured],
            $actor,
        );

        return $auction;
    }

    public function duplicate(Auction $auction, User $actor): Auction
    {
        $auction->loadMissing('images');

        $copy = $auction->replicate([
            'slug',
            'reference',
            'status',
            'published_at',
            'cancelled_at',
            'cancellation_reason',
        ]);
        $copy->reference = Reference::make('AUC');
        $copy->slug = $this->slug($auction->title.' copy');
        $copy->title = $auction->title.' (copy)';
        $copy->status = 'draft';
        $copy->published_at = null;
        $copy->cancelled_at = null;
        $copy->cancellation_reason = null;
        $copy->created_by = $actor->id;
        $copy->is_featured = false;

        if (! $copy->opens_at || ! $copy->closes_at || $copy->closes_at->lessThanOrEqualTo(now())) {
            $duration = ($auction->opens_at && $auction->closes_at)
                ? max((int) $auction->opens_at->diffInMinutes($auction->closes_at), 60)
                : 60 * 24 * 7;
            $copy->opens_at = now()->addHour();
            $copy->closes_at = now()->addHour()->addMinutes($duration);
        }

        $copy->save();

        foreach ($auction->images as $image) {
            $newPath = $image->path;
            $disk = $image->disk ?: 'public';

            if ($image->path && Storage::disk($disk)->exists($image->path)) {
                $extension = pathinfo($image->path, PATHINFO_EXTENSION);
                $newPath = 'auctions/'.$copy->id.'/'.Str::uuid().($extension ? '.'.$extension : '');
                Storage::disk($disk)->copy($image->path, $newPath);
            }

            $copy->images()->create([
                'path' => $newPath,
                'disk' => $disk,
                'is_primary' => (bool) $image->is_primary,
                'sort_order' => (int) $image->sort_order,
            ]);
        }

        $this->audit->log(
            'auction.duplicated',
            $copy,
            ['source_auction_id' => $auction->id, 'source_reference' => $auction->reference],
            ['reference' => $copy->reference, 'slug' => $copy->slug],
            $actor,
        );

        return $copy->fresh(['images']);
    }

    public function delete(Auction $auction, User $actor): void
    {
        if (in_array($auction->status, ['live', 'scheduled'], true)) {
            throw new AuctionRuleException('An active or scheduled auction cannot be deleted. Pause or cancel it first.');
        }

        $title = $auction->title;
        $reference = $auction->reference;
        $auction->delete();
        $this->audit->log('auction.deleted', null, [
            'auction_id' => $auction->id,
            'title' => $title,
            'reference' => $reference,
        ], ['soft_deleted' => true, 'historical_records_preserved' => true], $actor);
    }

    public function addImage(Auction $auction, string $path, bool $primary = false): AuctionImage
    {
        if ($primary) {
            $auction->images()->update(['is_primary' => false]);
        }

        return $auction->images()->create([
            'path' => $path,
            'disk' => 'public',
            'is_primary' => $primary || $auction->images()->count() === 0,
            'sort_order' => $auction->images()->count(),
        ]);
    }

    public function replacePrimaryImage(Auction $auction, string $path): AuctionImage
    {
        $auction->loadMissing('images');
        $primary = $auction->images->firstWhere('is_primary', true) ?? $auction->images->first();

        if ($primary) {
            $disk = $primary->disk ?: 'public';
            $oldPath = $primary->path;
            $primary->forceFill([
                'path' => $path,
                'disk' => 'public',
                'is_primary' => true,
            ])->save();
            $auction->images()->whereKeyNot($primary->id)->update(['is_primary' => false]);

            if (
                $oldPath
                && $oldPath !== $path
                && ! str_starts_with($oldPath, 'images/')
                && Storage::disk($disk)->exists($oldPath)
            ) {
                Storage::disk($disk)->delete($oldPath);
            }

            return $primary->fresh();
        }

        return $this->addImage($auction, $path, true);
    }

    private function attributes(array $data, User $actor, ?Auction $current = null): array
    {
        return [
            'category_id' => $data['category_id'],
            'title' => $data['title'],
            'description' => $data['description'],
            'condition' => $data['condition'],
            'location' => $data['location'] ?? null,
            'estimated_value' => filled($data['estimated_value'] ?? null) ? Money::format($data['estimated_value']) : null,
            'min_bid' => Money::format($data['min_bid']),
            'max_bid' => Money::format($data['max_bid']),
            'bid_precision' => (int) $data['bid_precision'],
            'participation_fee' => Money::format($data['participation_fee']),
            'bid_fee' => Money::format($data['bid_fee'] ?? 0),
            'opens_at' => $data['opens_at'],
            'closes_at' => $data['closes_at'],
            'winner_payment_hours' => (int) $data['winner_payment_hours'],
            'grace_hours' => (int) ($data['grace_hours'] ?? 24),
            'collection_terms' => $data['collection_terms'] ?? null,
            'pickup_location' => $data['pickup_location'] ?? null,
            'pickup_instructions' => $data['pickup_instructions'] ?? null,
            'terms' => $this->buildTermsText($data),
            'auction_type' => 'lowest_unique_bid',
            'bids_per_user' => $data['bids_per_user'] ?? 'multiple',
            'allow_repeated_amounts' => (bool) ($data['allow_repeated_amounts'] ?? false),
            'allow_bid_withdrawal' => false,
            'result_publication' => $data['result_publication'] ?? 'admin_approval',
            'no_winner_policy' => $data['no_winner_policy'] ?? 'retain_participation_fee',
            'cancellation_policy' => $data['cancellation_policy'] ?? 'retain_participation_fee',
            'default_consequence' => 'forfeit_win',
            'reauction_on_default' => (bool) ($data['reauction_on_default'] ?? false),
            'is_featured' => (bool) ($data['is_featured'] ?? false),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function buildTermsText(array $data): string
    {
        $auction = new Auction([
            'participation_fee' => Money::format($data['participation_fee']),
            'min_bid' => Money::format($data['min_bid']),
            'max_bid' => Money::format($data['max_bid']),
            'closes_at' => $data['closes_at'],
        ]);

        return $auction->generatedTermsText();
    }

    private function assertSchedule(array $data, ?Auction $current = null): void
    {
        $min = BigDecimal::of((string) ($data['min_bid'] ?? $current?->min_bid));
        $max = BigDecimal::of((string) ($data['max_bid'] ?? $current?->max_bid));

        if ($min->isGreaterThan($max)) {
            throw new AuctionRuleException('The minimum bid cannot be higher than the maximum bid.');
        }

        $opens = Carbon::parse($data['opens_at'] ?? $current?->opens_at);
        $closes = Carbon::parse($data['closes_at'] ?? $current?->closes_at);

        if ($closes->lessThanOrEqualTo($opens)) {
            throw new AuctionRuleException('The closing time must be later than the opening time.');
        }

        $precision = (int) ($data['bid_precision'] ?? $current?->bid_precision ?? 2);
        if ($precision < 0 || $precision > 2) {
            throw new AuctionRuleException('Bid precision must be 0, 1, or 2 decimal places.');
        }
    }

    private function slug(string $title): string
    {
        $base = Str::slug($title) ?: 'auction';
        $slug = $base;
        $index = 2;

        while (Auction::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$index;
            $index++;
        }

        return $slug;
    }
}

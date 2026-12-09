<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Str;

class AuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'user_id', 'action', 'auditable_type', 'auditable_id', 'before', 'after',
        'ip_address', 'user_agent', 'created_at',
    ];

    protected function casts(): array
    {
        return [
            'before' => 'array',
            'after' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function auditable(): MorphTo
    {
        return $this->morphTo();
    }

    public function category(): string
    {
        $action = $this->action;

        return match (true) {
            str_starts_with($action, 'settings.') || str_starts_with($action, 'payment_method.') || str_starts_with($action, 'content.') || str_starts_with($action, 'category.') => 'system',
            str_starts_with($action, 'auction.') || str_starts_with($action, 'bid.') || str_starts_with($action, 'result.') => 'auctions',
            str_starts_with($action, 'user.') || str_starts_with($action, 'identity.') => 'users',
            str_starts_with($action, 'wallet.') || str_starts_with($action, 'payment.') || str_starts_with($action, 'settlement.') || str_starts_with($action, 'refund.') || str_starts_with($action, 'delivery.') || str_starts_with($action, 'bonus.') => 'finance',
            str_starts_with($action, 'ticket.') || str_starts_with($action, 'media.') => 'support',
            default => 'other',
        };
    }

    public function label(): string
    {
        return match ($this->action) {
            'auction.created' => 'Created an auction',
            'auction.updated' => 'Updated auction details',
            'auction.published' => 'Published an auction',
            'auction.transition' => 'Changed auction status',
            'auction.cancelled' => 'Cancelled an auction',
            'auction.closed_early' => 'Closed an auction early',
            'auction.featured' => 'Marked auction as featured',
            'auction.unfeatured' => 'Removed featured flag',
            'auction.pickup_updated' => 'Updated pickup details',
            'auction.joined' => 'Participant joined an auction',
            'auction.duplicated' => 'Duplicated an auction',
            'auction.deleted' => 'Deleted an auction',
            'bid.rejected' => 'Bid was rejected',
            'bid.invalidated' => 'Invalidated a bid',
            'result.published' => 'Published auction results',
            'user.updated' => 'Updated a user profile',
            'user.banned' => 'Banned a user',
            'user.unbanned' => 'Unbanned a user',
            'user.password_reset' => 'Reset a user password',
            'user.deleted' => 'Deleted a user account',
            'wallet.adjusted' => 'Adjusted a wallet balance',
            'wallet.manual_top_up' => 'Added a manual wallet top-up',
            'bonus.program_updated' => 'Updated a bonus program',
            'bonus.caps_updated' => 'Updated bonus limits',
            'bonus.expiry_extended' => 'Extended a bonus expiry',
            'bonus.cancelled' => 'Cancelled unused bonus funds',
            'bonus.welcome_blocked' => 'Blocked a duplicate welcome bonus',
            'payment.approved' => 'Approved a deposit',
            'payment.rejected' => 'Rejected a deposit',
            'content.created' => 'Created a CMS page',
            'content.updated' => 'Updated a CMS page',
            'content.published' => 'Enabled a CMS page',
            'content.unpublished' => 'Disabled a CMS page',
            'content.deleted' => 'Deleted a CMS page',
            'settings.updated' => 'Changed system settings',
            'payment_method.updated' => 'Updated a payment method',
            'ticket.updated' => 'Updated a support ticket',
            'media.deleted' => 'Deleted a media file',
            'category.created' => 'Created a category',
            'category.updated' => 'Updated a category',
            'category.deleted' => 'Deleted a category',
            default => Str::of($this->action)->replace(['.', '_'], ' ')->headline()->toString(),
        };
    }

    public function summary(): string
    {
        $after = $this->after ?? [];
        $before = $this->before ?? [];
        $bits = [];

        foreach (['title', 'status', 'reason', 'featured', 'is_featured', 'enabled', 'direction', 'name', 'phone', 'identity_status'] as $key) {
            if (array_key_exists($key, $after)) {
                $value = is_bool($after[$key]) ? ($after[$key] ? 'yes' : 'no') : (string) $after[$key];
                if ($value !== '') {
                    $bits[] = Str::headline(str_replace('_', ' ', $key)).': '.$value;
                }
            } elseif (array_key_exists($key, $before) && ! array_key_exists($key, $after)) {
                $bits[] = 'Removed '.Str::headline(str_replace('_', ' ', $key));
            }
        }

        if ($bits === [] && is_array($after) && $after !== []) {
            $bits[] = Str::limit(collect($after)->map(fn ($value, $key) => $key.'='.(is_scalar($value) ? $value : json_encode($value)))->take(4)->implode(', '), 160);
        }

        return $bits === [] ? 'No extra details recorded.' : implode(' · ', $bits);
    }

    public function categoryLabel(): string
    {
        return match ($this->category()) {
            'system' => 'System change',
            'auctions' => 'Auctions & bids',
            'users' => 'Users',
            'finance' => 'Wallet & payments',
            'support' => 'Support & media',
            default => 'Other',
        };
    }
}

<?php

namespace App\Models;

use App\Services\MediaCleanup;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupportMessage extends Model
{
    protected $fillable = [
        'support_ticket_id', 'user_id', 'body',
        'attachment_path', 'attachment_name', 'attachment_disk',
    ];

    protected static function booted(): void
    {
        static::deleting(function (SupportMessage $message): void {
            app(MediaCleanup::class)->deleteStored($message->attachment_disk ?: 'local', $message->attachment_path);
        });
    }

    public function hasAttachment(): bool
    {
        return filled($this->attachment_path);
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(SupportTicket::class, 'support_ticket_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

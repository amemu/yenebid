<?php

namespace App\Models;

use App\Services\MediaCleanup;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SupportTicket extends Model
{
    protected $fillable = [
        'reference', 'user_id', 'assigned_to', 'subject', 'body', 'status', 'priority',
        'attachment_path', 'attachment_name', 'attachment_disk',
    ];

    protected static function booted(): void
    {
        static::deleting(function (SupportTicket $ticket): void {
            app(MediaCleanup::class)->purgeTicket($ticket, deleteRecord: false);
        });
    }

    public function hasAttachment(): bool
    {
        return filled($this->attachment_path);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(SupportMessage::class);
    }
}

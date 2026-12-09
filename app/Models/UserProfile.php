<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserProfile extends Model
{
    protected $fillable = [
        'user_id', 'address', 'city', 'country', 'terms_accepted_at', 'privacy_accepted_at',
        'identity_document_path', 'identity_submitted_at', 'identity_reviewed_at',
        'identity_rejection_reason', 'avatar_path',
    ];

    protected function casts(): array
    {
        return [
            'terms_accepted_at' => 'datetime',
            'privacy_accepted_at' => 'datetime',
            'identity_submitted_at' => 'datetime',
            'identity_reviewed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

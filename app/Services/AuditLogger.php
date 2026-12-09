<?php

namespace App\Services;

use App\Models\AccountActivity;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Request;

class AuditLogger
{
    public function log(string $action, ?Model $auditable = null, array $before = [], array $after = [], ?User $actor = null): void
    {
        AuditLog::query()->create([
            'user_id' => $actor?->id ?? auth()->id(),
            'action' => $action,
            'auditable_type' => $auditable ? $auditable::class : null,
            'auditable_id' => $auditable?->getKey(),
            'before' => $before ?: null,
            'after' => $after ?: null,
            'ip_address' => Request::ip(),
            'user_agent' => Request::userAgent(),
            'created_at' => now(),
        ]);
    }

    public function activity(?User $user, string $action, array $meta = []): void
    {
        AccountActivity::query()->create([
            'user_id' => $user?->id,
            'action' => $action,
            'ip_address' => Request::ip(),
            'user_agent' => Request::userAgent(),
            'meta' => $meta ?: null,
        ]);
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ApplicationErrorLog extends Model
{
    protected $fillable = [
        'exception_class', 'severity', 'module', 'provider', 'payment_reference',
        'participant_id', 'request_url', 'message', 'stack_trace', 'occurred_at',
    ];

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime'];
    }
}

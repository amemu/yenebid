<?php

namespace App\Models\Concerns;

use Carbon\CarbonImmutable;

trait UsesUtcTimestamps
{
    public function freshTimestamp(): CarbonImmutable
    {
        return CarbonImmutable::now('UTC');
    }
}

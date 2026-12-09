<?php

namespace App\Support;

use Illuminate\Support\Str;

final class Reference
{
    public static function make(string $prefix): string
    {
        return Str::upper($prefix).'-'.Str::upper(Str::random(6));
    }
}

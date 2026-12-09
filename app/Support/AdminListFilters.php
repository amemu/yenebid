<?php

namespace App\Support;

use Illuminate\Http\Request;

class AdminListFilters
{
    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    public static function validated(Request $request, array $extra = []): array
    {
        return $request->validate(array_merge([
            'q' => ['nullable', 'string', 'max:120'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ], $extra));
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  list<string>  $keys
     * @return array<string, string>
     */
    public static function bag(array $filters, array $keys = ['q', 'from', 'to']): array
    {
        $bag = [];
        foreach ($keys as $key) {
            $bag[$key] = isset($filters[$key]) ? (string) $filters[$key] : '';
        }

        return $bag;
    }

    public static function term(array $filters): ?string
    {
        $q = trim((string) ($filters['q'] ?? ''));

        return $q === '' ? null : '%'.$q.'%';
    }
}

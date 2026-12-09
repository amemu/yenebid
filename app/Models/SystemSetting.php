<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SystemSetting extends Model
{
    protected $fillable = ['key', 'value', 'type', 'group', 'label'];

    public static function get(string $key, mixed $default = null): mixed
    {
        $row = static::query()->where('key', $key)->first();

        if (! $row) {
            return $default;
        }

        return match ($row->type) {
            'bool' => filter_var($row->value, FILTER_VALIDATE_BOOLEAN),
            'int' => (int) $row->value,
            'json' => json_decode((string) $row->value, true),
            default => $row->value,
        };
    }

    public static function flag(string $key, bool $default = false): bool
    {
        return (bool) static::get($key, $default);
    }

    public static function put(string $key, mixed $value, string $type = 'string', string $group = 'general', ?string $label = null): void
    {
        $stored = match ($type) {
            'bool' => $value ? '1' : '0',
            'json' => json_encode($value),
            default => (string) $value,
        };

        static::query()->updateOrCreate(
            ['key' => $key],
            ['value' => $stored, 'type' => $type, 'group' => $group, 'label' => $label ?? $key],
        );
    }
}

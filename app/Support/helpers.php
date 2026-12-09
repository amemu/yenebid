<?php

use App\Models\SystemSetting;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

function platform_name(): string
{
    try {
        $name = (string) SystemSetting::get('platform_name', '');
    } catch (Throwable) {
        $name = '';
    }

    if ($name === '') {
        $name = (string) config('app.name', 'YeneBid');
    }

    return $name !== '' ? $name : 'YeneBid';
}

function money(mixed $amount, ?string $currency = 'ETB'): string
{
    $value = BigDecimal::of((string) ($amount ?? '0'))->toScale(2, RoundingMode::HalfUp);

    $formatted = number_format((float) (string) $value, 2);

    return $currency ? $formatted.' '.$currency : $formatted;
}

function csv_cell(mixed $value): string
{
    $string = (string) ($value ?? '');

    if ($string !== '' && in_array($string[0], ['=', '+', '-', '@'], true)) {
        return "'".$string;
    }

    return $string;
}

function mask_name(?string $name): string
{
    $first = explode(' ', trim((string) $name))[0] ?? '';

    if ($first === '') {
        return '*****';
    }

    $visible = mb_substr($first, 0, 2);
    $hidden = max(mb_strlen($first) - 2, 3);

    return $visible.str_repeat('*', $hidden);
}

function mask_phone(?string $phone): string
{
    $digits = preg_replace('/\D+/', '', (string) $phone) ?? '';

    if (str_starts_with($digits, '251') && strlen($digits) === 12) {
        $digits = '0'.substr($digits, 3);
    }

    if (strlen($digits) < 6) {
        return '09*******';
    }

    return substr($digits, 0, 5).str_repeat('*', max(strlen($digits) - 5, 4));
}

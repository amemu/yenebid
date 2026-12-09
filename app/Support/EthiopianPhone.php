<?php

namespace App\Support;

use Illuminate\Validation\ValidationException;

final class EthiopianPhone
{
    public static function normalize(string $phone): string
    {
        $phone = preg_replace('/[\s\-()]/', '', $phone) ?? '';

        if (preg_match('/^0([79]\d{8})$/', $phone, $matches)) {
            return '+251'.$matches[1];
        }

        if (preg_match('/^251([79]\d{8})$/', $phone, $matches)) {
            return '+251'.$matches[1];
        }

        if (preg_match('/^\+251([79]\d{8})$/', $phone, $matches)) {
            return '+251'.$matches[1];
        }

        if (preg_match('/^([79]\d{8})$/', $phone, $matches)) {
            return '+251'.$matches[1];
        }

        throw ValidationException::withMessages([
            'phone' => 'Enter an Ethiopian mobile starting with 7 or 9, then 8 digits (e.g. 912345678). Country code +251 is fixed.',
        ]);
    }

    /**
     * Digits shown beside the +251 prefix (7/9 + 8 digits).
     */
    public static function localDigits(?string $phone): string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone) ?? '';

        if (str_starts_with($digits, '251') && strlen($digits) >= 12) {
            $digits = substr($digits, 3);
        }

        if (str_starts_with($digits, '0') && strlen($digits) === 10) {
            $digits = substr($digits, 1);
        }

        return $digits;
    }

    public static function isValid(string $phone): bool
    {
        try {
            self::normalize($phone);

            return true;
        } catch (ValidationException) {
            return false;
        }
    }

    public static function rule(): string
    {
        return 'regex:/^(?:\+251|251|0)?[79]\d{8}$/';
    }
}

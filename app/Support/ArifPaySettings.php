<?php

namespace App\Support;

use App\Models\SystemSetting;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;

final class ArifPaySettings
{
    public static function apiKey(): ?string
    {
        $saved = self::storedSecret();
        $configured = config('santim.arifpay.api_key');

        return filled($saved) ? $saved : (filled($configured) ? (string) $configured : null);
    }

    public static function baseUrl(): string
    {
        $saved = SystemSetting::get('arifpay_base_url');
        $configured = config('santim.arifpay.base_url');

        return self::normalizeBaseUrl((string) (filled($saved) ? $saved : (filled($configured) ? $configured : 'https://gateway.arifpay.org')));
    }

    public static function isConfigured(): bool
    {
        return filled(self::apiKey());
    }

    public static function put(?string $apiKey, ?string $baseUrl = null): void
    {
        if (filled($apiKey)) {
            SystemSetting::put(
                'arifpay_api_key',
                'encrypted:'.Crypt::encryptString(trim($apiKey)),
                'string',
                'payments',
                'ArifPay API key',
            );
        }

        if (filled($baseUrl)) {
            SystemSetting::put(
                'arifpay_base_url',
                self::normalizeBaseUrl($baseUrl),
                'string',
                'payments',
                'ArifPay API base URL',
            );
        }
    }

    public static function maskedApiKey(): string
    {
        return self::isConfigured() ? 'Configured (hidden)' : 'Not set';
    }

    public static function normalizeBaseUrl(string $url): string
    {
        $url = rtrim(trim($url), '/');
        if (! in_array($url, ['https://gateway.arifpay.org', 'https://gateway.arifpay.net'], true)) {
            throw ValidationException::withMessages([
                'base_url' => 'Use the official ArifPay sandbox or production gateway URL.',
            ]);
        }

        return $url;
    }

    private static function storedSecret(): ?string
    {
        $value = SystemSetting::get('arifpay_api_key');
        if (! is_string($value) || $value === '') {
            return null;
        }

        return str_starts_with($value, 'encrypted:')
            ? Crypt::decryptString(substr($value, 10))
            : $value;
    }
}

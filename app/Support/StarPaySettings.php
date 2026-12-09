<?php

namespace App\Support;

use App\Models\SystemSetting;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;

final class StarPaySettings
{
    public static function secret(): ?string
    {
        return self::firstFilled([
            self::storedSecret('starpay_secret_key'),
            config('santim.starpay.secret'),
        ]);
    }

    public static function webhookSecret(): ?string
    {
        return self::firstFilled([
            self::storedSecret('starpay_webhook_secret'),
            config('santim.starpay.webhook_secret'),
        ]);
    }

    public static function baseUrl(): string
    {
        return self::normalizeBaseUrl((string) self::firstFilled([
            SystemSetting::get('starpay_base_url'),
            config('santim.starpay.base_url'),
        ], 'https://api.starpayethiopia.com/v1/starpay-api/erp'));
    }

    public static function productId(): string
    {
        return (string) SystemSetting::get('starpay_product_id', '6812220726f547936d6c1976');
    }

    public static function customerVat(): float
    {
        return (float) SystemSetting::get('starpay_customer_vat', '0.03');
    }

    public static function isConfigured(): bool
    {
        return filled(self::secret());
    }

    public static function webhookConfigured(): bool
    {
        return filled(self::webhookSecret());
    }

    public static function put(
        ?string $secret,
        ?string $webhookSecret,
        ?string $baseUrl = null,
        ?string $productId = null,
        ?float $customerVat = null,
    ): void
    {
        if (filled($secret)) {
            SystemSetting::put('starpay_secret_key', 'encrypted:'.Crypt::encryptString(trim($secret)), 'string', 'payments', 'StarPay secret key');
        }

        if (filled($webhookSecret)) {
            SystemSetting::put('starpay_webhook_secret', 'encrypted:'.Crypt::encryptString(trim($webhookSecret)), 'string', 'payments', 'StarPay webhook secret');
        }

        if (filled($baseUrl)) {
            SystemSetting::put('starpay_base_url', self::normalizeBaseUrl($baseUrl), 'string', 'payments', 'StarPay API base URL');
        }

        if (filled($productId)) {
            SystemSetting::put('starpay_product_id', trim($productId), 'string', 'payments', 'StarPay default product ID');
        }
        if ($customerVat !== null) {
            SystemSetting::put('starpay_customer_vat', $customerVat, 'string', 'payments', 'StarPay VAT rate');
        }
    }

    public static function maskedSecret(): string
    {
        return self::mask(self::secret());
    }

    public static function maskedWebhookSecret(): string
    {
        return self::mask(self::webhookSecret());
    }

    private static function mask(?string $value): string
    {
        return filled($value) ? 'Configured (hidden)' : 'Not set';
    }

    private static function storedSecret(string $key): ?string
    {
        $value = SystemSetting::get($key);
        if (! is_string($value) || $value === '') {
            return null;
        }
        // Compatibility until the encryption migration is applied.
        return str_starts_with($value, 'encrypted:')
            ? Crypt::decryptString(substr($value, 10))
            : $value;
    }

    public static function normalizeBaseUrl(string $url): string
    {
        $url = rtrim(trim($url), '/');
        if (! preg_match('#^https://(sandbox-api|api)\.starpayethiopia\.com(?:/v1/starpay-api(?:/erp)?)?$#D', $url, $matches)) {
            throw ValidationException::withMessages([
                'base_url' => 'Use the official StarPay HTTPS sandbox or production ERP base URL, not an individual endpoint.',
            ]);
        }

        // Accept older saved origins/API roots while always targeting the full ERP path.
        return 'https://'.$matches[1].'.starpayethiopia.com/v1/starpay-api/erp';
    }

    /**
     * @param  list<mixed>  $candidates
     */
    private static function firstFilled(array $candidates, mixed $default = null): mixed
    {
        foreach ($candidates as $candidate) {
            if (filled($candidate)) {
                return $candidate;
            }
        }

        return $default;
    }
}

<?php

namespace App\Services;

use App\Models\SystemSetting;
use App\Support\EthiopianPhone;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

final class SmsEthiopiaGateway
{
    private const ENDPOINT = 'https://smsethiopia.com/api/sms/send';

    public function enabled(): bool
    {
        return SystemSetting::flag('sms_otp_enabled');
    }

    public function hasApiKey(): bool
    {
        return filled($this->apiKey());
    }

    public function isReady(): bool
    {
        return $this->enabled() && $this->hasApiKey();
    }

    public function storeApiKey(?string $apiKey): void
    {
        if (filled($apiKey)) {
            SystemSetting::put(
                'sms_otp_api_key',
                'encrypted:'.Crypt::encryptString(trim($apiKey)),
                'string',
                'sms',
                'SMSEthiopia API key',
            );
        }
    }

    public function send(?string $phone, string $text): bool
    {
        $apiKey = $this->apiKey();
        if (blank($apiKey) || blank($phone) || blank($text)) {
            return false;
        }

        try {
            $msisdn = ltrim(EthiopianPhone::normalize($phone), '+');
            $response = Http::acceptJson()
                ->asJson()
                ->withHeaders(['KEY' => $apiKey])
                ->timeout(12)
                ->post(self::ENDPOINT, [
                    'msisdn' => $msisdn,
                    'text' => $text,
                ]);

            if ($response->successful()
                && ($response->json('sent') === true || $response->json('status') === 'success')) {
                return true;
            }

            Log::warning('SMSEthiopia rejected an SMS request.', [
                'status' => $response->status(),
            ]);
        } catch (Throwable) {
            // Do not log request details: they may contain the API key or OTP.
            Log::warning('SMSEthiopia request failed before delivery was confirmed.');
        }

        return false;
    }

    private function apiKey(): ?string
    {
        $stored = SystemSetting::get('sms_otp_api_key');
        if (! is_string($stored) || ! str_starts_with($stored, 'encrypted:')) {
            return null;
        }

        try {
            return trim(Crypt::decryptString(substr($stored, 10)));
        } catch (Throwable) {
            return null;
        }
    }
}

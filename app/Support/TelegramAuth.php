<?php

namespace App\Support;

use App\Models\SystemSetting;

class TelegramAuth
{
    public static function phoneAuthEnabled(): bool
    {
        return SystemSetting::flag('telegram_phone_auth');
    }

    public static function loginWidgetEnabled(): bool
    {
        return SystemSetting::flag('telegram_login_widget')
            && filled(self::botUsername())
            && filled(self::botToken());
    }

    public static function botUsername(): string
    {
        $fromSettings = trim((string) SystemSetting::get('telegram_bot_username', ''));
        if ($fromSettings !== '') {
            return ltrim($fromSettings, '@');
        }

        return ltrim(trim((string) config('services.telegram.bot_username', '')), '@');
    }

    public static function botToken(): string
    {
        return trim((string) config('services.telegram.bot_token', ''));
    }

    /**
     * @param  array<string, mixed>  $authData
     */
    public static function verifyLoginPayload(array $authData): bool
    {
        $hash = (string) ($authData['hash'] ?? '');
        $token = self::botToken();
        $telegramId = (string) ($authData['id'] ?? '');
        if ($hash === '' || $token === '' || ! ctype_digit($telegramId) || $telegramId === '0') {
            return false;
        }

        $check = [];
        foreach ($authData as $key => $value) {
            if ($key === 'hash' || $value === null || $value === '') {
                continue;
            }
            if (! is_scalar($value)) {
                return false;
            }
            $check[] = $key.'='.$value;
        }
        sort($check);

        $secretKey = hash('sha256', $token, true);
        $calculated = hash_hmac('sha256', implode("\n", $check), $secretKey);

        if (! hash_equals($calculated, $hash)) {
            return false;
        }

        $authDate = (int) ($authData['auth_date'] ?? 0);
        $now = time();

        return $authDate > 0
            && $authDate <= $now
            && ($now - $authDate) <= 86400;
    }
}

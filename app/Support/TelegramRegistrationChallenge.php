<?php

namespace App\Support;

use App\Models\TelegramContactChallenge as Challenge;
use Illuminate\Support\Facades\DB;

final class TelegramRegistrationChallenge
{
    public const TTL_MINUTES = 20;

    public const PURPOSE_REGISTRATION = 'registration';

    public const PURPOSE_PROFILE_PHONE_CHANGE = 'profile_phone_change';

    public static function issue(string $token, string $telegramId, string $purpose): void
    {
        DB::transaction(function () use ($token, $telegramId, $purpose): void {
            $now = now();

            Challenge::query()
                ->where('expires_at', '<', $now->copy()->subDay())
                ->delete();

            Challenge::query()
                ->where('telegram_id', $telegramId)
                ->where('purpose', '<>', $purpose)
                ->where('status', 'pending')
                ->where('expires_at', '>', $now)
                ->update(['expires_at' => $now]);

            Challenge::query()->create([
                'token_hash' => hash('sha256', $token),
                'telegram_id' => $telegramId,
                'purpose' => $purpose,
                'status' => 'pending',
                'expires_at' => $now->copy()->addMinutes(self::TTL_MINUTES),
            ]);
        });
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function find(string $token, ?string $telegramId = null, ?string $purpose = null): ?array
    {
        $query = Challenge::query()
            ->where('token_hash', hash('sha256', $token))
            ->where('expires_at', '>', now());

        if ($telegramId !== null) {
            $query->where('telegram_id', $telegramId);
        }
        if ($purpose !== null) {
            $query->where('purpose', $purpose);
        }

        return $query->first()?->toArray();
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function pendingForTelegram(string $telegramId): ?array
    {
        return Challenge::query()
            ->where('telegram_id', $telegramId)
            ->where('status', 'pending')
            ->where('expires_at', '>', now())
            ->latest('id')
            ->first()?->toArray();
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function verifyContact(string $telegramId, string $phone): ?array
    {
        return DB::transaction(function () use ($telegramId, $phone): ?array {
            $challenge = Challenge::query()
                ->where('telegram_id', $telegramId)
                ->where('status', 'pending')
                ->where('expires_at', '>', now())
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if (! $challenge) {
                return null;
            }

            $verifiedAt = now();

            Challenge::query()
                ->where('telegram_id', $telegramId)
                ->where('purpose', $challenge->purpose)
                ->where('status', 'pending')
                ->where('expires_at', '>', $verifiedAt)
                ->update([
                    'status' => 'verified',
                    'phone' => $phone,
                    'expires_at' => $verifiedAt->copy()->addMinutes(self::TTL_MINUTES),
                ]);

            return $challenge->fresh()?->toArray();
        });
    }

    public static function forget(string $token): void
    {
        Challenge::query()
            ->where('token_hash', hash('sha256', $token))
            ->delete();
    }
}

<?php

namespace App\Services;

use App\Models\User;
use App\Support\TelegramAuth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Throwable;

class VerificationService
{
    public function __construct(
        private readonly NotificationService $notifications,
        private readonly SmsEthiopiaGateway $sms,
    ) {}

    public function usesSmsOtp(): bool
    {
        return $this->sms->enabled();
    }

    public function smsOtpReady(): bool
    {
        return $this->sms->isReady();
    }

    public function phoneCodeRetryAfter(User $user): int
    {
        return RateLimiter::availableIn('phone-otp-send:'.$user->id);
    }

    public function sendEmailLink(User $user): string
    {
        $url = URL::temporarySignedRoute(
            'verification.verify',
            now()->addDay(),
            ['id' => $user->id, 'hash' => sha1($user->email)],
        );

        $this->notifications->send(
            $user,
            'email_verification',
            'Verify your YeneBid email',
            'Confirm your email address to activate your account. You cannot join an auction until this is done.',
            $url,
        );

        return $url;
    }

    public function sendPhoneCode(User $user, ?string $phone = null): void
    {
        $key = 'phone-otp-send:'.$user->id;
        if (RateLimiter::tooManyAttempts($key, 1)) {
            throw ValidationException::withMessages(['code' => 'Wait one minute before requesting another verification code.']);
        }
        RateLimiter::hit($key, 60);

        $code = (string) random_int(100000, 999999);
        $message = $this->smsOtpMessage($code);

        if ($this->sms->enabled()) {
            if (! $this->sms->isReady() || ! $this->sms->send($phone ?? $user->phone, $message)) {
                RateLimiter::clear($key);
                throw ValidationException::withMessages([
                    'code' => 'We could not send the SMS verification code. Check the SMS settings or try again later.',
                ]);
            }

            $channel = 'SMS';
        } elseif (filled($user->telegram_id)) {
            if (! $this->sendTelegramCode($user, $message)) {
                RateLimiter::clear($key);
                throw ValidationException::withMessages([
                    'telegram' => 'We could not deliver your Telegram OTP. Open our bot, press Start (or unblock it), then try again. Your account has not been activated.',
                ]);
            }
            $channel = 'Telegram';
        } else {
            RateLimiter::clear($key);
            throw ValidationException::withMessages([
                'code' => 'Phone verification is unavailable. Ask support to enable SMS OTP or link Telegram.',
            ]);
        }

        $user->forceFill([
            'two_factor_code' => Hash::make('phone:'.$code),
            'two_factor_expires_at' => now()->addMinutes(10),
        ])->save();

        $this->notifications->send(
            $user,
            'phone_verification',
            'Account verification code',
            'A verification code was sent by '.$channel.'.',
        );
    }

    public function confirmPhone(User $user, string $code): bool
    {
        $key = 'phone-otp-verify:'.$user->id;
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['code' => 'Too many incorrect codes. Wait 10 minutes before trying again.']);
        }
        if (! $user->two_factor_code || ! $user->two_factor_expires_at || now()->greaterThanOrEqualTo($user->two_factor_expires_at)) {
            RateLimiter::hit($key, 600);

            return false;
        }

        if (! Hash::check('phone:'.$code, $user->two_factor_code)) {
            RateLimiter::hit($key, 600);

            return false;
        }

        $user->forceFill([
            'phone_verified_at' => now(),
            'two_factor_code' => null,
            'two_factor_expires_at' => null,
        ])->save();
        RateLimiter::clear($key);

        return true;
    }

    public function sendLoginCode(User $user): void
    {
        $code = (string) random_int(100000, 999999);
        $user->forceFill([
            'two_factor_code' => Hash::make('login:'.$code),
            'two_factor_expires_at' => now()->addMinutes(10),
        ])->save();

        if (! $this->sendTelegramCode(
            $user,
            'Your YeneBid sign-in code is '.$code.'. It expires in 10 minutes. If you did not try to sign in, reset your password.',
        )) {
            $this->notifications->send(
                $user,
                'two_factor',
                'Your YeneBid sign-in code',
                'Your sign-in code is '.$code.'. It expires in 10 minutes. If you did not try to sign in, reset your password.',
            );
        }
    }

    public function confirmLoginCode(User $user, string $code): bool
    {
        if (! $user->two_factor_enabled || ! $user->two_factor_code || now()->greaterThan($user->two_factor_expires_at)) {
            return false;
        }

        if (! Hash::check('login:'.$code, $user->two_factor_code)) {
            return false;
        }

        $user->forceFill([
            'two_factor_code' => null,
            'two_factor_expires_at' => null,
            'two_factor_confirmed_at' => now(),
        ])->save();

        return true;
    }

    public function dispatchResetCode(User $user, string $code): bool
    {
        if ($this->sms->enabled()) {
            return $this->sms->isReady() && $this->sms->send($user->phone, $this->smsOtpMessage($code));
        }

        return $this->sendTelegramCode($user, 'Your YeneBid password reset code is '.$code.'. It expires in 15 minutes.');
    }

    private function smsOtpMessage(string $code): string
    {
        return 'Welcome to YeneBid! OTP code is '.$code.". Bid low, win big.\nCheck https://yenebid.com\nhttps://t.me/santim_eth";
    }

    private function sendTelegramCode(User $user, string $message): bool
    {
        $token = TelegramAuth::botToken();
        if (blank($user->telegram_id) || $token === '') {
            return false;
        }

        try {
            $response = Http::asJson()
                ->timeout(10)
                ->post('https://api.telegram.org/bot'.$token.'/sendMessage', [
                    'chat_id' => $user->telegram_id,
                    'text' => $message,
                ]);

            if ($response->successful() && $response->json('ok') === true) {
                return true;
            }

            Log::warning('Telegram code delivery failed.', [
                'user_id' => $user->id,
                'status' => $response->status(),
            ]);
        } catch (Throwable) {
            // Do not log the exception: the Telegram API URL contains the bot token.
            Log::warning('Telegram code delivery failed before a response.', [
                'user_id' => $user->id,
            ]);
        }

        return false;
    }

    public function dispatchSms(?string $phone, string $message): bool
    {
        return $this->sms->send($phone, $message);
    }
}

<?php

namespace App\Http\Controllers;

use App\Support\EthiopianPhone;
use App\Support\TelegramRegistrationChallenge;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class TelegramContactWebhookController extends Controller
{
    public function handle(Request $request): JsonResponse
    {
        $secret = (string) config('services.telegram.webhook_secret');
        $providedSecret = (string) $request->header('X-Telegram-Bot-Api-Secret-Token');
        if ($secret === '' || $providedSecret === '' || ! hash_equals($secret, $providedSecret)) {
            return response()->json(['ok' => false], 403);
        }

        $message = $request->input('message');
        if (! is_array($message) || data_get($message, 'chat.type') !== 'private') {
            return response()->json(['ok' => true]);
        }

        $senderId = (string) data_get($message, 'from.id', '');
        $chatId = (string) data_get($message, 'chat.id', '');
        if ($senderId === '' || $chatId === '' || $senderId !== $chatId) {
            return response()->json(['ok' => true]);
        }

        $text = trim((string) data_get($message, 'text', ''));
        if (preg_match('/^\/start(?:@[A-Za-z0-9_]+)?\s+phone_([A-Za-z0-9_-]{32,64})$/', $text, $matches)) {
            return $this->requestContact($senderId, $chatId, $matches[1]);
        }

        $contact = data_get($message, 'contact');
        if (! is_array($contact)) {
            return response()->json(['ok' => true]);
        }

        if (! TelegramRegistrationChallenge::pendingForTelegram($senderId)) {
            return response()->json(['ok' => true]);
        }

        if ((string) ($contact['user_id'] ?? '') !== $senderId) {
            $this->sendMessage($chatId, 'Please use the “Share my phone number” button to send your own Telegram contact.');

            return response()->json(['ok' => true]);
        }

        try {
            $phone = EthiopianPhone::normalize((string) ($contact['phone_number'] ?? ''));
        } catch (Throwable) {
            $this->sendMessage($chatId, 'This registration needs an Ethiopian mobile number. Please share the phone number linked to your Telegram account.');

            return response()->json(['ok' => true]);
        }

        $challenge = TelegramRegistrationChallenge::verifyContact($senderId, $phone);
        if (! $challenge) {
            $this->sendMessage($chatId, 'This Telegram phone verification link has expired. Return to YeneBid and start verification again.');

            return response()->json(['ok' => true]);
        }

        $message = ($challenge['purpose'] ?? '') === 'profile_phone_change'
            ? 'Phone verified. Return to YeneBid and save the matching number to continue changing your mobile number.'
            : 'Phone verified. Return to the YeneBid registration page to finish creating your account.';
        $this->sendMessage($chatId, $message);

        return response()->json(['ok' => true]);
    }

    private function requestContact(string $telegramId, string $chatId, string $token): JsonResponse
    {
        $challenge = TelegramRegistrationChallenge::find($token);
        if (! $challenge || ($challenge['status'] ?? '') !== 'pending') {
            Log::notice('Telegram phone challenge rejected.', [
                'reason' => 'missing_expired_or_already_used',
                'challenge_reference' => substr(hash('sha256', $token), 0, 12),
            ]);
            $this->sendMessage($chatId, 'This Telegram phone verification link is invalid or expired. Return to YeneBid and start verification again.');

            return response()->json(['ok' => true]);
        }
        if (! hash_equals((string) ($challenge['telegram_id'] ?? ''), $telegramId)) {
            Log::notice('Telegram phone challenge rejected.', [
                'reason' => 'different_telegram_account',
                'challenge_reference' => substr(hash('sha256', $token), 0, 12),
            ]);
            $this->sendMessage($chatId, 'This verification was started for a different Telegram account. Switch to the Telegram account linked to your YeneBid profile and start verification again.');

            return response()->json(['ok' => true]);
        }

        $isProfileChange = ($challenge['purpose'] ?? '') === TelegramRegistrationChallenge::PURPOSE_PROFILE_PHONE_CHANGE;
        $sent = $this->sendMessage(
            $chatId,
            $isProfileChange
                ? 'To change your YeneBid mobile number, share the phone number linked to this Telegram account.'
                : 'To finish registering with YeneBid, share the phone number linked to this Telegram account.',
            [
                'keyboard' => [[[
                    'text' => 'Share my phone number',
                    'request_contact' => true,
                ]]],
                'resize_keyboard' => true,
                'one_time_keyboard' => true,
            ],
        );

        if (! $sent) {
            TelegramRegistrationChallenge::forget($token);

            return response()->json(['ok' => false], 500);
        }

        return response()->json(['ok' => true]);
    }

    private function sendMessage(string $chatId, string $text, ?array $replyMarkup = null): bool
    {
        $token = (string) config('services.telegram.bot_token');
        if ($token === '') {
            return false;
        }

        try {
            $response = Http::asJson()->timeout(10)->post(
                'https://api.telegram.org/bot'.$token.'/sendMessage',
                array_filter([
                    'chat_id' => $chatId,
                    'text' => $text,
                    'reply_markup' => $replyMarkup,
                ], fn ($value) => $value !== null),
            );

            return $response->successful() && $response->json('ok') === true;
        } catch (Throwable $exception) {
            Log::warning('Telegram registration contact message failed.', [
                'exception' => class_basename($exception),
            ]);

            return false;
        }
    }
}

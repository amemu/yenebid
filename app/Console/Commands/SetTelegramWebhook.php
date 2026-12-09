<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Throwable;

class SetTelegramWebhook extends Command
{
    protected $signature = 'telegram:set-webhook {--force : Replace an existing webhook URL}';

    protected $description = 'Configure Telegram contact verification webhook';

    public function handle(): int
    {
        $token = (string) config('services.telegram.bot_token');
        $secret = (string) config('services.telegram.webhook_secret');
        $url = rtrim((string) config('app.url'), '/').'/webhooks/telegram/contact';

        if ($token === '' || ! preg_match('/^[A-Za-z0-9_-]{32,256}$/', $secret)) {
            $this->error('Set the Telegram bot token and a 32–256 character webhook secret in .env first.');

            return self::FAILURE;
        }

        try {
            $baseUrl = 'https://api.telegram.org/bot'.$token;
            $info = Http::timeout(15)->get($baseUrl.'/getWebhookInfo');
            if (! $info->successful() || $info->json('ok') !== true) {
                $this->error('Could not check the current Telegram webhook. No changes were made.');

                return self::FAILURE;
            }

            $currentUrl = (string) $info->json('result.url', '');
            if ($currentUrl !== '' && $currentUrl !== $url && ! $this->option('force')) {
                $this->error('This bot already has a different webhook. Review it and use --force only if replacing it is intended.');

                return self::FAILURE;
            }

            $result = Http::asForm()->timeout(15)->post($baseUrl.'/setWebhook', [
                'url' => $url,
                'secret_token' => $secret,
                'allowed_updates' => json_encode(['message'], JSON_THROW_ON_ERROR),
            ]);

            if (! $result->successful() || $result->json('ok') !== true) {
                $this->error('Telegram did not accept the webhook configuration. Check the HTTPS URL and bot settings.');

                return self::FAILURE;
            }
        } catch (Throwable) {
            $this->error('Telegram webhook configuration failed. Check server connectivity and try again.');

            return self::FAILURE;
        }

        $this->info('Telegram contact verification webhook configured.');

        return self::SUCCESS;
    }
}

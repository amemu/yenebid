<?php

namespace App\Services;

use App\Models\PlatformNotification;
use App\Models\WebPushSubscription;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Psr7\HttpFactory;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use Throwable;

class WebPushNotificationService
{
    public function send(PlatformNotification $notification): void
    {
        $publicKey = (string) config('webpush.public_key');
        $privateKey = (string) config('webpush.private_key');
        $subject = (string) config('webpush.subject');

        if ($publicKey === '' || $privateKey === '' || $subject === '') {
            return;
        }

        if (! Schema::hasTable('web_push_subscriptions')) {
            return;
        }

        $subscriptions = WebPushSubscription::query()
            ->where('user_id', $notification->user_id)
            ->latest('id')
            ->limit(3)
            ->get();

        if ($subscriptions->isEmpty()) {
            return;
        }

        try {
            $factory = new HttpFactory;
            $webPush = new WebPush([
                'VAPID' => [
                    'subject' => $subject,
                    'publicKey' => $publicKey,
                    'privateKey' => $privateKey,
                ],
            ], [
                'TTL' => 300,
                'urgency' => 'normal',
            ], new GuzzleClient([
                'connect_timeout' => 1,
                'timeout' => 2.5,
                'verify' => true,
                'allow_redirects' => false,
            ]), $factory, $factory);
        } catch (Throwable $exception) {
            Log::warning('Web push client could not be initialized.', [
                'notification_id' => $notification->id,
                'exception' => get_class($exception),
            ]);

            return;
        }

        $payload = json_encode([
            'id' => $notification->id,
            'title' => $notification->title,
            'body' => $notification->body,
            'url' => $notification->data['url'] ?? '/notifications',
            'unreadCount' => PlatformNotification::query()
                ->where('user_id', $notification->user_id)
                ->whereNull('read_at')
                ->count(),
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        if (! is_string($payload)) {
            return;
        }

        foreach ($subscriptions as $subscriptionRecord) {
            try {
                $report = $webPush->sendOneNotification(Subscription::create([
                    'endpoint' => $subscriptionRecord->endpoint,
                    'keys' => [
                        'p256dh' => $subscriptionRecord->public_key,
                        'auth' => $subscriptionRecord->auth_token,
                    ],
                ]), $payload);

                if ($report->isSubscriptionExpired()) {
                    $subscriptionRecord->delete();
                } elseif ($response = $report->getResponse()) {
                    $status = $response->getStatusCode();
                    if ($status < 200 || $status >= 300) {
                        Log::warning('Web push provider did not accept a notification.', [
                            'notification_id' => $notification->id,
                            'subscription_id' => $subscriptionRecord->id,
                            'http_status' => $status,
                        ]);
                    }
                }
            } catch (Throwable $exception) {
                // Do not log push endpoints or raw provider responses.
                Log::warning('Web push delivery failed.', [
                    'notification_id' => $notification->id,
                    'subscription_id' => $subscriptionRecord->id,
                    'exception' => get_class($exception),
                ]);
            }
        }
    }
}

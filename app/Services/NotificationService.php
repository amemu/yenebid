<?php

namespace App\Services;

use App\Mail\TransactionalMail;
use App\Models\NotificationLog;
use App\Models\PlatformNotification;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

class NotificationService
{
    public function send(User $user, string $type, string $title, string $body, ?string $url = null, array $data = []): void
    {
        DB::afterCommit(function () use ($user, $type, $title, $body, $url, $data): void {
            $notification = PlatformNotification::query()->create([
                'user_id' => $user->id,
                'type' => $type,
                'title' => $title,
                'body' => $body,
                'data' => array_filter(array_merge($data, ['url' => $url])),
            ]);

            app()->terminating(function () use ($notification): void {
                try {
                    app(WebPushNotificationService::class)->send($notification);
                } catch (Throwable $exception) {
                    report($exception);
                }
            });

            if (blank($user->email)) {
                NotificationLog::query()->create([
                    'notification_id' => $notification->id,
                    'channel' => 'in_app',
                    'status' => 'sent',
                    'sent_at' => now(),
                ]);

                return;
            }

            try {
                Mail::to($user->email)->send(new TransactionalMail($title, $body, $url));
                NotificationLog::query()->create([
                    'notification_id' => $notification->id,
                    'channel' => 'mail',
                    'status' => 'sent',
                    'sent_at' => now(),
                ]);
            } catch (Throwable $exception) {
                NotificationLog::query()->create([
                    'notification_id' => $notification->id,
                    'channel' => 'mail',
                    'status' => 'failed',
                    'error' => $exception->getMessage(),
                    'sent_at' => now(),
                ]);
                report($exception);
            }
        });
    }
}

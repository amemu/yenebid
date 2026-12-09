<?php

namespace App\Services;

use App\Models\ApplicationErrorLog;
use App\Models\PaymentTransaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Throwable;

class ApplicationErrorLogger
{
    public function record(Throwable $exception, Request $request): void
    {
        if (! Schema::hasTable('application_error_logs')) {
            return;
        }

        $routePayment = $request->route('payment');
        $payment = $routePayment instanceof PaymentTransaction ? $routePayment : null;
        $path = (string) $request->path();
        $module = match (true) {
            str_contains($path, 'payment'), str_contains($path, 'wallet') => 'payments',
            str_contains($path, 'auction'), str_contains($path, 'bid') => 'auctions',
            str_contains($path, 'telegram'), str_contains($path, 'login'), str_contains($path, 'register') => 'authentication',
            str_contains($path, 'admin') => 'admin',
            default => 'application',
        };
        $url = preg_replace(
            '#/(reset-password|password/reset|email/verify)/[^/]+#i',
            '/$1/[REDACTED]',
            $request->url(),
        ) ?? $request->url();

        ApplicationErrorLog::query()->create([
            'exception_class' => $exception::class,
            'severity' => $exception instanceof \Error ? 'error' : 'exception',
            'module' => $module,
            'provider' => $payment?->method?->driver,
            'payment_reference' => $payment?->reference,
            'participant_id' => $request->user()?->id,
            'request_url' => $this->sanitize($url, 2048),
            'message' => $this->sanitize($exception->getMessage(), 6000),
            'stack_trace' => $this->sanitize($exception->getTraceAsString(), 60000),
            'occurred_at' => now(),
        ]);
    }

    private function sanitize(string $value, int $maxLength): string
    {
        $value = preg_replace(
            '/((?:secret(?:_key)?|webhook_secret|password|token|authorization|api[_-]?key|otp_code)\s*["\'=:]+\s*)[^,\s"\']+/i',
            '$1[REDACTED]',
            $value,
        ) ?? $value;
        $value = preg_replace('/\b\d{8,12}:[A-Za-z0-9_-]{30,}\b/', '[REDACTED_TELEGRAM_TOKEN]', $value) ?? $value;
        $value = preg_replace('/\bBearer\s+[A-Za-z0-9._~+\/=-]+/i', 'Bearer [REDACTED]', $value) ?? $value;

        return mb_substr($value, 0, $maxLength);
    }
}

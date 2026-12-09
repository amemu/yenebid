<?php

namespace App\Services\Payments;

use App\Models\PaymentTransaction;

class SandboxDriver implements PaymentDriver
{
    public function code(): string
    {
        return 'sandbox';
    }

    public function initialize(PaymentTransaction $payment): array
    {
        return [
            'redirect_url' => route('payments.sandbox.checkout', $payment),
            'provider_reference' => null,
        ];
    }

    public function verify(PaymentTransaction $payment, array $payload = []): array
    {
        $confirmed = ($payload['sandbox_confirmed'] ?? false) === true
            && ($payload['checkout_token'] ?? null) === $payment->checkout_token;

        return [
            'status' => $confirmed ? 'success' : 'pending',
            'provider_reference' => $confirmed ? 'sandbox-'.$payment->reference : null,
            'charged_amount' => $confirmed ? (string) $payment->charged_amount : null,
            'currency' => $payment->currency,
            'raw' => ['driver' => 'sandbox', 'confirmed' => $confirmed],
        ];
    }
}

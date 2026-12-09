<?php

namespace App\Services\Payments;

use App\Models\PaymentTransaction;

class ManualDriver implements PaymentDriver
{
    public function code(): string
    {
        return 'manual';
    }

    public function initialize(PaymentTransaction $payment): array
    {
        return [
            'redirect_url' => route('wallet.deposits.instructions', $payment),
            'provider_reference' => null,
        ];
    }

    public function verify(PaymentTransaction $payment, array $payload = []): array
    {
        $approved = ($payload['admin_approved'] ?? false) === true;

        return [
            'status' => $approved ? 'success' : 'pending_review',
            'provider_reference' => $payload['provider_reference'] ?? $payment->provider_reference,
            'charged_amount' => (string) $payment->charged_amount,
            'currency' => $payment->currency,
            'raw' => ['driver' => 'manual'],
        ];
    }
}

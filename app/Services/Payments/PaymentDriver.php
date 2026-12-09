<?php

namespace App\Services\Payments;

use App\Models\PaymentTransaction;

interface PaymentDriver
{
    public function code(): string;

    /**
     * @return array{redirect_url: ?string, provider_reference: ?string}
     */
    public function initialize(PaymentTransaction $payment): array;

    /**
     * @return array{status: string, provider_reference: ?string, charged_amount: ?string, currency: ?string, raw: array<string, mixed>}
     */
    public function verify(PaymentTransaction $payment, array $payload = []): array;
}

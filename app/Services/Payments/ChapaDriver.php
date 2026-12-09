<?php

namespace App\Services\Payments;

use App\Exceptions\AuctionRuleException;
use App\Models\PaymentTransaction;
use Illuminate\Support\Facades\Http;

class ChapaDriver implements PaymentDriver
{
    public function code(): string
    {
        return 'chapa';
    }

    public function initialize(PaymentTransaction $payment): array
    {
        $secret = config('santim.chapa.secret');

        if (! is_string($secret) || $secret === '') {
            throw new AuctionRuleException('Chapa is not configured. Add the merchant secret in the server environment before enabling this method.');
        }

        $user = $payment->user;
        $names = preg_split('/\s+/', trim($user->name)) ?: ['Customer'];

        $response = Http::withToken($secret)
            ->acceptJson()
            ->post(config('santim.chapa.base_url').'/transaction/initialize', [
                'amount' => (string) $payment->charged_amount,
                'currency' => $payment->currency,
                'email' => $user->email,
                'first_name' => $names[0],
                'last_name' => $names[1] ?? 'Customer',
                'tx_ref' => $payment->reference,
                'callback_url' => route('payments.chapa.webhook'),
                'return_url' => route('wallet.deposits.return', $payment),
                'customization' => [
                    'title' => '5Santim wallet',
                    'description' => 'Wallet deposit '.$payment->reference,
                ],
            ]);

        if (! $response->successful() || empty($response->json('data.checkout_url'))) {
            throw new AuctionRuleException('The payment provider did not accept this deposit. No wallet credit was made.');
        }

        return [
            'redirect_url' => $response->json('data.checkout_url'),
            'provider_reference' => $response->json('data.tx_ref') ?? $payment->reference,
        ];
    }

    public function verify(PaymentTransaction $payment, array $payload = []): array
    {
        $secret = config('santim.chapa.secret');

        if (! is_string($secret) || $secret === '') {
            throw new AuctionRuleException('Chapa verification is unavailable because the merchant secret is missing.');
        }

        $response = Http::withToken($secret)
            ->acceptJson()
            ->get(config('santim.chapa.base_url').'/transaction/verify/'.urlencode($payment->reference));

        $data = $response->json('data') ?? [];
        $status = strtolower((string) ($data['status'] ?? 'failed'));

        return [
            'status' => $status === 'success' ? 'success' : ($status === 'pending' ? 'pending' : 'failed'),
            'provider_reference' => $data['reference'] ?? $data['tx_ref'] ?? null,
            'charged_amount' => isset($data['amount']) ? number_format((float) $data['amount'], 2, '.', '') : null,
            'currency' => $data['currency'] ?? null,
            'raw' => is_array($data) ? $data : [],
        ];
    }
}

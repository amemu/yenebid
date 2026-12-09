<?php

namespace App\Services\Payments;

use App\Exceptions\AuctionRuleException;
use App\Models\PaymentTransaction;
use App\Support\ArifPaySettings;
use App\Support\EthiopianPhone;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Throwable;

class ArifPayDriver implements PaymentDriver
{
    /**
     * Direct C2B wallet rails documented by ArifPay.
     *
     * @var array<string, array{name: string, path: string}>
     */
    private const WALLETS = [
        'TELEBIRR_USSD' => ['name' => 'Telebirr', 'path' => '/api/checkout/telebirr-ussd/transfer/direct'],
        'CBE' => ['name' => 'CBE Birr', 'path' => '/api/checkout/v2/cbe/direct/transfer'],
        'MPESA' => ['name' => 'M-Pesa', 'path' => '/api/checkout/mpesa/transfer/direct'],
        'BOA' => ['name' => 'Bank of Abyssinia', 'path' => '/api/checkout/boa-ussd/direct/payment'],
        'AWASH_WALLET' => ['name' => 'Awash Wallet', 'path' => '/api/checkout/awash/direct/transfer'],
    ];

    public function code(): string
    {
        return 'arifpay';
    }

    /**
     * @return list<array{name: string, payment_type: string}>
     */
    public function wallets(): array
    {
        return collect(self::WALLETS)
            ->map(fn (array $wallet, string $type): array => [
                'name' => $wallet['name'],
                'payment_type' => $type,
            ])
            ->values()
            ->all();
    }

    public function initialize(PaymentTransaction $payment): array
    {
        $type = strtoupper((string) ($payment->payload['payment_type'] ?? ''));
        $wallet = self::WALLETS[$type] ?? null;
        if (! $wallet) {
            throw new AuctionRuleException('Choose an ArifPay wallet that is currently supported.');
        }

        $user = $payment->user;
        try {
            $phone = preg_replace('/\D+/', '', EthiopianPhone::normalize((string) ($payment->payload['phone'] ?? $user->phone)));
        } catch (ValidationException $exception) {
            throw new AuctionRuleException('Enter a valid Ethiopian mobile number for ArifPay.');
        }

        if ($type === 'MPESA' && ! preg_match('/^2517\d{8}$/', (string) $phone)) {
            throw new AuctionRuleException('M-Pesa requires a phone number starting with 2517 followed by eight digits.');
        }

        $nonce = (string) ($payment->payload['arifpay_nonce'] ?? '');
        if ($nonce === '') {
            $nonce = '5s-'.str_replace('-', '', (string) $payment->idempotency_key);
            $payment->payload = array_merge($payment->payload ?? [], ['arifpay_nonce' => $nonce]);
            $payment->save();
        }

        $callbackUrl = route('payments.arifpay.webhook');
        $checkoutPayload = [
            'nonce' => $nonce,
            'amount' => (float) $payment->charged_amount,
            'items' => [[
                'name' => (string) ($payment->payload['item_label'] ?? '5Santim wallet deposit'),
                'quantity' => 1,
                'price' => (float) $payment->charged_amount,
                'description' => 'Wallet deposit '.$payment->reference,
            ]],
            'successUrl' => route('wallet.deposits.return', $payment),
            'errorUrl' => route('wallet.deposits.return', $payment),
            'cancelUrl' => route('wallet.deposits.return', $payment),
            'notifyUrl' => $callbackUrl,
            'phone' => $phone,
            'email' => $user->email ?: 'noreply@'.parse_url((string) config('app.url'), PHP_URL_HOST),
            'expireDate' => $type === 'BOA'
                ? now(config('app.timezone'))->addMinutes(15)->format('Y-m-d\TH:i:s')
                : now('UTC')->addMinutes(15)->format('Y-m-d\TH:i:s\Z'),
            'lang' => 'EN',
        ];
        $sessionId = '';

        if ($type === 'BOA' && ArifPaySettings::baseUrl() === 'https://gateway.arifpay.org') {
            // The sandbox exposes a one-shot BOA endpoint that accepts the full
            // checkout body.
            $response = $this->send('post', '/api/sandbox/c2b/boa/direct/transfer', $checkoutPayload);
        } else {
            // BOA USSD uses the same full payment-detail request as direct
            // Telebirr; it does not create a checkout session first.
            $response = $this->send('post', $wallet['path'], $checkoutPayload);
        }

        $sessionId = $this->sessionIdFrom($response) ?: $sessionId;

        if ($type === 'BOA' && $response->serverError() && $sessionId !== '') {
            return $this->pendingStart($payment, $sessionId, $type, $wallet['name']);
        }

        if ($type === 'BOA' && $sessionId !== '' && $response->successful() && $this->isBoaHtmlHandoff($response)) {
            $this->rememberSession($payment, $sessionId, $type, $wallet['name']);
            Cache::put('arifpay.boa.handoff.'.$payment->id, $response->body(), now()->addMinutes(15));

            return [
                'redirect_url' => route('wallet.deposits.arifpay.boa-handoff', $payment),
                'provider_reference' => $sessionId,
                'raw' => [
                    'sessionId' => $sessionId,
                    'transactionStatus' => 'PENDING',
                    'message' => 'Continue to Bank of Abyssinia to authorize the payment.',
                ],
            ];
        }

        if ($type === 'BOA' && $sessionId !== '' && $response->successful()) {
            $formHandoff = $this->boaFormHandoff($response);
            if ($formHandoff !== null) {
                $transferReference = $this->formFieldValue($formHandoff['fields'], 'reference_number');

                if ($formHandoff['action'] !== null) {
                    $html = $this->renderBoaFormHandoff($formHandoff['action'], $formHandoff['fields']);
                    if ($html !== null) {
                        $this->rememberSession($payment, $sessionId, $type, $wallet['name']);
                        Cache::put('arifpay.boa.handoff.'.$payment->id, $html, now()->addMinutes(15));

                        return [
                            'redirect_url' => route('wallet.deposits.arifpay.boa-handoff', $payment),
                            'provider_reference' => $sessionId,
                            'raw' => array_filter([
                                'sessionId' => $sessionId,
                                'transactionStatus' => 'PENDING',
                                'message' => 'Continue to Bank of Abyssinia to authorize the payment.',
                                'arifpay_transfer_reference' => $transferReference,
                            ], fn ($value) => $value !== null),
                        ];
                    }
                }

                return $this->pendingStart(
                    $payment,
                    $sessionId,
                    $type,
                    $wallet['name'],
                    'ArifPay returned BOA payment form data without a usable HTTPS action URL. This deposit remains pending; check its status before retrying.',
                    array_filter(['arifpay_transfer_reference' => $transferReference], fn ($value) => $value !== null),
                );
            }
        }

        if ($response->failed() || $response->json('error') !== false || $sessionId === '') {
            throw new AuctionRuleException($this->rejectionMessage(
                $response,
                $type === 'BOA' ? 'Bank of Abyssinia payment' : 'wallet transfer',
            ));
        }

        $this->rememberSession($payment, $sessionId, $type, $wallet['name']);

        return [
            'redirect_url' => null,
            'provider_reference' => $sessionId,
            'raw' => [
                'sessionId' => $sessionId,
                'message' => is_string($response->json('msg')) ? $response->json('msg') : null,
                'transactionStatus' => $response->json('data.transaction.transactionStatus'),
            ],
        ];
    }

    private function isBoaHtmlHandoff($response): bool
    {
        $contentType = strtolower((string) $response->header('Content-Type'));
        $body = ltrim((string) $response->body());

        return str_contains($contentType, 'text/html')
            || preg_match('/^(?:<!doctype html|<html\b|<form\b|<!--)/i', $body) === 1;
    }

    /**
     * ArifPay may wrap a BOA form request as {headers, body} JSON instead of
     * returning the documented HTML body. Only submit it when the response
     * includes an explicit, secure form action.
     *
     * @return array{action: ?string, fields: array<string, mixed>}|null
     */
    private function boaFormHandoff($response): ?array
    {
        $payload = $response->json();
        if (! is_array($payload) || ! is_array($payload['headers'] ?? null) || ! is_array($payload['body'] ?? null)) {
            return null;
        }

        $contentType = '';
        foreach ($payload['headers'] as $name => $value) {
            if (strtolower((string) $name) === 'content-type') {
                $contentType = strtolower(is_array($value) ? (string) reset($value) : (string) $value);
                break;
            }
        }
        if (! str_contains($contentType, 'application/x-www-form-urlencoded')) {
            return null;
        }

        $action = $this->boaFormAction($payload);

        return [
            'action' => $action,
            'fields' => $payload['body'],
        ];
    }

    private function boaFormAction(array $payload): ?string
    {
        $actionKeys = ['formAction', 'form_action', 'actionUrl', 'action_url', 'postUrl', 'post_url'];
        $sources = [$payload];
        if (is_array($payload['data'] ?? null)) {
            $sources[] = $payload['data'];
        }

        foreach ($sources as $source) {
            foreach ($actionKeys as $key) {
                $url = $source[$key] ?? null;
                if (is_string($url) && $this->isSafeBoaActionUrl($url)) {
                    return trim($url);
                }
            }
        }

        foreach (($payload['headers'] ?? []) as $name => $value) {
            if (strtolower((string) $name) !== 'location') {
                continue;
            }
            $url = is_array($value) ? (string) reset($value) : (string) $value;
            if ($this->isSafeBoaActionUrl($url)) {
                return trim($url);
            }
        }

        return null;
    }

    private function isSafeBoaActionUrl(string $url): bool
    {
        if ($url === '' || strlen($url) > 2048 || preg_match('/[\x00-\x20\x7f]/', $url)) {
            return false;
        }

        $parts = parse_url($url);
        if (! is_array($parts)
            || strtolower((string) ($parts['scheme'] ?? '')) !== 'https'
            || blank($parts['host'] ?? null)
            || isset($parts['user'])
            || isset($parts['pass'])
            || filter_var((string) $parts['host'], FILTER_VALIDATE_IP)) {
            return false;
        }

        return filter_var($url, FILTER_VALIDATE_URL) !== false;
    }

    private function renderBoaFormHandoff(string $action, array $fields): ?string
    {
        $inputs = '';
        foreach ($fields as $name => $values) {
            if (! is_string($name) || $name === '') {
                continue;
            }
            foreach (is_array($values) ? $values : [$values] as $value) {
                if (! is_scalar($value)) {
                    continue;
                }
                $inputs .= '<input type="hidden" name="'.htmlspecialchars($name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'" value="'.htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'">';
            }
        }
        if ($inputs === '') {
            return null;
        }

        $escapedAction = htmlspecialchars($action, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        return '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Continue to Bank of Abyssinia</title></head><body><main><p>Redirecting securely to Bank of Abyssinia…</p><form id="boa-handoff" method="post" enctype="application/x-www-form-urlencoded" action="'.$escapedAction.'">'.$inputs.'<noscript><button type="submit">Continue to Bank of Abyssinia</button></noscript></form></main><script>document.getElementById("boa-handoff").submit();</script></body></html>';
    }

    private function formFieldValue(array $fields, string $name): ?string
    {
        $value = $fields[$name] ?? null;
        if (is_array($value)) {
            $value = reset($value);
        }

        return is_scalar($value) ? (string) $value : null;
    }

    private function sessionIdFrom($response): string
    {
        $data = $response->json('data');
        $transaction = is_array($data['transaction'] ?? null) ? $data['transaction'] : [];
        $checkoutSession = is_array($transaction['checkoutSession'] ?? null) ? $transaction['checkoutSession'] : [];
        $sessionId = is_array($data) ? (string) ($data['sessionId']
            ?? $data['uuid']
            ?? $checkoutSession['uuid']
            ?? $checkoutSession['sessionId']
            ?? '') : '';

        if ($sessionId === '') {
            $sessionId = $this->sessionIdFromHtml((string) $response->body());
        }

        return preg_match('/^[A-Za-z0-9._:-]{1,160}$/D', $sessionId) === 1 ? $sessionId : '';
    }

    private function sessionIdFromHtml(string $body): string
    {
        if (! preg_match('/<input\b/i', $body)) {
            return '';
        }

        $previousErrors = libxml_use_internal_errors(true);
        try {
            $document = new \DOMDocument;
            if (! $document->loadHTML($body, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
                return '';
            }

            $xpath = new \DOMXPath($document);
            $inputs = $xpath->query('//input[translate(@name, "SESSIONID", "sessionid")="sessionid" or translate(@name, "UUID", "uuid")="uuid"]');
            foreach ($inputs ?: [] as $input) {
                $value = trim($input->getAttribute('value'));
                if (preg_match('/^[A-Za-z0-9._:-]{1,160}$/D', $value) === 1) {
                    return $value;
                }
            }

            return '';
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrors);
        }
    }

    private function rememberSession(PaymentTransaction $payment, string $sessionId, string $type, string $walletName): void
    {
        $payment->provider_reference = $sessionId;
        $payment->payload = array_merge($payment->payload ?? [], [
            'arifpay_session_id' => $sessionId,
            'arifpay_payment_type' => $type,
            'institution_name' => $walletName,
        ]);
        $payment->save();
    }

    private function pendingStart(
        PaymentTransaction $payment,
        string $sessionId,
        string $type,
        string $walletName,
        ?string $userMessage = null,
        array $extraRaw = [],
    ): array
    {
        $this->rememberSession($payment, $sessionId, $type, $walletName);
        $message = $userMessage ?? 'ArifPay has not confirmed the Bank of Abyssinia authorization. This deposit remains pending; check status before retrying.';
        $raw = array_merge([
            'sessionId' => $sessionId,
            'transactionStatus' => 'PENDING',
            'message' => $message,
        ], $extraRaw);
        if ($type === 'BOA') {
            $raw['user_message'] = $message;
        }

        return [
            'redirect_url' => null,
            'provider_reference' => $sessionId,
            'raw' => $raw,
        ];
    }

    private function rejectionMessage($response, string $stage): string
    {
        $detail = $response->json('msg');
        $body = trim((string) $response->body());
        $contentType = strtolower((string) $response->header('Content-Type'));

        if (! is_string($detail) || trim($detail) === '') {
            if ($body !== '' && (str_contains($contentType, 'text/html')
                || preg_match('/<\s*\/?\s*[a-z][^>]*>/i', $body) === 1)) {
                return "ArifPay returned an HTML error page while starting the {$stage} (HTTP {$response->status()}). Check the ArifPay gateway response and merchant access.";
            }

            $detail = $body;
        }

        $detail = html_entity_decode(strip_tags($detail), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $detail = preg_replace('/(?:\+?251|0)?[79]\d{8}/u', '[phone]', $detail) ?? $detail;
        $detail = preg_replace('/\s+/u', ' ', trim($detail)) ?? trim($detail);

        return $detail !== ''
            ? 'ArifPay rejected the '.$stage.' request (HTTP '.$response->status().'): '.mb_substr($detail, 0, 180)
            : 'ArifPay did not confirm the '.$stage.' request (HTTP '.$response->status().').';
    }

    public function verify(PaymentTransaction $payment, array $payload = []): array
    {
        $sessionId = (string) ($payment->payload['arifpay_session_id'] ?? '');
        if ($sessionId === '') {
            return [
                'status' => 'pending',
                'provider_reference' => null,
                'charged_amount' => null,
                'currency' => $payment->currency,
                'raw' => ['message' => 'Missing ArifPay session reference.'],
            ];
        }

        // ArifPay recommends verifying by session ID. This endpoint returns a
        // raw array of transaction projections (unlike the checkout-session
        // endpoint's { error, msg, data } envelope).
        $response = $this->send('get', '/api/verify/transaction', ['uuid' => $sessionId]);
        $rows = $response->json();
        if ($response->failed() || ! is_array($rows)) {
            throw new AuctionRuleException('ArifPay could not verify this wallet payment. Check again before retrying.');
        }

        // Some deployments may wrap the projection list; support that without
        // ever accepting an uncorrelated transaction.
        if (isset($rows['data']) && is_array($rows['data'])) {
            $rows = $rows['data'];
        }

        $data = collect($rows)
            ->filter(fn ($row) => is_array($row))
            ->first(fn (array $row) => (string) ($row['session'] ?? $row['uuid'] ?? $row['sessionId'] ?? '') === $sessionId);

        // An empty result can be temporary. Keep the payment pending so a
        // later poll/webhook can verify it; never infer success from a redirect.
        if (! is_array($data)) {
            return [
                'status' => 'pending',
                'provider_reference' => null,
                'charged_amount' => null,
                'currency' => config('santim.currency', 'ETB'),
                'raw' => ['sessionId' => $sessionId, 'message' => 'ArifPay has no transaction projection for this session yet.'],
            ];
        }

        $transaction = is_array($data['transaction'] ?? null) ? $data['transaction'] : [];
        $status = strtoupper((string) ($transaction['transactionStatus'] ?? $data['transactionStatus'] ?? $data['status'] ?? 'PENDING'));
        $mapped = match ($status) {
            'SUCCESS' => 'success',
            'FAILED', 'CANCELLED', 'CANCELED', 'EXPIRED' => 'failed',
            default => 'pending',
        };
        $amount = $transaction['amount'] ?? $data['amount'] ?? $data['totalAmount'] ?? null;
        $currency = strtoupper((string) ($data['currency'] ?? $transaction['currency'] ?? config('santim.currency', 'ETB')));
        $failureMessage = $mapped === 'failed'
            ? 'ArifPay reports this payment as '.$status.'. Your 5Santim wallet was not credited. If your bank deducted funds, contact support with the deposit reference before retrying.'
            : null;

        return [
            'status' => $mapped,
            'session_reference' => $sessionId,
            'provider_reference' => (string) ($transaction['transactionId'] ?? $data['transactionId'] ?? $sessionId),
            'charged_amount' => is_numeric($amount) ? number_format((float) $amount, 2, '.', '') : null,
            'currency' => $currency,
            'raw' => [
                'sessionId' => $sessionId,
                'transactionId' => $transaction['transactionId'] ?? $data['transactionId'] ?? null,
                'transactionStatus' => $status,
                'amount' => $amount,
                'currency' => $currency,
                'message' => $failureMessage ?? (is_string($response->json('msg')) ? $response->json('msg') : null),
            ],
        ];
    }

    private function send(string $method, string $path, array $data = [])
    {
        $key = ArifPaySettings::apiKey();
        if (! filled($key)) {
            throw new AuctionRuleException('ArifPay cannot be used until its API key is saved in admin.');
        }

        try {
            $request = Http::baseUrl(ArifPaySettings::baseUrl())
                ->acceptJson()
                ->asJson()
                ->withHeaders(['x-arifpay-key' => $key])
                ->connectTimeout(10)
                ->timeout(30);

            return $method === 'get'
                ? $request->get($path, $data)
                : $request->post($path, $data);
        } catch (ConnectionException $exception) {
            $reason = strtolower($exception->getMessage());
            if (str_contains($reason, 'timed out') || str_contains($reason, 'timeout')) {
                throw new AuctionRuleException('ArifPay did not respond before the connection timed out. Check payment status before retrying.');
            }

            throw new AuctionRuleException('ArifPay could not be reached securely. Check the server connection and payment status before retrying.');
        } catch (AuctionRuleException $exception) {
            throw $exception;
        } catch (Throwable) {
            throw new AuctionRuleException('ArifPay could not complete the request. Check payment status before retrying.');
        }
    }
}

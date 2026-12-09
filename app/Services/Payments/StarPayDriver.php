<?php

namespace App\Services\Payments;

use App\Exceptions\AuctionRuleException;
use App\Models\PaymentTransaction;
use App\Support\StarPaySettings;
use App\Support\EthiopianPhone;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Http\Client\Response;
use Throwable;

class StarPayDriver implements PaymentDriver
{
    private const PREFERRED_INSTITUTION_ORDER = [
        'telebirr',
        'dashetaa',
        'cbe',
        'mpesa',
        'abysetaa',
        'nibietaa',
    ];

    public function code(): string
    {
        return 'starpay';
    }

    public function initialize(PaymentTransaction $payment): array
    {
        $payload = $payment->payload ?? [];
        $swiftCode = (string) ($payload['swift_code'] ?? '');

        if ($swiftCode === '') {
            throw new AuctionRuleException('Choose a StarPay wallet or bank before starting the deposit.');
        }
        $institution = collect($this->institutions())->firstWhere('swift_code', $swiftCode);
        if (! $institution) {
            throw new AuctionRuleException('This StarPay wallet is unavailable. Refresh the wallet list and choose again.');
        }
        $availableTypes = $institution['initiation_types'] ?? [$institution['initiation_type']];
        $requestedType = strtoupper(trim((string) ($payload['payment_initiation_type'] ?? '')));
        if ($requestedType !== '' && ! in_array($requestedType, $availableTypes, true)) {
            throw new AuctionRuleException('That payment option is no longer supported by the selected wallet. Choose an available option and try again.');
        }
        $initiationType = $requestedType !== '' ? $requestedType : ($availableTypes[0] ?? '');
        if ($initiationType === '') {
            throw new AuctionRuleException('This StarPay wallet has no supported payment option.');
        }
        $callbackType = (string) ($institution['callback_type'] ?? '');
        $payment->payload = array_merge($payload, [
            'payment_initiation_type' => $initiationType,
            'institution_name' => $institution['name'],
            'callback_type' => $callbackType,
        ]);
        $payment->save();

        $user = $payment->user;
        $phone = $this->normalizePhone((string) ($payload['phone'] ?? $user->phone));

        if ($phone === '') {
            throw new AuctionRuleException('A verified mobile number is required for StarPay deposits.');
        }

        $amount = (float) $payment->charged_amount;
        if ($amount <= 0 || ! is_finite($amount)) {
            throw new AuctionRuleException('Enter a valid positive StarPay payment amount.');
        }
        if ($payment->currency !== 'ETB') {
            throw new AuctionRuleException('StarPay deposits must use ETB.');
        }
        $messageId = $initiationType === 'OTP' ? bin2hex(random_bytes(48)) : null;
        $headers = $messageId !== null ? ['x-message-id' => $messageId] : [];
        $response = $this->send('post', '/initiate-payment', [
            'customer' => [
                'fullName' => $user->name ?: 'Walk-in Customer',
                'phoneNumber' => $phone,
                'email' => $user->email ?: 'noreply@'.parse_url((string) config('app.url'), PHP_URL_HOST),
            ],
            'amount' => $amount,
            'paymentInitiationType' => $initiationType,
            'items' => [[
                'productId' => StarPaySettings::productId(),
                'quantity' => 1,
                'itemName' => 'santim',
                'unit_price' => $amount,
            ]],
            'customerVat' => StarPaySettings::customerVat(),
            'swift_code' => $swiftCode,
            // APP_URL may be a public HTTPS tunnel even when the browser uses localhost.
            'callbackURL' => rtrim((string) config('app.url'), '/').route('payments.starpay.webhook', [], false),
            'currency' => $payment->currency ?: 'ETB',
        ], $headers);

        $this->assertResponse($response);

        $billRef = (string) ($response->json('data.billRef')
            ?: $response->json('data.bill_ref')
            ?: $response->json('data.billRefNo')
            ?: $response->json('data.bill_ref_no')
            ?: '');

        if ($billRef === '') {
            throw new AuctionRuleException('StarPay did not return a bill reference. Your wallet was not credited.');
        }

        return [
            'redirect_url' => null,
            'provider_reference' => $billRef,
            'raw' => $response->json() ?? [],
            'message_id' => $response->json('data.messageId') ?: $messageId,
        ];
    }

    public function verify(PaymentTransaction $payment, array $payload = []): array
    {
        $billRef = (string) $payment->provider_reference;

        if ($billRef === '') {
            return [
                'status' => 'pending',
                'provider_reference' => null,
                'charged_amount' => null,
                'currency' => $payment->currency,
                'raw' => ['message' => 'Missing StarPay bill reference.'],
            ];
        }

        $response = $this->send('post', '/check-txn', [
            'billRefNo' => $billRef,
        ]);
        $this->assertResponse($response);

        $data = $response->json('data') ?? [];
        return $this->verifiedData($payment, is_array($data) ? $data : []);
    }

    private function verifiedData(PaymentTransaction $payment, array $data): array
    {
        $billRef = (string) $payment->provider_reference;
        $returnedBillRef = (string) ($data['billRefNo']
            ?? $data['bill_ref']
            ?? $data['billRef']
            ?? $data['bill_ref_no']
            ?? '');
        if ($returnedBillRef !== $billRef) {
            throw new AuctionRuleException('StarPay returned a different bill reference. No funds were credited; please contact support.');
        }
        $status = strtoupper((string) ($data['status'] ?? 'UNPAID'));

        $mapped = match (true) {
            in_array($status, ['PAID', 'SETTLED', 'SUCCESS', 'SUCCEEDED'], true) => 'success',
            in_array($status, ['FAILED', 'CANCELLED', 'CANCELED', 'EXPIRED'], true) => 'failed',
            default => 'pending',
        };

        $amount = $data['amount'] ?? $data['paidAmount'] ?? null;
        if (is_numeric($amount)) {
            $amount = number_format((float) $amount, 2, '.', '');
        } else {
            $amount = null;
        }

        return [
            'status' => $mapped,
            'provider_reference' => $returnedBillRef,
            'charged_amount' => $amount,
            // ERP collections are ETB; the documented status reply may omit currency.
            'currency' => (string) ($data['currency'] ?? 'ETB'),
            'raw' => array_intersect_key($data, array_flip([
                'billRefNo', 'bill_ref', 'billRef', 'bill_ref_no', 'status',
                'amount', 'paidAmount', 'currency', 'message',
            ])),
        ];
    }

    /**
     * @return list<array{id: string, name: string, swift_code: string, logo: ?string, ussd: bool, otp: bool, push: bool, bill: bool, callback_type: string, initiation_type: string, initiation_types: list<string>}>
     */
    public function institutions(bool $refresh = false): array
    {
        $secret = $this->secret();

        $key = 'starpay.institutions.ussd.'.hash('sha256', StarPaySettings::baseUrl().'|'.$secret);
        try {
            $cache = Cache::store('file');
            if ($refresh) {
                $cache->forget($key);
            }

            return $this->orderInstitutions(
                $cache->remember($key, now()->addMinutes(10), fn () => $this->fetchInstitutions()),
            );
        } catch (AuctionRuleException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            // A missing database-cache table or unwritable file cache must not
            // prevent the wallet picker from reaching the provider.
            report($exception);

            return $this->orderInstitutions($this->fetchInstitutions());
        }
    }

    /**
     * @return list<array{id: string, name: string, swift_code: string, logo: ?string, ussd: bool, otp: bool, push: bool, bill: bool, callback_type: string, initiation_type: string, initiation_types: list<string>}>
     */
    private function fetchInstitutions(): array
    {
        $response = $this->send('get', '/get-institutions');
        $this->assertResponse($response);

        $rows = $response->json('data') ?? [];

        return collect(is_array($rows) ? $rows : [])
            ->filter(fn ($row) => is_array($row))
            ->map(function (array $row): array {
                $types = $this->getPaymentOptions($row);

                return [
                    'id' => (string) ($row['id'] ?? ''),
                    'name' => (string) ($row['institutionName'] ?? 'Wallet'),
                    'swift_code' => (string) ($row['swiftCode'] ?? ''),
                    'logo' => isset($row['logo']) && str_starts_with((string) $row['logo'], 'https://') ? (string) $row['logo'] : null,
                    'ussd' => (bool) ($row['ussdPayment'] ?? false),
                    'otp' => (bool) ($row['otpPayment'] ?? false),
                    'push' => (bool) ($row['pushPayment'] ?? false),
                    'bill' => (bool) ($row['billPayment'] ?? false),
                    'callback_type' => (string) ($row['ussdCallbackType'] ?? ''),
                    'initiation_type' => $types[0] ?? '',
                    'initiation_types' => $types,
                ];
            })
            ->filter(fn (array $row) => $row['swift_code'] !== '' && $row['initiation_types'] !== [])
            ->values()
            ->all();
    }

    /**
     * @param  list<array{id: string, name: string, swift_code: string, logo: ?string, ussd: bool, otp: bool, push: bool, bill: bool, callback_type: string, initiation_type: string, initiation_types: list<string>}>  $institutions
     * @return list<array{id: string, name: string, swift_code: string, logo: ?string, ussd: bool, otp: bool, push: bool, bill: bool, callback_type: string, initiation_type: string, initiation_types: list<string>}>
     */
    private function orderInstitutions(array $institutions): array
    {
        return collect($institutions)
            ->sortBy(function (array $row): int {
                $rank = array_search(
                    strtolower(trim($row['swift_code'])),
                    self::PREFERRED_INSTITUTION_ORDER,
                    true,
                );

                return $rank === false ? count(self::PREFERRED_INSTITUTION_ORDER) : $rank;
            })
            ->values()
            ->all();
    }

    /**
     * This checkout is USSD_PUSH only. Bill-only, OTP-only and in-app-only
     * institutions need separate flows and must not be offered as USSD wallets.
     *
     * @return list<string>
     */
    public function getPaymentOptions(array $institution): array
    {
        return filter_var($institution['ussdPayment'] ?? false, FILTER_VALIDATE_BOOLEAN)
            ? ['USSD_PUSH'] : [];
    }

    public function verifyWebhookSignature(string $rawBody, string $timestamp, string $signature): bool
    {
        $secret = (string) (StarPaySettings::webhookSecret() ?? '');
        if ($secret === '' || $timestamp === '' || $signature === '') {
            return false;
        }
        if (! preg_match('/^\d{10}(?:\d{3})?$/', $timestamp) || ! preg_match('/^[a-fA-F0-9]{64}$/', $signature)) {
            return false;
        }
        $seconds = strlen($timestamp) === 13 ? (int) floor((int) $timestamp / 1000) : (int) $timestamp;
        if (abs(now()->timestamp - $seconds) > 300) {
            return false;
        }

        $expected = hash_hmac('sha256', $timestamp.'.'.$rawBody, $secret);

        return hash_equals($expected, strtolower($signature));
    }

    public function confirmOtp(PaymentTransaction $payment, string $code): array
    {
        if (($payment->payload['payment_initiation_type'] ?? '') !== 'OTP' || blank($payment->provider_reference)) {
            throw new AuctionRuleException('This payment does not require a StarPay OTP.');
        }
        $headers = filled($payment->payload['message_id'] ?? null)
            ? ['x-message-id' => $payment->payload['message_id']] : [];
        $response = $this->send('post', '/verify-otp-payment', [
            'billRefNo' => $payment->provider_reference,
            'otpCode' => $code,
        ], $headers);
        $this->assertResponse($response);

        return $this->verifiedData($payment, (array) $response->json('data', []));
    }

    private function send(string $method, string $path, array $data = [], array $headers = []): Response
    {
        try {
            return $this->client($this->secret())->withHeaders($headers)->{$method}($path, $data);
        } catch (\Illuminate\Validation\ValidationException | AuctionRuleException $exception) {
            throw $exception;
        } catch (ConnectionException $exception) {
            // Keep raw transport details server-side; they can contain request or host data.
            $reason = strtolower($exception->getMessage());
            if (str_contains($reason, 'certificate') || str_contains($reason, 'ssl') || str_contains($reason, 'tls')) {
                throw new AuctionRuleException('StarPay could not establish a secure connection because certificate validation failed. Ask the hosting provider to check the server CA certificates, then check payment status before retrying.');
            }
            if (str_contains($reason, 'timed out') || str_contains($reason, 'timeout')) {
                throw new AuctionRuleException('StarPay did not respond before the connection timed out. Check payment status before retrying.');
            }

            throw new AuctionRuleException('StarPay could not be reached. Check server connectivity and payment status before retrying.');
        } catch (Throwable) {
            // Never expose raw exceptions because they may include request data.
            throw new AuctionRuleException('StarPay could not complete the request. Check payment status before retrying.');
        }
    }

    private function assertResponse(Response $response): void
    {
        if ($response->successful() && is_array($response->json()) && $response->json('status') === 'success') {
            return;
        }
        $message = match ($response->status()) {
            401 => 'StarPay rejected the API key. Check that the saved key matches sandbox or live mode.',
            403 => 'StarPay API access is denied. Confirm API Gateway and ERP/Direct API access are enabled for this merchant.',
            404 => 'StarPay could not find the ERP endpoint. Check the saved API base URL and merchant ERP/Direct API access.',
            429 => 'StarPay is busy. Wait briefly before checking or trying again.',
            400, 422 => 'StarPay rejected the payment details. Check the merchant Product ID, phone number, selected wallet, or payment OTP.',
            500 => 'StarPay returned an internal error. No payment success has been confirmed; check payment status before retrying.',
            418 => $this->isHtmlResponse($response)
                ? 'StarPay gateway blocked this API request and returned an HTML page instead of an ERP response. Ask StarPay to confirm production ERP access and whether your server outbound IP needs allowlisting; check payment status before retrying.'
                : 'StarPay returned HTTP 418, which is not documented in its ERP API. Confirm your live merchant, Product ID, and wallet-channel setup with StarPay; check payment status before retrying.',
            default => 'StarPay could not complete this request. No payment success has been confirmed.',
        };
        $providerDetail = $this->safeProviderDetail($response);
        if ($providerDetail !== null) {
            $message .= ' Provider detail: '.$providerDetail;
        }
        throw new AuctionRuleException($message.' (HTTP '.$response->status().')');
    }

    private function safeProviderDetail(Response $response): ?string
    {
        if ($this->isHtmlResponse($response)) {
            $body = $response->body();

            return str_contains($body, '访问被拦截') || preg_match('/access.{0,30}blocked/i', $body) === 1
                ? 'access-block page (HTML), not a StarPay ERP response'
                : 'HTML gateway page, not a StarPay ERP response';
        }

        if (in_array($response->status(), [418, 500], true)) {
            $code = $response->json('error.code') ?? $response->json('code');
            $detail = $response->json('error.message')
                ?? $response->json('message');
            if (! is_string($detail) || trim($detail) === '') {
                $body = trim(strip_tags($response->body()));
                $detail = $body !== '' ? $body : null;
            }
            if (is_string($detail)) {
                $detail = $this->validUtf8($detail);
            }

            $parts = [];
            if (is_string($code) && preg_match('/^[A-Za-z0-9_.-]{1,60}$/', $code)) {
                $parts[] = 'provider code '.$code;
            }
            if (is_string($detail) && trim($detail) !== '') {
                $detail = preg_replace('/\s+/', ' ', strip_tags($detail)) ?? '';
                $detail = preg_replace('/(?:\+?251)?[79]\d{8}|0[79]\d{8}/', '[phone]', $detail) ?? '';
                $detail = preg_replace('/[\w.+-]+@[\w.-]+\.[A-Za-z]{2,}/', '[email]', $detail) ?? '';
                $detail = preg_replace('/[A-Za-z0-9+\/_=-]{32,}/', '[redacted]', $detail) ?? '';
                $detail = trim(substr($detail, 0, 140));
                if ($detail !== '') {
                    $parts[] = $detail;
                }
            }

            return $parts !== [] ? implode(' · ', $parts) : null;
        }

        if (! in_array($response->status(), [400, 418, 422], true)) {
            return null;
        }

        // StarPay nests provider diagnostics in error.message; sanitize before displaying.
        $detail = $response->json('error.message')
            ?? $response->json('message')
            ?? $response->json('error');
        if (! is_string($detail) || trim($detail) === '') {
            $body = trim(strip_tags($response->body()));
            $detail = $body !== '' ? $body : null;
        }
        $code = $response->json('error.code');
        if (! is_string($detail) || trim($detail) === '') {
            $detail = null;
        }
        if (is_string($detail)) {
            $detail = $this->validUtf8($detail);
        }
        if ($detail === null && ! is_string($code)) {
            return null;
        }

        $parts = [];
        if (is_string($code) && preg_match('/^[A-Za-z0-9_.-]{1,60}$/', $code)) {
            $parts[] = 'code '.$code;
        }
        if (is_string($detail)) {
            $detail = preg_replace('/\s+/', ' ', strip_tags($detail)) ?? '';
            $detail = preg_replace('/(?:\+?251)?[79]\d{8}|0[79]\d{8}/', '[phone]', $detail) ?? '';
            $detail = preg_replace('/[\w.+-]+@[\w.-]+\.[A-Za-z]{2,}/', '[email]', $detail) ?? '';
            $detail = preg_replace('/[A-Za-z0-9+\/_=-]{32,}/', '[redacted]', $detail) ?? '';
            $detail = trim(substr($detail, 0, 140));
            if ($detail !== '') {
                $parts[] = $detail;
            }
        }

        return $parts !== [] ? implode(' · ', $parts) : null;
    }

    private function isHtmlResponse(Response $response): bool
    {
        $contentType = strtolower((string) $response->header('Content-Type'));
        $bodyStart = ltrim($response->body());

        return str_contains($contentType, 'text/html')
            || preg_match('/^(?:<!doctype\s+html|<html\b|<style\b)/i', $bodyStart) === 1;
    }

    private function validUtf8(string $value): string
    {
        $encoded = json_encode($value, JSON_INVALID_UTF8_SUBSTITUTE);
        $decoded = is_string($encoded) ? json_decode($encoded) : null;

        return is_string($decoded) ? $decoded : '';
    }

    private function secret(): string
    {
        $secret = StarPaySettings::secret();
        if (! is_string($secret) || $secret === '') {
            throw new AuctionRuleException('StarPay is not configured. Add the secret key in Admin → Payment methods.');
        }

        return $secret;
    }

    private function client(string $secret): PendingRequest
    {
        $request = Http::baseUrl(StarPaySettings::baseUrl())
            ->acceptJson()
            ->asJson()
            ->connectTimeout(5)
            ->timeout(15)
            ->withOptions(['verify' => true, 'allow_redirects' => false])
            ->withHeaders([
                'x-api-secret' => $secret,
            ]);

        return $request;
    }

    private function normalizePhone(string $phone): string
    {
        return EthiopianPhone::normalize($phone);
    }

}

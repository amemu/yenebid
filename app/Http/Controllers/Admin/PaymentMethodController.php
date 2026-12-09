<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PaymentMethod;
use App\Services\AuditLogger;
use App\Support\StarPaySettings;
use App\Support\ArifPaySettings;
use App\Services\Payments\StarPayDriver;
use App\Exceptions\AuctionRuleException;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class PaymentMethodController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index()
    {
        return view('admin.finance.payment-methods', [
            'methods' => PaymentMethod::query()->orderBy('name')->get(),
            'drivers' => $this->drivers(),
        ]);
    }

    public function updateStarPay(Request $request)
    {
        $data = $request->validate([
            'secret_key' => ['nullable', 'string', 'max:500'],
            'webhook_secret' => ['nullable', 'string', 'max:500'],
            'base_url' => ['nullable', 'url', 'max:255'],
            'product_id' => ['nullable', 'string', 'max:120', 'regex:/^[A-Za-z0-9_.-]+$/'],
            'customer_vat' => ['nullable', 'numeric', 'min:0', 'max:1'],
        ]);
        if (filled($data['base_url'] ?? null)) {
            $data['base_url'] = StarPaySettings::normalizeBaseUrl($data['base_url']);
        }

        if (
            blank($data['secret_key'] ?? null)
            && blank($data['webhook_secret'] ?? null)
            && blank($data['base_url'] ?? null)
            && blank($data['product_id'] ?? null)
            && ! isset($data['customer_vat'])
        ) {
            throw ValidationException::withMessages([
                'secret_key' => 'Enter at least one StarPay setting to update.',
            ]);
        }

        StarPaySettings::put(
            $data['secret_key'] ?? null,
            $data['webhook_secret'] ?? null,
            $data['base_url'] ?? null,
            $data['product_id'] ?? null,
            isset($data['customer_vat']) ? (float) $data['customer_vat'] : null,
        );

        $this->audit->log('starpay.settings_updated', null, [], [
            'secret_updated' => filled($data['secret_key'] ?? null),
            'webhook_updated' => filled($data['webhook_secret'] ?? null),
            'base_url' => StarPaySettings::baseUrl(),
            'product_id' => StarPaySettings::productId(),
            'customer_vat' => StarPaySettings::customerVat(),
        ], $request->user());

        return back()->with('success', 'StarPay credentials saved. Leave a field blank to keep the current value.');
    }

    public function testStarPay(StarPayDriver $driver)
    {
        try {
            $items = $driver->institutions(true);
        } catch (AuctionRuleException $exception) {
            return back()->with('error', $exception->getMessage());
        } catch (Throwable $exception) {
            report($exception);

            return back()->with('error', 'The StarPay connection test failed because of a server error. Your admin session was not changed. Check the application error log for details.');
        }

        if ($items === []) {
            return back()->with('error', 'StarPay responded but returned no wallets with supported payment options. Confirm merchant ERP access.');
        }

        return back()->with('success', 'StarPay connection works: '.count($items).' payment wallets available. This test does not create or charge a payment.');
    }

    public function updateArifPay(Request $request)
    {
        $data = $request->validate([
            'api_key' => ['nullable', 'string', 'max:1000'],
            'base_url' => ['nullable', 'url', 'max:255'],
        ]);
        if (filled($data['base_url'] ?? null)) {
            $data['base_url'] = ArifPaySettings::normalizeBaseUrl($data['base_url']);
        }

        if (blank($data['api_key'] ?? null) && blank($data['base_url'] ?? null)) {
            throw ValidationException::withMessages([
                'api_key' => 'Enter an ArifPay API key or base URL to update.',
            ]);
        }

        ArifPaySettings::put($data['api_key'] ?? null, $data['base_url'] ?? null);
        $this->audit->log('arifpay.settings_updated', null, [], [
            'api_key_updated' => filled($data['api_key'] ?? null),
            'base_url' => ArifPaySettings::baseUrl(),
        ], $request->user());

        return back()->with('success', 'ArifPay settings saved. Leave the API key blank to keep the current value.');
    }

    public function create()
    {
        return view('admin.finance.payment-method-form', [
            'method' => new PaymentMethod([
                'enabled' => false,
                'fee_percent' => '0.0000',
                'fee_flat' => '0.00',
                'driver' => 'manual',
            ]),
            'drivers' => $this->drivers(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $this->assertDriverReady($data['driver'], $data['enabled']);

        $method = PaymentMethod::query()->create($data);
        $this->audit->log('payment_method.created', $method, [], $method->only(['code', 'name', 'driver', 'enabled']), $request->user());

        return redirect()->route('admin.payment-methods.index')->with('success', 'Payment method created.');
    }

    public function edit(PaymentMethod $paymentMethod)
    {
        return view('admin.finance.payment-method-form', [
            'method' => $paymentMethod,
            'drivers' => $this->drivers(),
            'starpay' => [
                'configured' => StarPaySettings::isConfigured(),
                'webhook_configured' => StarPaySettings::webhookConfigured(),
                'masked_secret' => StarPaySettings::maskedSecret(),
                'masked_webhook' => StarPaySettings::maskedWebhookSecret(),
                'base_url' => StarPaySettings::baseUrl(),
                'product_id' => StarPaySettings::productId(),
                'customer_vat' => StarPaySettings::customerVat(),
            ],
            'arifpay' => [
                'configured' => ArifPaySettings::isConfigured(),
                'masked_api_key' => ArifPaySettings::maskedApiKey(),
                'base_url' => ArifPaySettings::baseUrl(),
            ],
        ]);
    }

    public function update(Request $request, PaymentMethod $paymentMethod)
    {
        $data = $this->validated($request, $paymentMethod);
        $this->assertDriverReady($data['driver'], $data['enabled']);

        $before = $paymentMethod->only(['code', 'name', 'driver', 'enabled', 'fee_percent', 'fee_flat']);
        $paymentMethod->fill($data)->save();
        $this->audit->log(
            'payment_method.updated',
            $paymentMethod,
            $before,
            $paymentMethod->only(['code', 'name', 'driver', 'enabled', 'fee_percent', 'fee_flat']),
            $request->user(),
        );

        return redirect()->route('admin.payment-methods.index')->with('success', 'Payment method updated.');
    }

    public function toggle(Request $request, PaymentMethod $paymentMethod)
    {
        $enabled = ! $paymentMethod->enabled;
        $this->assertDriverReady($paymentMethod->driver, $enabled);

        $paymentMethod->enabled = $enabled;
        $paymentMethod->save();
        $this->audit->log(
            'payment_method.toggled',
            $paymentMethod,
            ['enabled' => ! $enabled],
            ['enabled' => $enabled],
            $request->user(),
        );

        return back()->with('success', $enabled
            ? $paymentMethod->name.' enabled for participant deposits.'
            : $paymentMethod->name.' disabled.');
    }

    /**
     * @return array{code: string, name: string, driver: string, enabled: bool, fee_percent: string, fee_flat: string, instructions: ?string}
     */
    private function validated(Request $request, ?PaymentMethod $method = null): array
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:40', 'alpha_dash', Rule::unique('payment_methods', 'code')->ignore($method?->id)],
            'name' => ['required', 'string', 'max:80'],
            'driver' => ['required', Rule::in(array_keys($this->drivers()))],
            'fee_percent' => ['required', 'numeric', 'min:0'],
            'fee_flat' => ['required', 'numeric', 'min:0'],
            'instructions' => ['nullable', 'string', 'max:2000'],
            'enabled' => ['nullable', 'boolean'],
        ]);

        return [
            'code' => strtolower($data['code']),
            'name' => $data['name'],
            'driver' => $data['driver'],
            'fee_percent' => $data['fee_percent'],
            'fee_flat' => $data['fee_flat'],
            'instructions' => $data['instructions'] ?? null,
            'enabled' => $request->boolean('enabled'),
        ];
    }

    private function assertDriverReady(string $driver, bool $enabled): void
    {
        if (! $enabled) {
            return;
        }

        if ($driver === 'sandbox' && ! app()->environment(['local', 'testing'])) {
            throw ValidationException::withMessages([
                'enabled' => 'Sandbox checkout stays disabled outside local development.',
            ]);
        }

        if ($driver === 'chapa' && ! config('santim.chapa.secret')) {
            throw ValidationException::withMessages([
                'enabled' => 'Set CHAPA_SECRET_KEY in the environment before enabling Chapa.',
            ]);
        }

        if ($driver === 'starpay' && ! StarPaySettings::isConfigured()) {
            throw ValidationException::withMessages([
                'enabled' => 'Save the StarPay secret key on this page before enabling StarPay.',
            ]);
        }

        if ($driver === 'arifpay' && ! ArifPaySettings::isConfigured()) {
            throw ValidationException::withMessages([
                'enabled' => 'Save the ArifPay API key on this page before enabling ArifPay.',
            ]);
        }
    }

    /**
     * @return array<string, string>
     */
    private function drivers(): array
    {
        return [
            'manual' => 'Bank transfer / manual',
            'chapa' => 'Chapa',
            'starpay' => 'StarPay (direct wallets)',
            'arifpay' => 'ArifPay (direct wallets)',
            'sandbox' => 'Sandbox (local only)',
        ];
    }
}

<section class="card space-y-5 p-5">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <p class="kicker">StarPay method settings</p>
            <h2 class="text-lg font-bold">StarPay Direct API configuration</h2>
            <p class="mt-1 max-w-2xl text-sm text-ink/55">Shared account settings for all StarPay payment methods. Leave either secret field blank to keep the saved value.</p>
        </div>
        <div class="text-right text-xs text-ink/55">
            <p>API secret: <strong>{{ $starpay['configured'] ? 'Configured' : 'Not set' }}</strong> · {{ $starpay['masked_secret'] }}</p>
            <p class="mt-1">Webhook secret: <strong>{{ $starpay['webhook_configured'] ? 'Configured' : 'Not set' }}</strong> · {{ $starpay['masked_webhook'] }}</p>
        </div>
    </div>
    <div class="rounded-2xl border border-accent/30 bg-accent/10 px-4 py-3 text-sm text-ink/75">
        Current gateway: <strong>{{ str_contains($starpay['base_url'], 'sandbox') ? 'Sandbox' : 'Live' }}</strong>.
        Confirm StarPay has activated the gateway and enabled ERP/Direct API access before switching to live.
    </div>

    <form class="grid gap-4 sm:grid-cols-2" method="POST" action="{{ route('admin.payment-methods.starpay', [], false) }}">
        @csrf
        @method('PUT')
        <div class="sm:col-span-2">
            <label class="label" for="starpay-secret">Secret key</label>
            <input id="starpay-secret" class="field font-mono text-sm" type="password" name="secret_key" autocomplete="new-password" placeholder="Leave blank to keep the saved secret">
        </div>
        <div class="sm:col-span-2">
            <label class="label" for="starpay-webhook-secret">Webhook secret code</label>
            <input id="starpay-webhook-secret" class="field font-mono text-sm" type="password" name="webhook_secret" autocomplete="new-password" placeholder="Leave blank to keep the saved webhook secret">
        </div>
        <div>
            <label class="label" for="starpay-base-url">API base URL</label>
            <input id="starpay-base-url" class="field" name="base_url" list="starpay-base-url-options" value="{{ old('base_url', $starpay['base_url']) }}" autocomplete="url">
            <datalist id="starpay-base-url-options">
                <option value="https://sandbox-api.starpayethiopia.com/v1/starpay-api/erp">Sandbox</option>
                <option value="https://api.starpayethiopia.com/v1/starpay-api/erp">Live</option>
            </datalist>
            <p class="mt-1 text-xs text-ink/50">Use the ERP base URL above. Do not append get-institutions or initiate-payment.</p>
        </div>
        <div>
            <label class="label" for="starpay-product-id">Default product ID</label>
            <input id="starpay-product-id" class="field" name="product_id" maxlength="120" value="{{ old('product_id', $starpay['product_id']) }}" required>
        </div>
        <div>
            <label class="label" for="starpay-customer-vat">VAT rate</label>
            <input id="starpay-customer-vat" class="field" type="number" name="customer_vat" min="0" max="1" step="0.0001" value="{{ old('customer_vat', $starpay['customer_vat']) }}" required>
            <p class="mt-1 text-xs text-ink/50">Decimal rate: 0.03 means 3%. It is sent to StarPay; your deposit amount is not increased here.</p>
        </div>
        <div class="sm:col-span-2">
            <p class="mb-3 break-all text-xs text-ink/50">Configure this callback in StarPay: <code>{{ rtrim((string) config('app.url'), '/') . route('payments.starpay.webhook', [], false) }}</code></p>
            <button class="btn btn-primary" type="submit">Save StarPay settings</button>
        </div>
    </form>

    <div class="border-t border-line pt-4">
        <h3 class="font-bold">Test saved configuration</h3>
        <p class="mt-1 text-sm text-ink/55">Runs the provider connection test using the currently saved settings. Save changes above before testing.</p>
        <form class="mt-3" method="POST" action="{{ route('admin.payment-methods.starpay.test', [], false) }}">
            @csrf
            <button class="btn btn-ghost" type="submit">Test saved StarPay settings</button>
        </form>
    </div>
</section>

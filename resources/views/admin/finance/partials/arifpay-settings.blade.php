<section class="card mt-6 space-y-5 p-5">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <p class="kicker">ArifPay method settings</p>
            <h2 class="text-lg font-bold">ArifPay Direct API configuration</h2>
            <p class="mt-1 max-w-2xl text-sm text-ink/55">The API key is encrypted when saved. Do not paste it into chat or store it in application code.</p>
        </div>
        <p class="text-right text-xs text-ink/55">API key: <strong>{{ $arifpay['configured'] ? 'Configured' : 'Not set' }}</strong> · {{ $arifpay['masked_api_key'] }}</p>
    </div>

    <div class="rounded-2xl border border-accent/30 bg-accent/10 px-4 py-3 text-sm text-ink/75">
        Direct wallet requests go to ArifPay’s documented C2B endpoints. Wallet credit happens only after the server verifies a successful transaction.
        Confirm your merchant is approved for production before selecting the live gateway.
    </div>

    <form class="grid gap-4 sm:grid-cols-2" method="POST" action="{{ route('admin.payment-methods.arifpay', [], false) }}">
        @csrf
        @method('PUT')
        <div class="sm:col-span-2">
            <label class="label" for="arifpay-api-key">API key</label>
            <input id="arifpay-api-key" class="field font-mono text-sm" type="password" name="api_key" autocomplete="new-password" placeholder="Leave blank to keep the saved key">
        </div>
        <div>
            <label class="label" for="arifpay-base-url">API base URL</label>
            <select id="arifpay-base-url" class="field" name="base_url">
                <option value="">Keep current URL ({{ $arifpay['base_url'] }})</option>
                <option value="https://gateway.arifpay.org" @selected(old('base_url', $arifpay['base_url']) === 'https://gateway.arifpay.org')>Sandbox — gateway.arifpay.org</option>
                <option value="https://gateway.arifpay.net" @selected(old('base_url', $arifpay['base_url']) === 'https://gateway.arifpay.net')>Production — gateway.arifpay.net</option>
            </select>
        </div>
        <div class="flex items-end">
            <button class="btn btn-primary" type="submit">Save ArifPay settings</button>
        </div>
    </form>
    <p class="text-xs text-ink/50">Use ArifPay’s merchant dashboard to obtain the API key. The sandbox gateway is the default until you select production.</p>
</section>

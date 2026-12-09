<div
    x-data="fundWalletModal({
        depositUrl: @js(route('wallet.deposit.store')),
        institutionsUrl: @js(route('wallet.starpay.institutions', [], false)),
        arifpayWalletsUrl: @js(route('wallet.arifpay.wallets', [], false)),
        walletLogos: @js([
            'TELEBIRR_USSD' => asset('images/wallets/arifpay-telebirr.webp'),
            'CBE' => asset('images/wallets/arifpay-cbe-birr.webp'),
            'MPESA' => asset('images/wallets/arifpay-mpesa.webp'),
            'BOA' => asset('images/wallets/arifpay-bank-of-abyssinia.webp'),
            'AWASH_WALLET' => asset('images/wallets/arifpay-awash-wallet.webp'),
        ]),
        csrf: @js(csrf_token()),
        methods: @js($walletDepositMethods->map(fn ($method) => [
            'code' => $method->code,
            'name' => $method->name,
            'driver' => $method->driver,
            'instructions' => \Illuminate\Support\Str::limit($method->instructions ?: 'Deposit to your YeneBid wallet', 90),
            'fee_percent' => (string) $method->fee_percent,
            'fee_flat' => (string) $method->fee_flat,
        ])->values()),
        phone: @js(auth()->user()->phone),
        balance: @js((string) \Brick\Math\BigDecimal::of((string) ($navWallet?->available_balance ?? 0))->plus((string) ($navWallet?->bonus_balance ?? 0))),
    })"
    x-on:wallet-deposit-open.window="open()"
>
    <div
        class="fixed inset-0 z-[130] flex items-end justify-center bg-ink/50 p-4 sm:items-center"
        x-show="openModal"
        x-cloak
        @keydown.escape.window="close()"
    >
        <div class="absolute inset-0" @click="close()"></div>
        <div class="relative w-full max-w-2xl overflow-hidden rounded-[1.5rem] border border-line bg-white shadow-2xl" @click.stop>
            <div class="flex items-start justify-between gap-4 border-b border-line px-5 py-4">
                <div class="min-w-0">
                    <p class="text-xs font-semibold tracking-wide text-ink/50 uppercase">Fund wallet</p>
                    <h3 class="mt-1 text-lg font-bold" x-text="title"></h3>
                    <p class="mt-1 text-sm text-ink/55" x-text="subtitle"></p>
                </div>
                <button type="button" class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full border border-line text-ink/60 transition hover:bg-paper hover:text-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand" @click="close()" aria-label="Close deposit dialog" title="Close dialog">
                    <svg class="h-4 w-4" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">
                        <path d="m6 6 12 12M18 6 6 18"></path>
                    </svg>
                </button>
            </div>

            <div class="max-h-[min(78dvh,42rem)] space-y-3 overflow-y-auto px-4 py-3 sm:px-5 sm:py-4">
                <template x-if="step === 'unavailable'">
                    <div class="space-y-3">
                        <p class="rounded-2xl border border-amber-200 bg-amber-50 px-4 py-4 text-sm text-amber-950" x-text="error"></p>
                        <button type="button" class="btn btn-ghost w-full" @click="step = 'methods'; error = ''" x-show="methods.some(method => !['starpay', 'arifpay'].includes(method.driver))">See other payment methods</button>
                    </div>
                </template>
                <template x-if="step === 'methods'">
                    <div class="space-y-2">
                        <template x-for="method in methods.filter(method => !['starpay', 'arifpay'].includes(method.driver))" :key="method.code">
                            <button type="button" class="flex w-full items-start justify-between gap-3 rounded-2xl border border-line px-4 py-3 text-left hover:border-brand hover:bg-brand-soft/40" @click="selectMethod(method)">
                                <span><span class="block text-sm font-semibold text-ink" x-text="method.name"></span><span class="mt-0.5 block text-xs text-ink/50" x-text="method.instructions"></span></span>
                                <span class="shrink-0 text-xs font-semibold text-brand">Continue</span>
                            </button>
                        </template>
                        <p class="rounded-2xl bg-paper px-4 py-6 text-center text-sm text-ink/50" x-show="!methods.some(method => !['starpay', 'arifpay'].includes(method.driver))">No other payment methods are active.</p>
                    </div>
                </template>

                <template x-if="step === 'amount'">
                    <div class="space-y-3">
                        <div>
                            <label class="label">Amount to credit (ETB)</label>
                            <input class="field" type="number" min="1" step="0.01" x-model="amount" inputmode="decimal">
                        </div>
                        <template x-if="selected?.driver === 'manual'">
                            <div>
                                <label class="label">Bank transfer reference</label>
                                <input class="field" x-model="bankReference" placeholder="Bank reference">
                            </div>
                        </template>
                        <template x-if="selected?.driver === 'starpay'">
                            <div>
                                <label class="label">Mobile number registered to this wallet</label>
                                <input class="field" x-model="phone" placeholder="+2519…">
                            </div>
                        </template>
                        <template x-if="selected?.driver === 'arifpay'">
                            <div>
                                <label class="label" for="arifpay-phone-local">Mobile number registered to this wallet</label>
                                <div class="flex">
                                    <span class="inline-flex items-center rounded-l-2xl border border-r-0 border-line bg-paper px-3 text-sm font-semibold text-ink/70">+251</span>
                                    <input id="arifpay-phone-local" class="field w-full rounded-l-none" type="tel" x-model="arifpayPhoneLocal" @input="updateArifPayPhone($event.target.value)" inputmode="numeric" autocomplete="tel-national" :pattern="selectedInstitution?.payment_type === 'MPESA' ? '7[0-9]{8}' : '[79][0-9]{8}'" maxlength="9" minlength="9" placeholder="912345678" required>
                                </div>
                                <p class="mt-1 text-xs text-ink/50">Enter 9 digits starting with 7 or 9. M-Pesa numbers must start with 7.</p>
                            </div>
                        </template>
                        <div x-show="['starpay', 'arifpay'].includes(selected?.driver) && selectedInstitution" class="space-y-1.5 rounded-2xl border border-line bg-paper/60 p-3">
                            <p class="text-sm text-ink/65">Selected wallet: <strong class="text-ink" x-text="selectedInstitution?.name"></strong></p>
                            <p class="text-xs text-ink/50" x-text="selected?.driver === 'arifpay' ? 'Your wallet will be credited only after ArifPay confirms the payment. Never share your wallet PIN.' : 'Your wallet will be credited after StarPay confirms payment. You will not be asked for your wallet PIN.'"></p>
                        </div>
                        <p class="text-xs text-ink/50" x-show="!['starpay', 'arifpay'].includes(selected?.driver) && selected && feeAmount > 0" x-text="feeHint"></p>
                        <p class="text-sm text-rose-700" x-show="error" x-text="error"></p>
                    </div>
                </template>

                <template x-if="step === 'wallets'">
                    <div class="grid grid-cols-2 gap-2 sm:grid-cols-3">
                        <div class="col-span-full mb-1 flex gap-2" role="tablist" aria-label="Wallet payment provider" x-show="walletProviders.length > 1">
                            <template x-for="provider in walletProviders" :key="provider.code">
                                <button type="button" role="tab" class="min-h-11 flex-1 rounded-full border px-4 py-2 text-sm font-bold transition"
                                    :class="selected?.driver === provider.driver ? 'border-brand bg-brand text-white' : 'border-line bg-white text-ink/65 hover:bg-paper'"
                                    :aria-selected="(selected?.driver === provider.driver).toString()"
                                    @click="switchWalletProvider(provider)">
                                    <span x-text="provider.name"></span>
                                </button>
                            </template>
                        </div>
                        <p class="col-span-full text-sm text-ink/55" x-show="loadingInstitutions" x-text="`Loading ${selected?.name || 'wallet'} options…`"></p>
                        <template x-for="wallet in institutions" :key="wallet.swift_code">
                            <button type="button" class="flex min-h-28 min-w-0 flex-col items-start justify-between gap-1.5 rounded-2xl border border-line px-2.5 py-2 text-left hover:border-brand hover:bg-brand-soft/40 sm:px-3 sm:py-2.5" @click="chooseWallet(wallet)" :disabled="submitting">
                                <span class="flex min-w-0 items-start gap-2">
                                    <img x-show="wallet.logo" :src="wallet.logo" alt="" class="h-7 w-7 shrink-0 rounded-full border border-line bg-white p-0.5 object-contain">
                                    <span class="min-w-0">
                                        <span class="block line-clamp-2 text-xs font-semibold leading-tight text-ink" x-text="wallet.name"></span>
                                        <span class="mt-1 block truncate text-[10px] text-ink/45" x-text="wallet.swift_code"></span>
                                        <span class="mt-1 block line-clamp-2 text-[9px] leading-tight text-ink/45" x-text="walletSupport(wallet)"></span>
                                    </span>
                                </span>
                                <span class="rounded-full bg-brand-soft px-2 py-1 text-[10px] font-semibold text-brand">Choose</span>
                            </button>
                        </template>
                        <div x-show="error && !loadingInstitutions" class="col-span-full space-y-3 rounded-2xl border border-rose-200 bg-rose-50 p-4">
                            <p class="text-sm text-rose-800" x-text="error"></p>
                            <button type="button" class="btn btn-ghost" @click="retryInstitutions()" :disabled="loadingInstitutions" x-show="!institutions.length">Retry wallet list</button>
                            <button type="button" class="text-left text-xs font-semibold text-brand underline" @click="step = 'methods'; error = ''" x-show="methods.some(method => !['starpay', 'arifpay'].includes(method.driver))">Use another payment method</button>
                        </div>
                    </div>
                </template>

                <template x-if="step === 'paymentTypes'">
                    <div class="space-y-3">
                        <p class="text-sm text-ink/60">Choose one of the payment methods supported by <strong x-text="selectedInstitution?.name"></strong>.</p>
                        <template x-for="type in paymentOptions(selectedInstitution)" :key="type">
                            <button type="button" class="flex min-h-14 w-full items-center justify-between gap-3 rounded-2xl border border-line px-4 py-3 text-left hover:border-brand hover:bg-brand-soft/40" @click="choosePaymentType(type)">
                                <span>
                                    <span class="block text-sm font-semibold text-ink" x-text="paymentTypeLabel(type)"></span>
                                    <span class="mt-0.5 block text-xs text-ink/50" x-text="paymentTypeDescription(type)"></span>
                                </span>
                                <span class="shrink-0 text-xs font-semibold text-brand">Choose</span>
                            </button>
                        </template>
                        <p class="text-sm text-rose-700" x-show="error" x-text="error"></p>
                    </div>
                </template>

                <template x-if="step === 'otp'">
                    <div class="space-y-3">
                        <p class="text-sm text-ink/65">Enter the payment verification code requested by the provider. This code is sent directly and is not saved. Never enter your wallet PIN.</p>
                        <label class="label" for="deposit-otp">Payment verification code</label>
                        <input id="deposit-otp" class="field" type="text" inputmode="numeric" autocomplete="one-time-code" x-model="otpCode">
                        <p class="text-sm text-rose-700" x-show="error" x-text="error"></p>
                    </div>
                </template>

                <template x-if="step === 'waiting'">
                    <div class="space-y-3 text-center">
                        <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-brand-soft text-brand">
                            <svg class="h-6 w-6 animate-spin" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-opacity="0.25" stroke-width="3"></circle><path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="3" stroke-linecap="round"></path></svg>
                        </div>
                        <p class="text-sm font-semibold text-ink" x-text="paymentPrompt"></p>
                        <p class="text-sm text-ink/55">Deposit <span x-text="payment?.reference"></span> · <span x-text="selected?.driver === 'arifpay' ? 'ArifPay session' : 'StarPay bill'"></span> <span class="font-mono" x-text="payment?.provider_reference"></span></p>
                        <p class="text-sm font-semibold text-ink" x-show="payment?.charged_amount != null">Charged total: <span x-text="formatMoney(payment?.charged_amount)"></span></p>
                        <p class="text-xs text-ink/45" x-text="selectedInstitution?.name ? ('Wallet: ' + selectedInstitution.name) : ''"></p>
                        <p class="text-xs text-ink/55" x-text="selected?.driver === 'arifpay' && selectedInstitution?.payment_type === 'BOA' ? 'If the bank page did not open, check status and contact support before retrying. Never share your wallet PIN.' : (selected?.driver === 'arifpay' ? 'The wallet provider will confirm the result. YeneBid will credit your wallet only after server-side verification.' : (payment?.initiation_type === 'REFERENCE' ? 'Give this bill reference to your bank or follow its bill-payment instructions.' : (payment?.initiation_type === 'USSD_PUSH' ? 'Approve the USSD request on your phone.' : (payment?.initiation_type === 'IN_APP_PUSH' ? 'Approve the payment request in your wallet app.' : 'Follow the provider prompt on your phone.'))))"></p>
                        <p class="text-xs text-ink/50" x-show="pollBusy">Checking payment status…</p>
                        <p class="text-xs text-rose-700" x-show="pollError" x-text="pollError"></p>
                        <p class="text-sm text-rose-700" x-show="error" x-text="error"></p>
                    </div>
                </template>

                <template x-if="step === 'pending'">
                    <div class="space-y-3 text-center">
                        <p class="text-lg font-bold text-amber-800">Still awaiting provider confirmation</p>
                        <p class="text-sm text-ink/60" x-text="payment?.message || 'We have not marked this payment as failed. Check again or return later and use the payment reference.'"></p>
                        <p class="font-mono text-xs text-ink/50" x-text="payment?.reference"></p>
                        <p class="text-sm text-rose-700" x-show="pollError" x-text="pollError"></p>
                    </div>
                </template>

                <template x-if="step === 'success'">
                    <div class="space-y-2 text-center">
                        <p class="text-lg font-bold text-emerald-700">Deposit credited</p>
                        <p class="text-sm text-ink/60"><span x-text="formatMoney(payment?.amount)"></span> was added to your wallet.</p>
                    </div>
                </template>

                <template x-if="step === 'failed'">
                    <div class="space-y-2 text-center">
                        <p class="text-lg font-bold text-rose-700">Deposit failed</p>
                        <p class="text-sm text-ink/60" x-text="error || 'The payment was not completed. Your wallet was not credited.'"></p>
                    </div>
                </template>
            </div>

            <div class="border-t border-line px-3 py-3 sm:px-4">
                <div class="flex flex-nowrap gap-1.5 sm:gap-2">
                    <button type="button" class="btn btn-ghost min-w-0 flex-1 px-2 py-2 text-xs sm:px-3" @click="back()" x-show="['amount', 'failed', 'paymentTypes'].includes(step)" x-text="step === 'failed' ? 'Try again' : 'Back'"></button>
                    <button type="button" class="btn btn-primary min-w-0 flex-1 px-2 py-2 text-xs sm:px-3" @click="continueAmount()" x-show="step === 'amount'" :disabled="submitting">
                        <span x-text="submitting ? 'Starting payment…' : (selected?.driver === 'starpay' ? 'Confirm and pay' : 'Submit deposit')"></span>
                    </button>
                    <button type="button" class="btn btn-primary min-w-0 flex-1 px-2 py-2 text-xs sm:px-3" @click="submitOtp()" x-show="step === 'otp'" :disabled="submitting" x-text="submitting ? 'Verifying…' : 'Verify payment'"></button>
                    <button type="button" class="btn btn-ghost min-w-0 flex-1 px-2 py-2 text-xs sm:px-3" @click="stopProcess()" x-show="step === 'waiting'">Stop process</button>
                    <button type="button" class="btn btn-ghost min-w-0 flex-1 px-2 py-2 text-xs sm:px-3" @click="checkStatus()" x-show="step === 'pending'">Check status</button>
                    <button type="button" class="btn btn-accent min-w-0 flex-1 px-2 py-2 text-xs sm:px-3" @click="close()" x-show="step === 'success'">Done</button>
                </div>
            </div>
        </div>
    </div>
</div>

@extends('layouts.app')
@section('content')
@php
    $totalBiddingBalance = \Brick\Math\BigDecimal::of((string) $wallet->available_balance)
        ->plus((string) $wallet->bonus_balance)
        ->toScale(2);
    $sortLink = function (string $key, string $label) use ($sort, $dir): string {
        $nextDir = ($sort === $key && $dir === 'asc') ? 'desc' : 'asc';
        $href = request()->fullUrlWithQuery(['sort' => $key, 'dir' => $nextDir, 'page' => null]);
        $arrow = $sort === $key ? ($dir === 'asc' ? ' ↑' : ' ↓') : '';

        return '<a class="inline-flex items-center gap-1 hover:text-brand" href="'.e($href).'">'.e($label).e($arrow).'</a>';
    };
    $referenceSortLink = function (string $key, string $label) use ($referenceSort, $referenceDir): string {
        $nextDir = ($referenceSort === $key && $referenceDir === 'asc') ? 'desc' : 'asc';
        $href = request()->fullUrlWithQuery(['reference_sort' => $key, 'reference_dir' => $nextDir, 'reference_page' => null]);
        $arrow = $referenceSort === $key ? ($referenceDir === 'asc' ? ' ↑' : ' ↓') : '';

        return '<a class="inline-flex items-center gap-1 hover:text-brand" href="'.e($href).'">'.e($label).e($arrow).'</a>';
    };
@endphp
<div
    class="page-shell"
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
        methods: @js($paymentMethods->map(fn ($method) => [
            'code' => $method->code,
            'name' => $method->name,
            'driver' => $method->driver,
            'instructions' => \Illuminate\Support\Str::limit($method->instructions ?: 'Deposit to your YeneBid wallet', 90),
            'fee_percent' => (string) $method->fee_percent,
            'fee_flat' => (string) $method->fee_flat,
        ])->values()),
        phone: @js(auth()->user()->phone),
        cashBalance: @js((string) $wallet->available_balance),
        bonusBalance: @js((string) $wallet->bonus_balance),
        balance: @js((string) $totalBiddingBalance),
    })"
    x-on:wallet-deposit-open.window="open()"
>
    <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
        <div>
            <p class="kicker">Digital wallet</p>
            <h1 class="section-title" x-text="formatMoney(balance)">{{ money($totalBiddingBalance) }}</h1>
            <p class="mt-1 text-sm text-ink/55">Total available for bidding: cash plus bonus. Bonus funds remain separate and cannot be withdrawn.</p>
        </div>
        <button type="button" class="btn btn-accent w-full sm:w-auto" @click="open()">Fund wallet</button>
    </div>
    <div class="mb-6 grid gap-4 sm:grid-cols-2">
        <article class="stat-card"><p class="text-sm text-ink/55">Cash balance</p><p class="mt-2 text-2xl font-extrabold text-brand" x-text="formatMoney(cashBalance)">{{ money($wallet->available_balance) }}</p></article>
        <article class="stat-card stat-card-muted"><p class="text-sm text-ink/55">Bonus balance · bidding only</p><p class="mt-2 text-2xl font-extrabold text-brand" x-text="formatMoney(bonusBalance)">{{ money($wallet->bonus_balance) }}</p><a class="mt-2 inline-block text-sm font-semibold text-brand" href="{{ route('bonuses.index') }}">See active bonuses</a></article>
    </div>
    @include('partials.account-pills')

    <section class="card mt-6 mb-6 p-5">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div><h2 class="text-lg font-bold">Bonus balance history</h2><p class="mt-1 text-sm text-ink/55">Your latest 20 bonus records. Only unused, active bonus funds count toward your balance; original credits include amounts already used.</p></div>
            <a class="text-sm font-semibold text-brand" href="{{ route('bonuses.index') }}">Bonus rules</a>
        </div>
        <div class="mt-4 space-y-2" data-wallet-bonus-history>
            @include('account.partials.bonus-history')
        </div>
    </section>

    <div
        class="fixed inset-0 z-[80] flex items-end justify-center bg-ink/50 p-4 sm:items-center"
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
                        <button type="button" class="btn btn-ghost w-full" @click="step = 'methods'; error = ''" x-show="methods.some(method => method.driver !== 'starpay')">See other payment methods</button>
                    </div>
                </template>
                <template x-if="step === 'methods'">
                    <div class="space-y-2">
                        <template x-for="method in methods.filter(method => method.driver !== 'starpay')" :key="method.code">
                            <button type="button" class="flex w-full items-start justify-between gap-3 rounded-2xl border border-line px-4 py-3 text-left hover:border-brand hover:bg-brand-soft/40" @click="selectMethod(method)">
                                <span><span class="block text-sm font-semibold text-ink" x-text="method.name"></span><span class="mt-0.5 block text-xs text-ink/50" x-text="method.instructions"></span></span>
                                <span class="shrink-0 text-xs font-semibold text-brand">Continue</span>
                            </button>
                        </template>
                        <p class="rounded-2xl bg-paper px-4 py-6 text-center text-sm text-ink/50" x-show="!methods.some(method => method.driver !== 'starpay')">No other payment methods are active.</p>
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
                        <div x-show="selected?.driver === 'starpay' && selectedInstitution" class="space-y-1.5 rounded-2xl border border-line bg-paper/60 p-3">
                            <p class="text-sm text-ink/65">Selected wallet: <strong class="text-ink" x-text="selectedInstitution?.name"></strong></p>
                            <p class="text-xs text-ink/50">Your wallet will be credited after StarPay confirms payment. You will not be asked for your wallet PIN.</p>
                        </div>
                        <p class="text-xs text-ink/50" x-show="selected?.driver !== 'starpay' && selected && feeAmount > 0" x-text="feeHint"></p>
                        <p class="text-sm text-rose-700" x-show="error" x-text="error"></p>
                    </div>
                </template>

                <template x-if="step === 'wallets'">
                    <div class="grid grid-cols-2 gap-2 sm:grid-cols-3">
                        <p class="col-span-full text-sm text-ink/55" x-show="loadingInstitutions">Loading StarPay wallets…</p>
                        <template x-for="wallet in institutions" :key="wallet.swift_code">
                            <button
                                type="button"
                                class="flex min-h-32 min-w-0 flex-col items-start justify-between gap-2 rounded-2xl border border-line px-3 py-2.5 text-left hover:border-brand hover:bg-brand-soft/40"
                                @click="chooseWallet(wallet)"
                                :disabled="submitting"
                            >
                                <span class="flex min-w-0 items-start gap-2">
                                    <img x-show="wallet.logo" :src="wallet.logo" alt="" class="h-7 w-7 shrink-0 rounded-lg object-contain bg-paper">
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
                            <button type="button" class="text-left text-xs font-semibold text-brand underline" @click="step = 'methods'; error = ''" x-show="methods.some(method => method.driver !== 'starpay')">Use another payment method</button>
                        </div>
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
                            <svg class="h-6 w-6 animate-spin" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-opacity="0.25" stroke-width="3"/><path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg>
                        </div>
                        <p class="text-sm font-semibold text-ink" x-text="payment?.initiation_type === 'REFERENCE' ? 'Use the StarPay bill reference to complete payment' : (payment?.initiation_type === 'USSD_PUSH' ? 'Approve the USSD prompt on your phone' : (payment?.initiation_type === 'IN_APP_PUSH' ? 'Approve the request in your wallet app' : 'Approve the payment on your phone'))"></p>
                        <p class="text-sm text-ink/55">
                            Deposit <span x-text="payment?.reference"></span>
                            · StarPay bill <span class="font-mono" x-text="payment?.provider_reference"></span>
                        </p>
                        <p class="text-sm font-semibold text-ink" x-show="payment?.charged_amount != null">Charged total: <span x-text="formatMoney(payment?.charged_amount)"></span></p>
                        <p class="text-xs text-ink/45" x-text="selectedInstitution?.name ? ('Wallet: ' + selectedInstitution.name) : ''"></p>
                        <p class="text-xs text-ink/55" x-text="payment?.initiation_type === 'REFERENCE' ? 'Give this bill reference to your bank or follow its bill-payment instructions.' : (payment?.initiation_type === 'USSD_PUSH' ? 'Approve the USSD request on your phone.' : (payment?.initiation_type === 'IN_APP_PUSH' ? 'Approve the payment request in your wallet app.' : 'Follow the provider prompt on your phone.'))"></p>
                        <p class="text-xs text-ink/50" x-show="pollBusy">Checking payment status…</p>
                        <p class="text-xs text-rose-700" x-show="pollError" x-text="pollError"></p>
                        <p class="text-sm text-rose-700" x-show="error" x-text="error"></p>
                    </div>
                </template>

                <template x-if="step === 'pending'">
                    <div class="space-y-3 text-center">
                        <p class="text-lg font-bold text-amber-800">Still awaiting provider confirmation</p>
                        <p class="text-sm text-ink/60">We have not marked this payment as failed. Check again or return later and use the payment reference.</p>
                        <p class="font-mono text-xs text-ink/50" x-text="payment?.reference"></p>
                        <p class="text-sm text-rose-700" x-show="pollError" x-text="pollError"></p>
                    </div>
                </template>

                <template x-if="step === 'success'">
                    <div class="space-y-2 text-center">
                        <p class="text-lg font-bold text-emerald-700">Deposit credited</p>
                        <p class="text-sm text-ink/60">
                            <span x-text="formatMoney(payment?.amount)"></span> was added to your wallet.
                        </p>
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
                    <button type="button" class="btn btn-ghost min-w-0 flex-1 px-2 py-2 text-xs sm:px-3" @click="back()" x-show="['amount', 'failed'].includes(step)" x-text="step === 'failed' ? 'Try again' : 'Back'"></button>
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

    <section class="card mt-6 p-4 sm:p-5" x-data="{ activeTab: @js($activeTab) }">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="kicker">Wallet records</p>
                <h2 class="text-xl font-extrabold">Transactions and deposits</h2>
            </div>
            <form class="flex w-full gap-2 sm:w-auto" method="GET" action="{{ route('wallet.index') }}">
                <input class="field min-w-0" name="q" value="{{ $search }}" placeholder="Search references or methods" aria-label="Search deposit references">
                <input type="hidden" name="tab" :value="activeTab">
                <button class="btn btn-ghost" type="submit">Search</button>
            </form>
        </div>
        <div class="mt-4 flex flex-wrap gap-2 border-b border-line pb-3" role="tablist" aria-label="Wallet records">
            <button type="button" role="tab" :aria-selected="activeTab === 'reference'" @click="activeTab = 'reference'" class="rounded-xl px-4 py-2 text-sm font-bold" :class="activeTab === 'reference' ? 'bg-brand text-white' : 'bg-paper text-ink/65'">Reference</button>
            <button type="button" role="tab" :aria-selected="activeTab === 'pending'" @click="activeTab = 'pending'" class="rounded-xl px-4 py-2 text-sm font-bold" :class="activeTab === 'pending' ? 'bg-brand text-white' : 'bg-paper text-ink/65'">Pending Deposits</button>
            <button type="button" role="tab" :aria-selected="activeTab === 'activity'" @click="activeTab = 'activity'" class="rounded-xl px-4 py-2 text-sm font-bold" :class="activeTab === 'activity' ? 'bg-brand text-white' : 'bg-paper text-ink/65'">Wallet Activity</button>
        </div>

        <div class="mt-4" x-show="activeTab === 'reference'" role="tabpanel">
            <div class="table-wrap overflow-x-auto">
                <table class="data-table">
                    <thead><tr>
                        <th>{!! $referenceSortLink('reference', 'Reference') !!}</th>
                        <th>Amount</th><th>Method</th>
                        <th>{!! $referenceSortLink('status', 'Status') !!}</th>
                        <th>{!! $referenceSortLink('created_at', 'Date') !!}</th>
                    </tr></thead>
                    <tbody>
                        @forelse ($references as $payment)
                            <tr>
                                <td><a class="font-mono font-semibold text-brand underline" href="{{ route('wallet.deposits.show', $payment) }}">{{ $payment->reference }}</a>
                                    @if ($payment->provider_reference)<span class="mt-1 block text-xs text-ink/45">{{ $payment->provider_reference }}</span>@endif
                                </td>
                                <td>{{ money($payment->amount) }} {{ $payment->currency }}</td>
                                <td>{{ $payment->method?->name ?? 'DELETED' }}</td>
                                <td>@include('partials.status', ['status' => $payment->status])</td>
                                <td class="whitespace-nowrap">{{ $payment->created_at?->format('d M Y H:i') }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-ink/50">No completed or rejected deposit references found.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $references->appends(['tab' => 'reference'])->links() }}</div>
        </div>

        <div class="mt-4" x-show="activeTab === 'pending'" role="tabpanel" x-cloak>
            <div class="table-wrap overflow-x-auto">
                <table class="data-table">
                    <thead><tr><th>Reference</th><th>Amount</th><th>Method</th><th>Status</th><th>Date</th></tr></thead>
                    <tbody>
                        @forelse ($pending as $payment)
                            <tr>
                                <td><a class="font-mono font-semibold text-brand underline" href="{{ route('wallet.deposits.show', $payment) }}">{{ $payment->reference }}</a></td>
                                <td>{{ money($payment->amount) }} {{ $payment->currency }}</td>
                                <td>{{ $payment->method?->name ?? 'DELETED' }}</td>
                                <td>@include('partials.status', ['status' => $payment->status])</td>
                                <td class="whitespace-nowrap">{{ $payment->created_at?->format('d M Y H:i') }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-ink/50">There are no pending deposits.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $pending->appends(['tab' => 'pending'])->links() }}</div>
        </div>

        <div class="mt-4" x-show="activeTab === 'activity'" role="tabpanel" x-cloak>
    <section
        class="table-wrap"
        x-data="loadMore(@js(request()->fullUrlWithoutQuery(['page', 'ajax'])), {{ $transactions->hasMorePages() ? 'true' : 'false' }})"
    >
        <div class="table-wrap-scroll">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>{!! $sortLink('reference', 'Reference') !!}</th>
                        <th>{!! $sortLink('type', 'Type') !!}</th>
                        <th>{!! $sortLink('amount', 'Amount') !!}</th>
                        <th>{!! $sortLink('balance', 'Balance after') !!}</th>
                        <th>{!! $sortLink('when', 'When') !!}</th>
                    </tr>
                </thead>
                <tbody x-ref="list">
                    @include('account.partials.wallet-rows', ['transactions' => $transactions])
                    @if ($transactions->isEmpty())
                        <tr><td colspan="5" class="text-ink/50">No wallet transactions yet.</td></tr>
                    @endif
                </tbody>
            </table>
        </div>
        <div class="mt-4 px-4 pb-4" x-show="hasMore" x-cloak>
            <button type="button" class="btn btn-ghost" @click="more()" :disabled="loading">
                <span x-text="loading ? 'Loading…' : 'See more'"></span>
            </button>
        </div>
    </section>
        </div>
    </section>
</div>
@endsection

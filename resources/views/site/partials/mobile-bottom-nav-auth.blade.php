<nav class="mobile-bottom-nav md:hidden" aria-label="Mobile navigation">
    <a href="{{ route('home') }}"
        class="mobile-bottom-nav__item {{ request()->routeIs('home') ? 'is-active' : '' }}"
        @if (request()->routeIs('home')) aria-current="page" @endif>
        <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m3 10 9-7 9 7"/><path d="M5 9v11h14V9"/><path d="M9 20v-6h6v6"/></svg>
        <span>Home</span>
    </a>
    <a href="{{ route('auctions.index', ['status' => 'live']) }}"
        class="mobile-bottom-nav__item {{ $mobileLiveNavActive ? 'is-active' : '' }}"
        @if ($mobileLiveNavActive) aria-current="page" @endif>
        <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="2"/><path d="M16.2 7.8a6 6 0 0 1 0 8.4M7.8 16.2a6 6 0 0 1 0-8.4"/><path d="M19 5a10 10 0 0 1 0 14M5 19A10 10 0 0 1 5 5"/></svg>
        <span>Live</span>
    </a>
    <a href="{{ route('winners') }}"
        class="mobile-bottom-nav__item {{ $mobileWinnersNavActive ? 'is-active' : '' }}"
        @if ($mobileWinnersNavActive) aria-current="page" @endif>
        <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M8 21h8M12 17v4M7 4h10v6a5 5 0 0 1-10 0V4Z"/><path d="M17 6h3v2a4 4 0 0 1-3.5 4M7 6H4v2a4 4 0 0 0 3.5 4"/></svg>
        <span>Winners</span>
    </a>
    @auth
        <a href="{{ route('dashboard') }}"
            class="mobile-bottom-nav__item {{ request()->routeIs('profile', 'dashboard', 'wallet.*', 'my.*', 'notifications.*') ? 'is-active' : '' }}"
            @if (request()->routeIs('profile', 'dashboard', 'wallet.*', 'my.*', 'notifications.*')) aria-current="page" @endif>
            <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></svg>
            <span>Profile</span>
        </a>
    @else
        <a href="{{ route('dashboard') }}" class="mobile-bottom-nav__item"
            data-mobile-auth-open="login" data-mobile-auth-continue="profile">
            <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></svg>
            <span>Profile</span>
        </a>
    @endauth
</nav>

@guest
    <div
        class="mobile-auth-overlay md:hidden"
        data-mobile-auth-sheet
        x-data="mobileAuthSheet({ initiallyOpen: @js($mobileAuthShouldOpen), initialTab: @js($mobileAuthTab) })"
        x-show="open"
        x-cloak
        x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="opacity-0"
        x-transition:enter-end="opacity-100"
        x-transition:leave="transition ease-in duration-150"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        x-on:mobile-auth-open.window="openSheet($event.detail?.tab || 'login')"
        x-on:keydown.escape.window="closeSheet()"
        x-on:focusin.window="keepFocusedInputVisible($event.target)"
    >
        <button type="button" class="mobile-auth-backdrop" @click="closeSheet()" aria-label="Close login"></button>
        <section
            class="mobile-auth-sheet"
            role="dialog"
            aria-modal="true"
            aria-labelledby="mobile-auth-title"
            tabindex="-1"
            :style="`--mobile-auth-viewport: ${viewportHeight}px`"
            x-transition:enter="transition ease-out duration-250"
            x-transition:enter-start="translate-y-full"
            x-transition:enter-end="translate-y-0"
            x-transition:leave="transition ease-in duration-200"
            x-transition:leave-start="translate-y-0"
            x-transition:leave-end="translate-y-full"
            x-on:keydown.tab="trapFocus($event)"
        >
            <div class="mobile-auth-drag-area" @touchstart.passive="startSwipe($event)" @touchend.passive="endSwipe($event)">
                <span class="mobile-auth-handle" aria-hidden="true"></span>
            </div>
            <header class="mobile-auth-header">
                <h2 id="mobile-auth-title">Log in</h2>
                <button type="button" class="mobile-auth-close" @click="closeSheet()" aria-label="Close login and registration">
                    <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="m18 6-12 12M6 6l12 12"/></svg>
                </button>
            </header>

            <div class="mobile-auth-scroll">
                <div class="mobile-auth-tabs" role="tablist" aria-label="Account access">
                    <button id="mobile-auth-tab-login" type="button" role="tab" aria-controls="mobile-auth-panel-login" :aria-selected="tab === 'login'" :class="tab === 'login' ? 'is-selected' : ''" @click="setTab('login')">
                        <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/><path d="m10 17 5-5-5-5M15 12H3"/></svg>
                        Log in
                    </button>
                    <button id="mobile-auth-tab-register" type="button" role="tab" aria-controls="mobile-auth-panel-register" :aria-selected="tab === 'register'" :class="tab === 'register' ? 'is-selected' : ''" @click="setTab('register')">
                        <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="8" r="4"/><path d="M3 21a6 6 0 0 1 12 0M19 8v6M22 11h-6"/></svg>
                        Register
                    </button>
                </div>

                <form id="mobile-auth-panel-login" class="mobile-auth-form" role="tabpanel" aria-labelledby="mobile-auth-tab-login" method="POST" action="{{ route('login') }}" data-mobile-auth-form data-loading-label="Logging in…"
                    x-show="tab === 'login'" x-cloak>
                    @csrf
                    <input type="hidden" name="auth_tab" value="login">
                    <input type="hidden" name="auth_return_to" data-mobile-auth-return value="{{ old('auth_return_to', session('mobile_auth_return_to', route('dashboard'))) }}">
                    <div>
                        <label class="mobile-auth-label" for="mobile-login-phone">Phone number</label>
                        <div class="mobile-auth-phone">
                            <span aria-hidden="true">
                                <path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.4 19.4 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7l.4 2.6a2 2 0 0 1-.6 1.7L7.5 9.4a16 16 0 0 0 7.1 7.1l1.4-1.4a2 2 0 0 1 1.7-.6l2.6.4a2 2 0 0 1 1.7 2z"/></svg>
                            +251
                            </span>
                            <input id="mobile-login-phone" name="phone" type="tel" inputmode="numeric" autocomplete="tel-national"
                                pattern="[79][0-9]{8}" minlength="9" maxlength="9" placeholder="Phone"
                                value="{{ \App\Support\EthiopianPhone::localDigits(old('phone')) }}" required>
                        </div>
                        <p class="mobile-auth-hint">Enter 9 digits, starting with 7 or 9.</p>
                    </div>
                    <div>
                        <label class="mobile-auth-label" for="mobile-login-password">Password</label>
                        <div class="mobile-auth-password">
                            <input id="mobile-login-password" name="password" :type="showLoginPassword ? 'text' : 'password'"
                                autocomplete="current-password" placeholder="Provide password" required>
                            <button type="button" @click="showLoginPassword = !showLoginPassword" :aria-label="showLoginPassword ? 'Hide password' : 'Show password'">
                                <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>
                            </button>
                        </div>
                    </div>
                    @if ($mobileAuthTab === 'login' && (session('error') || session('telegram_unlinked') || $errors->any()))
                        <div class="mobile-auth-error-box" role="alert" aria-live="assertive">
                            @if (session('error'))<p>{{ session('error') }}</p>@endif
                            @foreach ($errors->all() as $message)<p>{{ $message }}</p>@endforeach
                            @if (session('telegram_unlinked'))
                                <p>No account is linked to this Telegram user. <a href="{{ route('register') }}">Register here</a>.</p>
                            @endif
                        </div>
                    @endif
                    <div class="mobile-auth-error-box" role="alert" aria-live="assertive" data-mobile-auth-errors hidden></div>
                    <button class="mobile-auth-submit" type="submit" data-mobile-auth-submit>
                        <span data-auth-submit-label>Log in</span>
                        <svg class="mobile-auth-spinner" data-auth-spinner hidden aria-hidden="true" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9" fill="none" stroke="currentColor" stroke-width="3" stroke-dasharray="42 15"/></svg>
                    </button>
                    <a class="mobile-auth-forgot" href="{{ route('password.request') }}">Forgot password?</a>
                </form>

                @if (! $mobileAuthSmsEnabled && $mobileAuthTelegramEnabled)
                    <div class="mobile-auth-telegram" x-show="tab === 'register'" x-cloak>
                        @if ($mobileRegistrationTelegram)
                            <p class="mobile-auth-status" role="status" data-mobile-telegram-status>
                                @if ($mobileRegistrationPhone)
                                    Telegram phone verified.
                                @else
                                    Telegram connected{{ filled($mobileRegistrationTelegram['username'] ?? null) ? ': @'.$mobileRegistrationTelegram['username'] : '' }}. Verify your own phone contact in Telegram.
                                @endif
                            </p>
                            @unless ($mobileRegistrationPhone)
                                <form method="POST" action="{{ route('register.telegram.phone.start') }}" target="_blank"
                                    data-mobile-telegram-start data-status-url="{{ route('register.telegram.phone.status') }}"
                                    data-challenge-active="{{ $mobileRegistrationChallengeActive ? '1' : '0' }}">
                                    @csrf
                                    <button type="submit" class="mobile-auth-telegram-button">Verify my Telegram phone</button>
                                </form>
                            @endunless
                        @else
                            <p class="mobile-auth-hint">Connect Telegram, then share your own phone contact to verify it.</p>
                            <script async src="https://telegram.org/js/telegram-widget.js?22"
                                data-telegram-login="{{ \App\Support\TelegramAuth::botUsername() }}"
                                data-size="large" data-radius="12"
                                data-auth-url="{{ route('register.telegram', ['state' => session('registration_telegram_state')]) }}"
                                data-request-access="write"></script>
                        @endif
                    </div>
                @endif

                <form id="mobile-auth-panel-register" class="mobile-auth-form mobile-auth-form--register" role="tabpanel" aria-labelledby="mobile-auth-tab-register" method="POST" action="{{ route('register') }}" data-mobile-auth-form data-loading-label="Creating account…"
                    x-show="tab === 'register'" x-cloak>
                    @csrf
                    <input type="hidden" name="auth_tab" value="register">
                    <input type="hidden" name="auth_return_to" data-mobile-auth-return value="{{ old('auth_return_to', session('mobile_auth_return_to', route('dashboard'))) }}">
                    <div class="mobile-auth-register-field">
                        <label class="mobile-auth-label" for="mobile-register-first-name">First name</label>
                        <input class="mobile-auth-input" id="mobile-register-first-name" name="first_name" value="{{ old('first_name') }}" autocomplete="given-name" required>
                    </div>
                    <div class="mobile-auth-register-field">
                        <label class="mobile-auth-label" for="mobile-register-last-name">Last name</label>
                        <input class="mobile-auth-input" id="mobile-register-last-name" name="last_name" value="{{ old('last_name') }}" autocomplete="family-name" required>
                    </div>
                    <div class="mobile-auth-register-field mobile-auth-register-field--wide">
                        <label class="mobile-auth-label" for="mobile-register-phone">Phone number</label>
                        <div class="mobile-auth-phone">
                            <span aria-hidden="true">+251</span>
                            <input id="mobile-register-phone" name="phone" type="tel" inputmode="numeric" autocomplete="tel-national"
                                pattern="[79][0-9]{8}" minlength="9" maxlength="9" placeholder="Enter phone number"
                                value="{{ $mobileAuthSmsEnabled ? \App\Support\EthiopianPhone::localDigits(old('phone')) : ($mobileRegistrationPhone ? \App\Support\EthiopianPhone::localDigits($mobileRegistrationPhone) : '') }}"
                                @readonly(! $mobileAuthSmsEnabled) data-mobile-registration-phone required>
                        </div>
                        @if ($mobileAuthSmsEnabled)
                            <p class="mobile-auth-hint">A six-digit SMS code will be sent after registration.</p>
                        @else
                            <p class="mobile-auth-hint">Your verified Telegram contact fills this number.</p>
                        @endif
                    </div>
                    <div class="mobile-auth-register-field mobile-auth-register-field--wide">
                        <label class="mobile-auth-label" for="mobile-register-password">Password</label>
                        <div class="mobile-auth-password">
                            <input id="mobile-register-password" name="password" :type="showRegisterPassword ? 'text' : 'password'"
                                autocomplete="new-password" minlength="4" placeholder="Password" required
                                data-mobile-register-password>
                            <button type="button" @click="showRegisterPassword = !showRegisterPassword" :aria-label="showRegisterPassword ? 'Hide password' : 'Show password'">
                                <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>
                            </button>
                        </div>
                        <input type="hidden" name="password_confirmation" data-mobile-password-confirmation>
                        <p class="mobile-auth-hint">At least 4 characters.</p>
                    </div>
                    <label class="mobile-auth-terms">
                        <input type="checkbox" name="terms" value="1" @checked(old('terms')) required>
                        <span>I accept the <a href="{{ route('terms') }}" target="_blank" rel="noopener">terms and conditions</a>.</span>
                    </label>
                    @if ($mobileAuthSmsEnabled && ! $mobileAuthSmsReady)
                        <p class="mobile-auth-error">SMS verification is not configured yet. Please contact support.</p>
                    @endif
                    @if (! $mobileAuthSmsEnabled && ! $mobileAuthTelegramEnabled)
                        <p class="mobile-auth-error">Registration verification is unavailable. Please contact support.</p>
                    @endif
                    @if ($mobileAuthTab === 'register' && $errors->any())
                        <div class="mobile-auth-error-box" role="alert" aria-live="assertive">
                            @foreach ($errors->all() as $message)<p>{{ $message }}</p>@endforeach
                        </div>
                    @endif
                    <div class="mobile-auth-error-box" role="alert" aria-live="assertive" data-mobile-auth-errors hidden></div>
                    <button class="mobile-auth-submit" type="submit" data-mobile-auth-submit
                        @disabled($mobileAuthSmsEnabled ? ! $mobileAuthSmsReady : (! $mobileAuthTelegramEnabled || ! $mobileRegistrationTelegram || ! $mobileRegistrationPhone))>
                        <span data-auth-submit-label>Register</span>
                        <svg class="mobile-auth-spinner" data-auth-spinner hidden aria-hidden="true" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9" fill="none" stroke="currentColor" stroke-width="3" stroke-dasharray="42 15"/></svg>
                    </button>
                    <p class="mobile-auth-switch">Already have an account? <button type="button" @click="setTab('login')">Log in</button></p>
                </form>
            </div>
        </section>
    </div>
@endguest

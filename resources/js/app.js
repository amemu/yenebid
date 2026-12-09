import Alpine from 'alpinejs';
import { initModernSelects } from './modern-select';
import { initCouponBonusDrawer } from './coupon-bonus-drawer';

window.Alpine = Alpine;

Alpine.data('countdown', (iso, expiredLabel = 'Closed') => ({
    label: '—',
    days: '00',
    hours: '00',
    minutes: '00',
    seconds: '00',
    expired: false,
    init() {
        const pad = (value) => String(value).padStart(2, '0');
        const tick = () => {
            const diff = new Date(iso).getTime() - Date.now();
            if (Number.isNaN(diff)) {
                this.label = '—';
                this.expired = false;
                return;
            }
            if (diff <= 0) {
                this.label = expiredLabel;
                this.days = '00';
                this.hours = '00';
                this.minutes = '00';
                this.seconds = '00';
                this.expired = true;
                return;
            }
            const total = Math.floor(diff / 1000);
            const days = Math.floor(total / 86400);
            const hours = Math.floor((total % 86400) / 3600);
            const minutes = Math.floor((total % 3600) / 60);
            const seconds = total % 60;
            this.days = pad(days);
            this.hours = pad(hours);
            this.minutes = pad(minutes);
            this.seconds = pad(seconds);
            this.expired = false;
            this.label = `${days}d ${hours}h ${minutes}m ${seconds}s`;
        };
        tick();
        this.timer = setInterval(tick, 1000);
    },
    destroy() {
        clearInterval(this.timer);
    },
}));

Alpine.data('adminListSearch', (rows = []) => ({
    query: '',
    rows,
    get filtered() {
        const needle = this.query.trim().toLowerCase();
        if (! needle) {
            return this.rows;
        }

        return this.rows.filter((row) => Object.values(row).some((value) => String(value ?? '').toLowerCase().includes(needle)));
    },
    formatMoney(value) {
        const amount = Number(value || 0);
        return `ETB ${amount.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
    },
}));

Alpine.data('bidSummaryModal', (rows = []) => ({
    open: false,
    sort: 'amount_asc',
    rows,
    get sortedRows() {
        const copy = [...this.rows];
        const compareText = (left, right) => String(left || '').localeCompare(String(right || ''), undefined, { sensitivity: 'base' });

        copy.sort((left, right) => {
            switch (this.sort) {
                case 'amount_desc':
                    return right.amount_minor - left.amount_minor || compareText(left.bid_id, right.bid_id);
                case 'unique':
                    return Number(right.is_unique) - Number(left.is_unique)
                        || left.amount_minor - right.amount_minor;
                case 'winner':
                    return Number(right.is_winning) - Number(left.is_winning)
                        || left.amount_minor - right.amount_minor;
                case 'newest':
                    return right.submitted_ts - left.submitted_ts;
                case 'oldest':
                    return left.submitted_ts - right.submitted_ts;
                case 'alpha':
                    return compareText(left.name, right.name) || left.amount_minor - right.amount_minor;
                case 'amount_asc':
                default:
                    return left.amount_minor - right.amount_minor || compareText(left.bid_id, right.bid_id);
            }
        });

        return copy;
    },
    formatMoney(value) {
        const amount = Number(value || 0);
        return `ETB ${amount.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
    },
}));

Alpine.data('dashboardPhoneVerification', (config = {}) => ({
    isOpen: false,
    translations: config.translations || {},
    phone: String(config.phone || ''),
    code: '',
    step: config.phoneOtpPending ? 'code' : 'phone',
    phoneVerified: false,
    smsOtpEnabled: Boolean(config.smsOtpEnabled),
    telegramLinked: Boolean(config.telegramLinked),
    telegramPhoneEnabled: Boolean(config.telegramPhoneEnabled),
    canEditNumber: Boolean(config.smsOtpEnabled && config.smsOtpReady),
    canSendCode: config.smsOtpEnabled
        ? Boolean(config.smsOtpReady)
        : Boolean(config.telegramLinked),
    telegramContactVerified: false,
    telegramChallengeStarted: false,
    telegramPolling: false,
    submitting: false,
    verifying: false,
    error: '',
    message: config.phoneOtpPending
        ? (config.translations?.pendingCode || 'A verification code is already pending. Enter it below.')
        : '',
    cooldown: Math.max(0, Number(config.retryAfter) || 0),
    cooldownTimer: null,
    telegramPollTimer: null,
    previousFocus: null,
    previousBodyOverflow: '',
    previousBodyPaddingRight: '',
    bodyLocked: false,

    init() {
        this.startCooldown();
    },

    destroy() {
        window.clearInterval(this.cooldownTimer);
        window.clearTimeout(this.telegramPollTimer);
        this.unlockBody();
    },

    open() {
        if (this.isOpen) return;
        this.previousFocus = document.activeElement;
        this.lockBody();
        this.isOpen = true;
        this.$nextTick(() => {
            this.focusActiveField();
            if (this.telegramChallengeStarted && !this.telegramContactVerified) {
                this.pollTelegramStatus();
            }
        });
    },

    close() {
        if (this.submitting || this.verifying) return;
        if (this.phoneVerified) {
            this.finish();
            return;
        }
        this.isOpen = false;
        this.telegramPolling = false;
        window.clearTimeout(this.telegramPollTimer);
        this.unlockBody();
        this.$nextTick(() => {
            if (this.previousFocus?.focus) {
                this.previousFocus.focus({ preventScroll: true });
            }
        });
    },

    finish() {
        this.unlockBody();
        window.location.reload();
    },

    lockBody() {
        if (this.bodyLocked) return;
        this.previousBodyOverflow = document.body.style.overflow;
        this.previousBodyPaddingRight = document.body.style.paddingRight;
        const scrollbarWidth = Math.max(0, window.innerWidth - document.documentElement.clientWidth);
        if (scrollbarWidth > 0) {
            document.body.style.paddingRight = `${scrollbarWidth}px`;
        }
        document.body.style.overflow = 'hidden';
        this.bodyLocked = true;
    },

    unlockBody() {
        if (!this.bodyLocked) return;
        document.body.style.overflow = this.previousBodyOverflow;
        document.body.style.paddingRight = this.previousBodyPaddingRight;
        this.bodyLocked = false;
    },

    focusActiveField() {
        const field = this.step === 'code' ? this.$refs.codeInput : this.$refs.phoneInput;
        field?.focus({ preventScroll: true });
        field?.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
    },

    translateError(message, fallbackKey = 'requestError') {
        const raw = String(message || '').trim();
        if (!config.isAmharic) return raw || this.translations[fallbackKey] || '';

        const normalized = raw.toLowerCase();
        if (/valid.*(mobile|phone|number)|(?:mobile|phone|number).*(?:valid|format)|09\d{8}|07\d{8}/i.test(normalized)) {
            return this.translations.phoneError;
        }
        if (/(code|otp).*(invalid|expired|incorrect|wrong)|(invalid|expired|incorrect|wrong).*(code|otp)/i.test(normalized)) {
            return this.translations.codeError;
        }

        return this.translations[fallbackKey] || this.translations.requestError;
    },

    trapFocus(event) {
        if (event.key !== 'Tab') return;
        const focusable = [...(this.$refs.dialog?.querySelectorAll(
            'button:not([disabled]), input:not([disabled]), a[href], [tabindex]:not([tabindex="-1"])',
        ) || [])].filter((element) => element.offsetParent !== null);
        if (!focusable.length) return;
        const first = focusable[0];
        const last = focusable[focusable.length - 1];
        if (event.shiftKey && document.activeElement === first) {
            event.preventDefault();
            last.focus();
        } else if (!event.shiftKey && document.activeElement === last) {
            event.preventDefault();
            first.focus();
        }
    },

    localPhone(value) {
        return String(value || '').replace(/\D/g, '').replace(/^251/, '').slice(-9);
    },

    async requestJson(url, method, payload = {}) {
        const response = await fetch(url, {
            method,
            credentials: 'same-origin',
            cache: 'no-store',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': config.csrfToken,
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify(payload),
        });
        const result = await response.json().catch(() => ({}));
        if (!response.ok) {
            const validationMessage = Object.values(result.errors || {}).flat().find((item) => typeof item === 'string');
            throw new Error(this.translateError(validationMessage || result.message, 'requestError'));
        }
        return result;
    },

    startCooldown() {
        window.clearInterval(this.cooldownTimer);
        if (this.cooldown <= 0) return;
        this.cooldownTimer = window.setInterval(() => {
            this.cooldown = Math.max(0, this.cooldown - 1);
            if (this.cooldown === 0) window.clearInterval(this.cooldownTimer);
        }, 1000);
    },

    async sendCode() {
        if (this.submitting || !this.canSendCode) return;
        this.error = '';
        this.message = '';
        if (!/^[79]\d{8}$/.test(this.phone.trim())) {
            this.error = this.translations.phoneError || 'Enter 9 digits after +251. The local number must start with 7 or 9.';
            this.$nextTick(() => this.$refs.phoneInput?.focus());
            return;
        }

        this.submitting = true;
        try {
            const result = (this.smsOtpEnabled || this.telegramContactVerified)
                ? await this.requestJson(config.updateUrl, 'PUT', { phone: this.phone.trim() })
                : await this.requestJson(config.sendUrl, 'POST');
            if (result.verified) {
                this.phoneVerified = true;
                this.step = 'success';
                this.message = result.message;
                return;
            }
            this.phone = this.localPhone(result.phone || this.phone);
            this.code = '';
            this.step = 'code';
            this.cooldown = Math.max(0, Number(result.retry_after) || 60);
            this.startCooldown();
            this.message = result.message || 'A verification code was sent. Check your phone.';
            this.$nextTick(() => this.focusActiveField());
        } catch (error) {
            this.error = this.translateError(error.message, 'sendError');
        } finally {
            this.submitting = false;
        }
    },

    async resendCode() {
        if (this.cooldown > 0 || this.submitting) return;
        this.step = 'phone';
        await this.sendCode();
    },

    async confirmCode() {
        if (this.verifying || this.code.length !== 6) return;
        this.error = '';
        this.message = '';
        this.verifying = true;
        try {
            const result = await this.requestJson(config.confirmUrl, 'POST', { code: this.code });
            this.phoneVerified = true;
            this.step = 'success';
            this.message = result.message || 'Your phone has been verified.';
        } catch (error) {
            this.error = this.translateError(error.message, 'codeError');
        } finally {
            this.verifying = false;
        }
    },

    startTelegramChange() {
        if (!this.telegramPhoneEnabled || !this.telegramLinked || this.submitting || this.verifying) return;
        this.error = '';
        this.message = '';
        this.telegramChallengeStarted = true;
        this.telegramPolling = true;
        this.$refs.telegramForm?.requestSubmit();
        this.pollTelegramStatus();
    },

    async pollTelegramStatus() {
        if (!this.isOpen || !this.telegramChallengeStarted || this.telegramContactVerified) return;
        this.telegramPolling = true;
        try {
            const response = await fetch(config.telegramStatusUrl, {
                credentials: 'same-origin',
                cache: 'no-store',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            if (!response.ok) throw new Error(this.translations.telegramCheckError || 'Could not check Telegram contact verification.');
            const result = await response.json();
            if (result.status === 'verified' && result.phone) {
                this.phone = this.localPhone(result.phone);
                this.telegramContactVerified = true;
                this.telegramPolling = false;
                this.message = this.translations.telegramVerified || 'Telegram contact verified. Save this number to receive your account OTP.';
                this.$nextTick(() => this.$refs.phoneInput?.focus());
                return;
            }
            if (['expired', 'unlinked'].includes(result.status)) {
                this.telegramPolling = false;
                this.error = result.status === 'expired'
                    ? this.translations.telegramExpired
                    : this.translations.telegramUnlinked;
                return;
            }
        } catch (error) {
            this.error = this.translateError(error.message, 'telegramCheckError');
        }

        if (this.isOpen && this.telegramPolling) {
            this.telegramPollTimer = window.setTimeout(() => this.pollTelegramStatus(), 2500);
        }
    },
}));

Alpine.data('mobileAuthSheet', (config = {}) => ({
    open: Boolean(config.initiallyOpen && window.matchMedia('(max-width: 767px)').matches),
    tab: config.initialTab === 'register' ? 'register' : 'login',
    showLoginPassword: false,
    showRegisterPassword: false,
    viewportHeight: window.visualViewport?.height || window.innerHeight,
    swipeStartY: null,
    previousBodyOverflow: '',
    previouslyFocused: null,
    viewportHandler: null,
    init() {
        this.viewportHandler = () => {
            this.viewportHeight = window.visualViewport?.height || window.innerHeight;
            this.keepFocusedInputVisible(document.activeElement);
        };
        window.visualViewport?.addEventListener('resize', this.viewportHandler);
        window.addEventListener('resize', this.viewportHandler);
        if (this.open) {
            this.lockBackground();
            this.$nextTick(() => this.focusDialog());
        }
    },
    destroy() {
        window.visualViewport?.removeEventListener('resize', this.viewportHandler);
        window.removeEventListener('resize', this.viewportHandler);
        this.unlockBackground();
    },
    openSheet(tab = 'login') {
        if (!window.matchMedia('(max-width: 767px)').matches) return;
        this.previouslyFocused = document.activeElement;
        this.tab = tab === 'register' ? 'register' : 'login';
        this.open = true;
        this.lockBackground();
        this.$nextTick(() => this.focusDialog());
    },
    closeSheet() {
        this.open = false;
        this.unlockBackground();
        window.dispatchEvent(new CustomEvent('mobile-auth-close'));
        if (this.previouslyFocused?.focus) {
            this.previouslyFocused.focus({ preventScroll: true });
        }
    },
    setTab(tab) {
        this.tab = tab === 'register' ? 'register' : 'login';
    },
    lockBackground() {
        if (document.body.dataset.mobileAuthLocked === '1') return;
        this.previousBodyOverflow = document.body.style.overflow;
        document.body.style.overflow = 'hidden';
        document.body.dataset.mobileAuthLocked = '1';
    },
    unlockBackground() {
        if (document.body.dataset.mobileAuthLocked !== '1') return;
        document.body.style.overflow = this.previousBodyOverflow;
        delete document.body.dataset.mobileAuthLocked;
    },
    focusActiveTab() {
        const selector = this.tab === 'register'
            ? '#mobile-register-first-name'
            : '#mobile-login-phone';
        const input = document.querySelector(selector);
        input?.focus({ preventScroll: true });
        this.keepFocusedInputVisible(input);
    },
    focusDialog() {
        this.$root.querySelector('.mobile-auth-close')?.focus({ preventScroll: true });
    },
    trapFocus(event) {
        const focusable = Array.from(this.$root.querySelectorAll(
            'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])',
        )).filter((element) => element.getClientRects().length > 0);
        if (!focusable.length) {
            event.preventDefault();
            this.$root.querySelector('.mobile-auth-sheet')?.focus();
            return;
        }
        const first = focusable[0];
        const last = focusable[focusable.length - 1];
        if (event.shiftKey && (document.activeElement === first || !this.$root.contains(document.activeElement))) {
            event.preventDefault();
            last.focus();
        } else if (!event.shiftKey && (document.activeElement === last || !this.$root.contains(document.activeElement))) {
            event.preventDefault();
            first.focus();
        }
    },
    keepFocusedInputVisible(target) {
        if (!target || !this.open || !target.matches?.('input, textarea, select')) return;
        if (!target.closest('[data-mobile-auth-sheet]')) return;
        window.requestAnimationFrame(() => target.scrollIntoView({ block: 'center', behavior: 'smooth' }));
    },
    startSwipe(event) {
        this.swipeStartY = event.changedTouches?.[0]?.clientY ?? null;
    },
    endSwipe(event) {
        const endY = event.changedTouches?.[0]?.clientY;
        if (this.swipeStartY !== null && Number.isFinite(endY) && endY - this.swipeStartY > 70) {
            this.closeSheet();
        }
        this.swipeStartY = null;
    },
}));

const toEthiopianLocalDigits = (phone) => {
    let digits = String(phone || '').replace(/\D/g, '');
    if (digits.startsWith('251')) digits = digits.slice(3);
    if (digits.startsWith('0')) digits = digits.slice(1);
    return digits.slice(0, 9);
};

Alpine.data('fundWalletModal', (config) => ({
    openModal: false,
    step: 'methods',
    methods: config.methods || [],
    selected: null,
    amount: '',
    phone: config.phone || '',
    arifpayPhoneLocal: toEthiopianLocalDigits(config.phone || ''),
    bankReference: '',
    institutions: [],
    selectedInstitution: null,
    selectedPaymentType: '',
    payment: null,
    balance: config.balance || '0',
    cashBalance: config.cashBalance || '0',
    bonusBalance: config.bonusBalance || '0',
    error: '',
    submitting: false,
    loadingInstitutions: false,
    pollTimer: null,
    pollController: null,
    pollBusy: false,
    bonusToastSent: false,
    pollCount: 0,
    pollError: '',
    otpCode: '',
    idempotencyKey: '',
    attemptSignature: '',
    get title() {
        if (this.step === 'unavailable') return 'Wallet payments unavailable';
        if (this.step === 'otp') return 'Verify payment';
        if (this.step === 'paymentTypes') return 'Choose payment type';
        if (this.step === 'pending') return 'Payment is still pending';
        if (this.step === 'amount') {
            return this.selected?.name || 'Enter amount';
        }
        if (this.step === 'wallets') {
            return 'Choose wallet';
        }
        if (this.step === 'waiting') {
            if (this.selected?.driver === 'arifpay' && this.selectedInstitution?.payment_type === 'BOA') {
                return 'Bank of Abyssinia payment';
            }
            return 'Confirm on phone';
        }
        if (this.step === 'success') {
            return 'Deposit complete';
        }
        if (this.step === 'failed') {
            return 'Deposit failed';
        }

        return 'Deposit options';
    },
    get subtitle() {
        if (this.step === 'methods') {
            return 'Choose a wallet provider or another active payment option.';
        }
        if (this.step === 'wallets') {
            return this.selected?.driver === 'arifpay'
                ? 'Choose a direct wallet payment through ArifPay.'
                : 'Choose Telebirr, CBE Birr, or another available StarPay wallet.';
        }
        if (this.step === 'paymentTypes') {
            return `Choose how to pay with ${this.selectedInstitution?.name || 'this wallet'}.`;
        }
        if (this.step === 'waiting') {
            if (this.selected?.driver === 'arifpay' && this.selectedInstitution?.payment_type === 'BOA') {
                return 'Continue with the Bank of Abyssinia authorization flow and follow any bank approval prompt. YeneBid credits only after ArifPay verification.';
            }
            return 'Follow your wallet prompt. You will never be asked for a wallet PIN.';
        }
        if (this.step === 'amount') {
            return 'Enter how much to credit and the mobile number registered to this wallet.';
        }
        if (this.step === 'otp') return 'Enter the payment verification code from the provider.';
        if (this.step === 'pending') return 'We have not marked this payment as failed.';

        return '';
    },
    get paymentPrompt() {
        if (this.payment?.message) return this.payment.message;
        if (this.selected?.driver === 'arifpay') {
            if (this.selectedInstitution?.payment_type === 'BOA') {
                return this.payment?.redirect_url
                    ? 'Continue using the Bank of Abyssinia authorization page.'
                    : 'Approve the Bank of Abyssinia USSD request on your phone.';
            }
            return 'Approve the ArifPay request on your phone';
        }
        switch (this.payment?.initiation_type) {
            case 'REFERENCE': return 'Use the StarPay bill reference to complete payment';
            case 'USSD_PUSH': return 'Approve the USSD prompt on your phone';
            case 'IN_APP_PUSH': return 'Approve the request in your wallet app';
            default: return 'Approve the payment on your phone';
        }
    },
    get feeAmount() {
        if (!this.selected || !Number(this.amount)) return 0;
        return Number(this.amount) * Number(this.selected.fee_percent || 0) / 100 + Number(this.selected.fee_flat || 0);
    },
    get chargedTotal() {
        return Number(this.amount || 0) + this.feeAmount;
    },
    get feeHint() {
        if (! this.selected) {
            return '';
        }
        const percent = Number(this.selected.fee_percent || 0);
        const flat = Number(this.selected.fee_flat || 0);
        if (! percent && ! flat) {
            return '';
        }

        return `Fee: ${percent}% + ${flat.toFixed(2)} ETB (not added to wallet balance).`;
    },
    get walletProviders() {
        return this.methods.filter((method) => ['starpay', 'arifpay'].includes(method.driver));
    },
    updateArifPayPhone(value) {
        const local = String(value || '').replace(/\D/g, '').slice(0, 9);
        this.arifpayPhoneLocal = local;
        this.phone = local ? `+251${local}` : '';
    },
    isValidArifPayPhone() {
        const local = this.arifpayPhoneLocal;
        return /^[79]\d{8}$/.test(local)
            && (this.selectedInstitution?.payment_type !== 'MPESA' || /^7\d{8}$/.test(local));
    },
    arifPayPhoneError() {
        return this.selectedInstitution?.payment_type === 'MPESA'
            ? 'Enter 9 digits starting with 7 for M-Pesa.'
            : 'Enter 9 digits starting with 7 or 9.';
    },
    open() {
        if (this.payment) {
            this.openModal = true;
            if (this.step === 'waiting' && this.payment.status_url) this.startPolling();
            return;
        }
        this.openModal = true;
        if (!this.selected && this.step === 'methods') {
            this.selected = this.walletProviders.find((method) => method.driver === 'starpay')
                || this.walletProviders.find((method) => method.driver === 'arifpay')
                || null;
            if (!this.selected && this.methods.some((method) => !['starpay', 'arifpay'].includes(method.driver))) {
                return;
            }
        }
        if (this.selected) {
            if (['starpay', 'arifpay'].includes(this.selected.driver) && this.step === 'methods') {
                this.step = 'wallets';
                this.loadInstitutions();
            }
        } else if (this.step === 'methods') {
            this.step = 'unavailable';
            this.error = 'Wallet payments are not enabled right now.';
        }
    },
    close() {
        this.stopPolling();
        this.openModal = false;
        if (this.step === 'success') {
            window.location.reload();
        }
    },
    reset() {
        this.stopPolling();
        this.step = 'methods';
        this.selected = null;
        this.amount = '';
        this.bankReference = '';
        this.institutions = [];
        this.selectedInstitution = null;
        this.selectedPaymentType = '';
        this.payment = null;
        this.error = '';
        this.submitting = false;
        this.loadingInstitutions = false;
        this.pollCount = 0;
        this.pollError = '';
        this.otpCode = '';
        this.idempotencyKey = '';
        this.attemptSignature = '';
    },
    back() {
        this.error = '';
        if (this.step === 'amount') {
            if (['starpay', 'arifpay'].includes(this.selected?.driver)) {
                this.step = this.selected.driver === 'starpay' && this.paymentOptions(this.selectedInstitution).length > 1
                    ? 'paymentTypes'
                    : 'wallets';
            } else {
                this.step = 'methods';
                this.selected = null;
            }
            return;
        }
        if (this.step === 'paymentTypes') {
            this.step = 'wallets';
            this.selectedInstitution = null;
            this.selectedPaymentType = '';
            return;
        }
        if (this.step === 'failed') {
            this.beginNewAttempt();
            this.step = 'amount';
            return;
        }
        if (this.step === 'wallets') {
            this.step = 'amount';
            return;
        }
        this.reset();
    },
    selectMethod(method) {
        this.selected = method;
        this.error = '';
        if (method.driver === 'sandbox' || method.driver === 'chapa' || method.driver === 'manual') {
            this.step = 'amount';
            return;
        }
        this.step = 'amount';
    },
    switchWalletProvider(method) {
        if (!['starpay', 'arifpay'].includes(method?.driver) || this.selected?.driver === method.driver) return;
        this.selected = method;
        this.selectedInstitution = null;
        this.selectedPaymentType = '';
        this.institutions = [];
        this.payment = null;
        this.error = '';
        this.beginNewAttempt();
        this.loadInstitutions();
    },
    chooseWallet(wallet) {
        this.selectedInstitution = wallet;
        this.error = '';
        const options = this.paymentOptions(wallet);
        if (options.length > 1) {
            this.selectedPaymentType = '';
            this.step = 'paymentTypes';
            return;
        }
        this.selectedPaymentType = options[0] || '';
        this.step = 'amount';
        this.beginNewAttempt();
    },
    paymentOptions(wallet) {
        if (Array.isArray(wallet?.initiation_types)) {
            return wallet.initiation_types.filter((type) => typeof type === 'string' && type.length);
        }
        return wallet?.initiation_type ? [wallet.initiation_type] : [];
    },
    choosePaymentType(type) {
        if (!this.paymentOptions(this.selectedInstitution).includes(type)) {
            this.error = 'Choose a payment option supported by this wallet.';
            return;
        }
        this.selectedPaymentType = type;
        this.error = '';
        this.step = 'amount';
        this.beginNewAttempt();
    },
    paymentTypeLabel(type) {
        return ({
            USSD_PUSH: 'USSD push',
            IN_APP_PUSH: 'In-app push',
            OTP: 'OTP code',
            REFERENCE: 'Bill payment reference',
        })[type] || type;
    },
    paymentTypeDescription(type) {
        return ({
            USSD_PUSH: 'Approve the payment prompt on your phone.',
            IN_APP_PUSH: 'Approve the request in your wallet app.',
            OTP: 'Receive and enter a payment verification code.',
            REFERENCE: 'Use the bill reference in your bank app or branch.',
        })[type] || 'Continue with this provider-supported payment option.';
    },
    beginNewAttempt() {
        this.idempotencyKey = '';
        this.attemptSignature = '';
        this.payment = null;
        this.pollCount = 0;
        this.pollError = '';
    },
    ensureAttemptKey() {
        const signature = [this.amount, this.selectedInstitution?.swift_code || '', this.selectedPaymentType, this.phone].join('|');
        if (!this.idempotencyKey || this.attemptSignature !== signature) {
            this.idempotencyKey = crypto.randomUUID();
            this.attemptSignature = signature;
        }
    },
    walletSupport(wallet) {
        if (this.selected?.driver === 'arifpay') return 'Direct wallet payment';
        return [
            wallet.ussd && 'USSD',
            wallet.push && 'In-app push',
            wallet.otp && 'OTP verification',
            wallet.bill && 'Bill payment reference',
        ].filter(Boolean).join(' · ') || 'Provider-supported payment';
    },
    async continueAmount() {
        this.error = '';
        const amount = Number(this.amount);
        if (! amount || amount < 1) {
            this.error = 'Enter an amount of at least 1 ETB.';
            return;
        }
        if (this.selected?.driver === 'manual' && ! this.bankReference.trim()) {
            this.error = 'Enter the bank transfer reference.';
            return;
        }
        if (this.selected?.driver === 'starpay') {
            if (!this.selectedInstitution) {
                this.error = 'Choose a wallet before continuing.';
                this.step = 'wallets';
                return;
            }
            if (!this.phone.trim()) {
                this.error = 'Enter the mobile number registered to this wallet.';
                return;
            }
        }
        if (this.selected?.driver === 'arifpay') {
            if (!this.selectedInstitution?.payment_type) {
                this.error = 'Choose an ArifPay wallet before continuing.';
                this.step = 'wallets';
                return;
            }
            if (!this.isValidArifPayPhone()) {
                this.error = this.arifPayPhoneError();
                return;
            }
            this.updateArifPayPhone(this.arifpayPhoneLocal);
        }
        await this.submitDeposit({});
    },
    retryInstitutions() {
        if (!this.loadingInstitutions) return this.loadInstitutions();
    },
    async loadInstitutions() {
        this.loadingInstitutions = true;
        this.error = '';
        try {
            const arifpay = this.selected?.driver === 'arifpay';
            const walletUrl = arifpay ? config.arifpayWalletsUrl : config.institutionsUrl;
            const response = await fetch(walletUrl, {
                credentials: 'include',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            const payload = await response.json();
            if (! response.ok) {
                throw new Error(payload.message || `Unable to load ${arifpay ? 'ArifPay' : 'StarPay'} wallets.`);
            }
            if (!Array.isArray(payload.items)) {
                throw new Error('Wallet list could not be read. Try again.');
            }
            this.institutions = arifpay
                ? payload.items.map((wallet) => ({
                    ...wallet,
                    swift_code: wallet.payment_type,
                    initiation_type: 'USSD_PUSH',
                    initiation_types: ['USSD_PUSH'],
                    ussd: true,
                    push: false,
                    otp: false,
                    bill: false,
                    logo: config.walletLogos?.[wallet.payment_type] || null,
                }))
                : payload.items;
            if (payload.phone) {
                this.phone = payload.phone;
                this.arifpayPhoneLocal = toEthiopianLocalDigits(payload.phone);
            }
            if (! this.institutions.length) {
                this.error = `${arifpay ? 'ArifPay' : 'StarPay'} is enabled, but no wallets are available right now.`;
            }
        } catch (error) {
            this.error = error.message || `Unable to load ${this.selected?.name || 'wallet'} options. Try again.`;
            this.institutions = [];
        } finally {
            this.loadingInstitutions = false;
        }
    },
    async startStarPay(wallet) {
        this.chooseWallet(wallet);
    },
    async submitDeposit(extra = {}) {
        if (! this.selected) {
            return;
        }
        if (this.submitting) return;
        if (this.selected.driver === 'arifpay') {
            if (!this.isValidArifPayPhone()) {
                this.error = this.arifPayPhoneError();
                return;
            }
            this.updateArifPayPhone(this.arifpayPhoneLocal);
        }
        this.ensureAttemptKey();
        this.submitting = true;
        this.error = '';
        const controller = new AbortController();
        const requestTimeout = window.setTimeout(() => controller.abort(), 25000);
        try {
            const body = {
                amount: this.amount,
                method: this.selected.code,
                phone: this.selected?.driver === 'arifpay' ? `+251${this.arifpayPhoneLocal}` : this.phone,
                swift_code: this.selected?.driver === 'starpay' ? this.selectedInstitution?.swift_code : null,
                payment_type: this.selected?.driver === 'arifpay' ? this.selectedInstitution?.payment_type : null,
                payment_initiation_type: this.selected?.driver === 'starpay' ? this.selectedPaymentType : null,
                idempotency_key: this.idempotencyKey,
                ...extra,
            };
            if (this.selected.driver !== 'starpay') {
                body.bank_reference = this.bankReference || null;
                body.ajax = 1;
            }
            const response = await fetch(config.depositUrl, {
                method: 'POST',
                credentials: 'include',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': config.csrf,
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify(body),
                signal: controller.signal,
            });
            const payload = await response.json().catch(() => ({}));
            if (! response.ok) {
                const firstError = payload.errors ? Object.values(payload.errors)[0]?.[0] : null;
                throw new Error(firstError || payload.message || 'Deposit could not be started.');
            }
            this.payment = payload.payment;
            if (['starpay', 'arifpay'].includes(this.selected.driver)) {
                if (this.selected.driver === 'arifpay' && this.payment?.redirect_url) {
                    window.location.href = this.payment.redirect_url;
                    return;
                }
                if (this.selected.driver === 'starpay' && this.payment?.initiation_type === 'OTP') {
                    this.step = 'otp';
                } else if (this.payment?.status_url) {
                    this.step = 'waiting';
                    this.startPolling();
                } else {
                    this.step = 'pending';
                    this.pollError = 'The provider did not include a status link. Keep the payment reference for support.';
                }
                return;
            }
            if (this.payment.redirect_url) {
                window.location.href = this.payment.redirect_url;
                return;
            }
            window.location.href = this.payment.show_url;
        } catch (error) {
            this.error = error.name === 'AbortError'
                ? 'No response arrived before the request timed out. The payment may still be processing; check your phone and payment status before retrying.'
                : (error.message || 'Deposit could not be started.');
        } finally {
            window.clearTimeout(requestTimeout);
            this.submitting = false;
        }
    },
    async submitOtp() {
        if (this.submitting || !this.payment?.otp_url) return;
        if (!this.otpCode.trim()) {
            this.error = 'Enter the payment verification code.';
            return;
        }
        this.submitting = true;
        this.error = '';
        try {
            const response = await fetch(this.payment.otp_url, {
                method: 'POST',
                credentials: 'include',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': config.csrf,
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify({ otp_code: this.otpCode.trim() }),
            });
            const payload = await response.json().catch(() => ({}));
            if (!response.ok) throw new Error(payload.message || 'The verification code was not accepted.');
            this.payment = { ...this.payment, ...payload.payment };
            this.otpCode = '';
            if (this.payment?.status_url) {
                this.step = 'waiting';
                this.startPolling();
            } else {
                this.step = 'pending';
                this.pollError = 'The provider did not include a status link. Keep the payment reference for support.';
            }
        } catch (error) {
            this.error = error.message || 'Unable to verify payment.';
        } finally {
            this.submitting = false;
        }
    },
    startPolling() {
        this.stopPolling();
        this.pollStatus();
    },
    stopPolling() {
        if (this.pollTimer) {
            clearTimeout(this.pollTimer);
            this.pollTimer = null;
        }
        this.pollController?.abort();
        this.pollController = null;
    },
    stopProcess() {
        this.stopPolling();
        const providerName = this.selected?.driver === 'arifpay' ? 'ArifPay' : 'StarPay';
        this.pollError = `Status checks stopped. Your ${providerName} request may still be active. Check your phone or use Check status before retrying.`;
        this.step = 'pending';
    },
    async pollStatus() {
        if (!this.openModal || this.pollBusy || !this.payment?.status_url) return;
        if (this.pollCount >= 60) {
            this.stopPolling();
            this.step = 'pending';
            return;
        }
        this.pollBusy = true;
        const controller = new AbortController();
        this.pollController = controller;
        const requestTimeout = window.setTimeout(() => controller.abort(), 10000);
        try {
            const response = await fetch(this.payment.status_url, {
                credentials: 'include',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                signal: controller.signal,
            });
            const payload = await response.json().catch(() => ({}));
            if (!response.ok) throw new Error(payload.message || 'Could not check payment status.');
            this.payment = { ...this.payment, ...payload.payment };
            this.pollError = '';
            if (payload.wallet?.available_balance != null) {
                this.balance = payload.wallet.combined_balance ?? payload.wallet.available_balance;
                this.cashBalance = payload.wallet.available_balance;
                if (payload.wallet.bonus_balance != null) this.bonusBalance = payload.wallet.bonus_balance;
                window.dispatchEvent(new CustomEvent('wallet-balance-updated', { detail: payload.wallet }));
            }
            if (typeof payload.wallet?.bonus_history_html === 'string') {
                const history = this.$root.querySelector('[data-wallet-bonus-history]');
                if (history) history.innerHTML = payload.wallet.bonus_history_html;
            }
            if (payload.payment.status === 'succeeded') {
                if (payload.payment.bonus_award && !this.bonusToastSent) {
                    window.dispatchEvent(new CustomEvent('bonus-received', { detail: payload.payment.bonus_award }));
                    this.bonusToastSent = true;
                }
                this.stopPolling();
                this.step = 'success';
            }
            if (['failed', 'discrepancy'].includes(payload.payment.status)) {
                this.stopPolling();
                this.error = payload.payment.failure_reason || 'Payment failed.';
                this.step = 'failed';
            }
            if (payload.payment.status === 'pending') this.schedulePoll();
        } catch (error) {
            if (error.name === 'AbortError') return;
            this.pollError = error.message || 'Network error while checking payment status.';
            this.schedulePoll();
        } finally {
            window.clearTimeout(requestTimeout);
            this.pollBusy = false;
            if (this.pollController === controller) this.pollController = null;
            this.pollCount += 1;
        }
    },
    schedulePoll() {
        if (!this.openModal) return;
        if (this.pollCount >= 60) {
            this.step = 'pending';
            return;
        }
        this.pollTimer = setTimeout(() => this.pollStatus(), 3000);
    },
    checkStatus() {
        if (!this.payment?.status_url) {
            this.pollError = 'A status check link was not provided. Contact support with the payment reference.';
            this.step = 'pending';
            return;
        }
        this.step = 'waiting';
        this.pollCount = 0;
        this.pollStatus();
    },
    formatMoney(value) {
        const amount = Number(value || 0);
        return `ETB ${amount.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
    },
}));

Alpine.data('directPayBid', (config) => ({
    open: false,
    methods: config.methods || [],
    selectedProvider: null,
    paymentBidAmount: '',
    paymentCouponCode: null,
    entryFeeSnapshot: null,
    step: 'wallets',
    institutions: [],
    selectedInstitution: null,
    selectedPaymentType: '',
    phone: config.phone || '',
    entryFee: Number(config.entryFee || 0),
    extraFee: Number(config.extraFee || 0),
    feePercent: Number(config.feePercent || 0),
    feeFlat: Number(config.feeFlat || 0),
    walletBalance: Number(config.walletBalance || 0),
    bidAmountValue: '',
    couponCode: '',
    couponQuote: null,
    couponError: '',
    couponApplying: false,
    bonusToastSent: false,
    payment: null,
    error: '',
    loading: false,
    submitting: false,
    pollTimer: null,
    pollController: null,
    pollBusy: false,
    pollCount: 0,
    pollError: '',
    otpCode: '',
    idempotencyKey: '',
    attemptSignature: '',
    init() {
        this.bidAmountValue = String(this.amountInput?.value || '');
        this.couponCode = String(this.couponInput?.value || '');
    },
    get amountInput() {
        return this.$root?.querySelector?.('[data-bid-amount]') || document.getElementById('amount');
    },
    get couponInput() {
        return this.$root?.querySelector?.('[data-coupon-code]') || null;
    },
    get activeCouponQuote() {
        const quote = this.couponQuote;
        const code = String(this.couponCode || '').trim().toUpperCase();
        return quote && quote.code === code ? quote : null;
    },
    get feeTotal() {
        return Number(this.activeCouponQuote?.charged_fee ?? this.entryFee) + this.extraFee;
    },
    get directFeeTotal() {
        return this.entryFeeSnapshot ?? this.feeTotal;
    },
    get walletProviders() {
        return this.methods.filter((method) => ['starpay', 'arifpay'].includes(method.driver));
    },
    get activeProvider() {
        return this.selectedProvider || this.walletProviders.find((method) => method.driver === 'starpay')
            || this.walletProviders[0] || null;
    },
    get walletCanPay() {
        return this.bidAmount > 0 && this.walletBalance >= this.feeTotal;
    },
    get chargedTotal() {
        return this.directFeeTotal + this.providerFee;
    },
    get providerFee() {
        const percent = Number(this.activeProvider?.fee_percent ?? this.feePercent);
        const flat = Number(this.activeProvider?.fee_flat ?? this.feeFlat);
        return Math.round((this.directFeeTotal * percent / 100 + flat + Number.EPSILON) * 100) / 100;
    },
    get bidAmount() {
        return Number(String(this.bidAmountValue || '').trim()) || 0;
    },
    updateBidAmount(value) {
        this.bidAmountValue = String(value || '');
    },
    async openModal() {
        if (String(this.couponCode || '').trim() && !this.activeCouponQuote) {
            await this.applyCoupon();
            if (!this.activeCouponQuote) return;
        }
        if (this.payment) {
            this.open = true;
            if (this.step === 'waiting' && this.payment.status_url) this.startPolling();
            return;
        }
        this.error = '';
        const amountRaw = String(this.amountInput?.value || '').trim();
        const amount = Number(amountRaw);
        if (! amountRaw || ! amount || amount <= 0) {
            this.open = false;
            this.showBidHint('Enter your sealed bid amount first.');
            this.amountInput?.focus();
            this.amountInput?.reportValidity?.();
            return;
        }
        this.clearBidHint();
        this.paymentBidAmount = amountRaw;
        this.paymentCouponCode = String(this.couponCode || '').trim();
        this.entryFeeSnapshot = this.feeTotal;
        this.open = true;
        if (this.step === 'wallets' && !this.institutions.length && !this.loading) this.loadInstitutions();
    },
    clearCouponQuote() {
        this.couponQuote = null;
        this.couponError = '';
    },
    async applyCoupon() {
        const code = String(this.couponCode || this.couponInput?.value || '').trim();
        this.couponError = '';
        if (this.couponApplying) return;
        if (!code) {
            this.couponQuote = null;
            return;
        }
        this.couponApplying = true;
        try {
            const response = await fetch(config.couponQuoteUrl, {
                method: 'POST',
                credentials: 'include',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': config.csrf,
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify({ coupon_code: code }),
            });
            const payload = await response.json().catch(() => ({}));
            if (!response.ok) {
                const firstError = payload.errors ? Object.values(payload.errors)[0]?.[0] : null;
                throw new Error(firstError || payload.message || 'Coupon could not be applied.');
            }
            this.couponQuote = payload.quote;
        } catch (error) {
            this.couponQuote = null;
            this.couponError = error.message || 'Coupon could not be applied.';
        } finally {
            this.couponApplying = false;
        }
    },
    showBidHint(message) {
        const el = this.$root?.querySelector?.('[data-bid-message]');
        if (el) {
            el.textContent = message;
            el.classList.remove('text-emerald-800');
            el.classList.add('text-rose-700');
        }
    },
    clearBidHint() {
        const el = this.$root?.querySelector?.('[data-bid-message]');
        if (el) {
            el.textContent = '';
            el.classList.remove('text-rose-700');
            el.classList.add('text-emerald-800');
        }
    },
    close() {
        this.stopPolling();
        this.open = false;
        if (this.step === 'success') {
            window.location.reload();
        }
    },
    async loadInstitutions() {
        if (this.loading) return;
        this.loading = true;
        this.error = '';
        try {
            const arifpay = this.activeProvider?.driver === 'arifpay';
            const response = await fetch(arifpay ? config.arifpayWalletsUrl : config.institutionsUrl, {
                credentials: 'include',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            const payload = await response.json();
            if (! response.ok) {
                throw new Error(payload.message || 'Unable to load payment wallets.');
            }
            if (!Array.isArray(payload.items)) throw new Error('Wallet list could not be read. Try again.');
            const availableWallets = arifpay ? payload.items.map((wallet) => ({
                ...wallet,
                swift_code: wallet.payment_type,
                initiation_types: ['USSD_PUSH'],
                logo: config.walletLogos?.[wallet.payment_type] || null,
            })) : payload.items;
            const ussdWallets = availableWallets.filter((wallet) =>
                wallet?.swift_code && this.paymentOptions(wallet).includes('USSD_PUSH'),
            );
            this.institutions = ussdWallets.map((wallet) => ({
                ...wallet,
                initiation_type: 'USSD_PUSH',
                initiation_types: ['USSD_PUSH'],
                ussd: true,
                push: false,
                otp: false,
                bill: false,
            }));
            if (payload.phone) {
                this.phone = payload.phone;
            }
            if (! this.institutions.length) {
                this.error = 'No USSD payment wallets are available right now.';
            }
        } catch (error) {
            this.error = error.message || 'Unable to load payment wallets.';
            this.institutions = [];
        } finally {
            this.loading = false;
        }
    },
    switchWalletProvider(provider) {
        if (this.submitting || this.loading || this.payment || !this.walletProviders.some((item) => item.code === provider?.code)) return;
        this.selectedProvider = provider;
        this.institutions = [];
        this.selectedInstitution = null;
        this.selectedPaymentType = '';
        this.idempotencyKey = '';
        this.attemptSignature = '';
        this.error = '';
        this.step = 'wallets';
        this.loadInstitutions();
    },
    async payWith(wallet) {
        if (!this.institutions.some((institution) => institution.swift_code === wallet?.swift_code)) {
            this.error = 'Choose an available USSD wallet.';
            return;
        }
        this.selectedInstitution = wallet;
        this.error = '';
        const options = this.paymentOptions(wallet);
        if (options.length !== 1 || options[0] !== 'USSD_PUSH') {
            this.error = 'USSD direct pay is not available for this wallet right now.';
            return;
        }
        if (options.length > 1) {
            this.selectedPaymentType = '';
            this.step = 'paymentTypes';
            return;
        }
        this.selectedPaymentType = options[0] || '';
        this.step = 'amount';
    },
    paymentOptions(wallet) {
        const advertised = Array.isArray(wallet?.initiation_types)
            ? wallet.initiation_types
            : [wallet?.initiation_type].filter(Boolean);
        return advertised.includes('USSD_PUSH') ? ['USSD_PUSH'] : [];
    },
    choosePaymentType(type) {
        if (!this.paymentOptions(this.selectedInstitution).includes(type)) {
            this.error = 'Choose a payment option supported by this wallet.';
            return;
        }
        this.selectedPaymentType = type;
        this.error = '';
        this.step = 'amount';
    },
    paymentTypeLabel(type) {
        return ({
            USSD_PUSH: 'USSD push',
            IN_APP_PUSH: 'In-app push',
            OTP: 'OTP code',
            REFERENCE: 'Bill payment reference',
        })[type] || type;
    },
    paymentTypeDescription(type) {
        return ({
            USSD_PUSH: 'Approve the payment prompt on your phone.',
            IN_APP_PUSH: 'Approve the request in your wallet app.',
            OTP: 'Receive and enter a payment verification code.',
            REFERENCE: 'Use the bill reference in your bank app or branch.',
        })[type] || 'Continue with this provider-supported payment option.';
    },
    walletSupport(wallet) {
        if (this.activeProvider?.driver === 'arifpay') return 'Direct wallet payment';
        return [
            wallet.ussd && 'USSD',
            wallet.push && 'In-app push',
            wallet.otp && 'OTP verification',
            wallet.bill && 'Bill payment reference',
        ].filter(Boolean).join(' · ') || 'Provider-supported payment';
    },
    async confirmPayment() {
        if (this.submitting || !this.selectedInstitution) return;
        this.submitting = true;
        this.error = '';
        const controller = new AbortController();
        const requestTimeout = window.setTimeout(() => controller.abort(), 25000);
        try {
            const amount = this.paymentBidAmount || String(this.amountInput?.value || '').trim();
            if (! amount) {
                throw new Error('Enter your sealed bid amount first.');
            }
            if (!this.phone.trim()) throw new Error('Enter the mobile number registered to this wallet.');
            const couponCode = this.paymentCouponCode ?? String(this.couponInput?.value || '').trim();
            const signature = [this.activeProvider?.code || '', amount, this.selectedInstitution.swift_code, this.selectedPaymentType, this.phone, couponCode].join('|');
            if (!this.idempotencyKey || this.attemptSignature !== signature) {
                this.idempotencyKey = crypto.randomUUID();
                this.attemptSignature = signature;
            }
            const body = {
                amount,
                idempotency_key: this.idempotencyKey,
                method: this.activeProvider?.code || null,
                swift_code: this.activeProvider?.driver === 'arifpay' ? null : this.selectedInstitution.swift_code,
                payment_type: this.activeProvider?.driver === 'arifpay' ? this.selectedInstitution.payment_type : null,
                payment_initiation_type: this.selectedPaymentType,
                phone: this.phone,
                coupon_code: couponCode,
                expected_entry_fee: this.directFeeTotal.toFixed(2),
                expected_charged_amount: this.chargedTotal.toFixed(2),
            };
            const response = await fetch(config.directPayUrl, {
                method: 'POST',
                credentials: 'include',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': config.csrf,
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify(body),
                signal: controller.signal,
            });
            const payload = await response.json().catch(() => ({}));
            if (! response.ok) {
                const firstError = payload.errors ? Object.values(payload.errors)[0]?.[0] : null;
                throw new Error(firstError || payload.message || 'Direct payment could not be started.');
            }
            this.payment = payload.payment;
            if (this.payment?.redirect_url) {
                window.location.href = this.payment.redirect_url;
                return;
            }
            if (this.payment?.initiation_type === 'OTP') {
                this.step = 'otp';
            } else if (this.payment?.status_url) {
                this.step = 'waiting';
                this.startPolling();
            } else {
                this.step = 'pending';
                this.pollError = 'The provider did not include a status link. Keep the payment reference for support.';
            }
        } catch (error) {
            this.error = error.name === 'AbortError'
                ? 'No response arrived before the request timed out. The payment may still be processing; check your phone and payment status before retrying.'
                : (error.message || 'Direct payment could not be started.');
            this.step = 'amount';
        } finally {
            window.clearTimeout(requestTimeout);
            this.submitting = false;
        }
    },
    async submitOtp() {
        if (this.submitting || !this.payment?.otp_url) return;
        if (!this.otpCode.trim()) {
            this.error = 'Enter the payment verification code.';
            return;
        }
        this.submitting = true;
        this.error = '';
        try {
            const response = await fetch(this.payment.otp_url, {
                method: 'POST',
                credentials: 'include',
                headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': config.csrf, 'X-Requested-With': 'XMLHttpRequest' },
                body: JSON.stringify({ otp_code: this.otpCode.trim() }),
            });
            const payload = await response.json().catch(() => ({}));
            if (!response.ok) throw new Error(payload.message || 'The verification code was not accepted.');
            this.payment = { ...this.payment, ...payload.payment };
            this.otpCode = '';
            if (this.payment?.status_url) {
                this.step = 'waiting';
                this.startPolling();
            } else {
                this.step = 'pending';
                this.pollError = 'The provider did not include a status link. Keep the payment reference for support.';
            }
        } catch (error) {
            this.error = error.message || 'Unable to verify payment.';
        } finally {
            this.submitting = false;
        }
    },
    startPolling() {
        this.stopPolling();
        this.pollStatus();
    },
    stopPolling() {
        if (this.pollTimer) {
            clearTimeout(this.pollTimer);
            this.pollTimer = null;
        }
        this.pollController?.abort();
        this.pollController = null;
    },
    stopProcess() {
        this.stopPolling();
        this.pollError = 'Status checks stopped. A request already sent to StarPay may still be active; check your phone and payment status before retrying.';
        this.step = 'pending';
    },
    async pollStatus() {
        if (!this.open || this.pollBusy || !this.payment?.status_url) return;
        if (this.pollCount >= 60) {
            this.stopPolling();
            this.step = 'pending';
            return;
        }
        this.pollBusy = true;
        const controller = new AbortController();
        this.pollController = controller;
        const requestTimeout = window.setTimeout(() => controller.abort(), 10000);
        try {
            const response = await fetch(this.payment.status_url, {
                credentials: 'include',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                signal: controller.signal,
            });
            const payload = await response.json().catch(() => ({}));
            if (!response.ok) throw new Error(payload.message || 'Could not check payment status.');
            this.payment = { ...this.payment, ...payload.payment };
            this.pollError = '';
            if (payload.payment.status === 'succeeded') {
                if (payload.payment.bonus_award && !this.bonusToastSent) {
                    window.dispatchEvent(new CustomEvent('bonus-received', { detail: payload.payment.bonus_award }));
                    this.bonusToastSent = true;
                }
                this.stopPolling();
                if (payload.payment.bid_error) {
                    this.error = payload.payment.bid_error;
                    this.step = 'bid_error';
                    return;
                }
                this.step = 'success';
            }
            if (['failed', 'discrepancy'].includes(payload.payment.status)) {
                this.stopPolling();
                this.error = payload.payment.failure_reason || 'Payment failed.';
                this.step = 'failed';
            }
            if (payload.payment.status === 'pending') this.schedulePoll();
        } catch (error) {
            if (error.name === 'AbortError') return;
            this.pollError = error.message || 'Network error while checking payment status.';
            this.schedulePoll();
        } finally {
            window.clearTimeout(requestTimeout);
            this.pollBusy = false;
            if (this.pollController === controller) this.pollController = null;
            this.pollCount += 1;
        }
    },
    schedulePoll() {
        if (!this.open) return;
        if (this.pollCount >= 60) {
            this.step = 'pending';
            return;
        }
        this.pollTimer = setTimeout(() => this.pollStatus(), 5000);
    },
    checkStatus() {
        if (!this.payment?.status_url) {
            this.pollError = 'A status check link was not provided. Contact support with the payment reference.';
            this.step = 'pending';
            return;
        }
        this.step = 'waiting';
        this.pollCount = 0;
        this.pollStatus();
    },
    beginNewAttempt() {
        this.idempotencyKey = '';
        this.attemptSignature = '';
        this.payment = null;
        this.error = '';
        this.pollCount = 0;
        this.pollError = '';
        this.step = 'wallets';
        this.loadInstitutions();
    },
    formatMoney(value) {
        return `ETB ${Number(value || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
    },
}));

Alpine.data('loadMore', (endpoint, hasMore = false) => ({
    endpoint,
    page: 1,
    loading: false,
    hasMore,
    async more() {
        if (this.loading || ! this.hasMore) {
            return;
        }
        this.loading = true;
        this.page += 1;
        try {
            const url = new URL(this.endpoint, window.location.origin);
            url.searchParams.set('page', String(this.page));
            url.searchParams.set('ajax', '1');
            const response = await fetch(url.toString(), {
                headers: {
                    Accept: 'text/html',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });
            const html = (await response.text()).trim();
            if (html && this.$refs.list) {
                this.$refs.list.insertAdjacentHTML('beforeend', html);
            }
            this.hasMore = response.headers.get('X-Has-More') === '1';
        } catch (error) {
            this.page -= 1;
        } finally {
            this.loading = false;
        }
    },
}));

Alpine.data('auctionSearchSuggest', (endpoint, initial = '') => ({
    endpoint,
    query: initial || '',
    items: [],
    open: false,
    active: -1,
    async search() {
        const q = this.query.trim();
        if (q.length < 2) {
            this.items = [];
            this.open = false;
            this.active = -1;
            return;
        }
        try {
            const response = await fetch(`${this.endpoint}?q=${encodeURIComponent(q)}`, {
                headers: { Accept: 'application/json' },
            });
            const payload = await response.json();
            this.items = payload.items || [];
            this.open = this.items.length > 0;
            this.active = this.items.length ? 0 : -1;
        } catch (error) {
            this.items = [];
            this.open = false;
        }
    },
    move(step) {
        if (! this.items.length) {
            return;
        }
        const next = this.active + step;
        this.active = Math.max(0, Math.min(this.items.length - 1, next));
    },
    go(url) {
        window.location.href = url;
    },
}));

Alpine.data('nav', () => ({
    open: false,
    menu: false,
    notes: false,
    mobileNotes: false,
    init() {
        window.addEventListener('mobile-auth-open', () => this.closeNav());
    },
    positionMobileNotifications() {
        const header = document.querySelector('.topbar');
        const panel = document.getElementById('mobile-notification-menu');

        if (! header || ! panel) {
            return;
        }

        panel.style.top = `${Math.max(0, Math.ceil(header.getBoundingClientRect().bottom + 8))}px`;
    },
    toggleNav() {
        this.open = !this.open;
        if (this.open) {
            this.menu = false;
            this.notes = false;
            this.mobileNotes = false;
            document.documentElement.classList.add('overflow-hidden');
        } else {
            document.documentElement.classList.remove('overflow-hidden');
        }
    },
    closeNav() {
        this.open = false;
        document.documentElement.classList.remove('overflow-hidden');
    },
}));

Alpine.data('bulkTable', () => ({
    selected: [],
    toggleAll(event) {
        const boxes = this.$root.querySelectorAll('input[name="ids[]"]');
        this.selected = event.target.checked
            ? Array.from(boxes).map((box) => box.value)
            : [];
        boxes.forEach((box) => {
            box.checked = event.target.checked;
        });
    },
    sync() {
        this.selected = Array.from(this.$root.querySelectorAll('input[name="ids[]"]:checked')).map((box) => box.value);
    },
}));

let featuredAuctionsRequest = 0;
document.addEventListener('change', async (event) => {
    const select = event.target.closest('[data-featured-sort]');
    if (!select) return;

    const list = document.getElementById('featured-auctions-list');
    const status = document.getElementById('featured-auctions-status');
    if (!list) return;

    const requestId = ++featuredAuctionsRequest;
    const previousValue = select.dataset.lastValue || select.value;
    select.disabled = true;
    list.setAttribute('aria-busy', 'true');
    if (status) status.textContent = 'Loading live items…';

    try {
        const url = new URL(select.dataset.url, window.location.origin);
        url.searchParams.set('sort', select.value);
        const response = await fetch(url, { headers: { Accept: 'application/json' } });
        if (!response.ok) throw new Error('Unable to load sorted auctions.');
        const payload = await response.json();
        if (requestId !== featuredAuctionsRequest) return;
        list.innerHTML = payload.html;
        Alpine.initTree(list);
        select.dataset.lastValue = select.value;
        if (status) status.textContent = 'Live items updated.';
    } catch {
        if (requestId === featuredAuctionsRequest) {
            select.value = previousValue;
            if (status) status.textContent = 'Could not update the live items. Please try again.';
        }
    } finally {
        if (requestId === featuredAuctionsRequest) {
            select.disabled = false;
            list.removeAttribute('aria-busy');
        }
    }
});

document.addEventListener('submit', async (event) => {
    const form = event.target.closest('form[data-mark-notifications-read]');
    if (!form) return;

    event.preventDefault();
    if (form.dataset.submitting === '1') return;

    const button = form.querySelector('button[type="submit"]');
    const originalLabel = button?.textContent || '';
    const status = form.querySelector('[data-mark-read-status]');
    form.dataset.submitting = '1';
    if (button) {
        button.disabled = true;
        button.textContent = 'Updating…';
    }
    if (status) status.textContent = '';

    try {
        const response = await fetch(form.action, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: new FormData(form),
        });
        const payload = await response.json().catch(() => ({}));
        if (!response.ok || payload.success !== true) {
            throw new Error(payload.message || 'Could not update notifications. Try again.');
        }

        document.querySelectorAll('[data-unread-notification-badge]').forEach((badge) => {
            badge.textContent = '0';
            badge.hidden = true;
        });
        document.querySelectorAll('[data-notification-row]').forEach((row) => row.remove());
        document.querySelectorAll('[data-notification-list]').forEach((list) => {
            if (!list.querySelector('[data-no-notifications]')) {
                const empty = document.createElement('p');
                empty.className = 'px-3.5 py-7 text-center text-xs text-ink/50';
                empty.dataset.noNotifications = '';
                empty.textContent = 'No unread notifications.';
                list.append(empty);
            }
        });
        document.querySelectorAll('form[data-mark-notifications-read]').forEach((readForm) => {
            readForm.dataset.submitting = '1';
            const readButton = readForm.querySelector('button[type="submit"]');
            if (readButton) {
                readButton.disabled = true;
                readButton.textContent = readForm.dataset.markNotificationsRead === 'footer' ? 'Read all' : 'Mark all read';
            }
        });
    } catch (error) {
        if (status) status.textContent = error.message || 'Could not update notifications. Try again.';
        if (button) {
            button.disabled = false;
            button.textContent = originalLabel;
        }
        delete form.dataset.submitting;
    }
});

function initWebPushControls() {
    const controls = [...document.querySelectorAll('[data-webpush-controls]')];
    if (!controls.length || window.__yenebidWebPushInitialized) return;
    window.__yenebidWebPushInitialized = true;

    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const publicKey = controls[0].dataset.vapidPublicKey || '';
    const userId = controls[0].dataset.userId || '';
    const buttons = controls.map((control) => control.querySelector('[data-webpush-button]')).filter(Boolean);
    const markerKey = 'yenebid-webpush-subscription';
    const setUi = (label, hint, disabled = false, active = false) => {
        controls.forEach((control) => {
            const button = control.querySelector('[data-webpush-button]');
            const labelElement = button?.querySelector('[data-webpush-label]');
            if (button) {
                button.disabled = disabled;
                if (labelElement) labelElement.textContent = label;
                button.setAttribute('aria-pressed', String(active));
                button.setAttribute('aria-label', active ? 'Disable browser notifications' : 'Enable browser notifications');
                button.title = hint || (active ? 'Disable browser notifications on this device.' : 'Enable browser notifications on this device.');
                button.setAttribute('aria-busy', String(label === 'Working…'));
            }
        });
    };

    if (!publicKey) {
        setUi('Enable', 'Push notifications are not configured by the site administrator.', true);
        return;
    }
    if (!window.isSecureContext || !('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) {
        setUi('Enable', 'This browser or connection does not support secure web push.', true);
        return;
    }
    if (Notification.permission === 'denied') {
        setUi('Enable', 'Allow notifications in your browser settings, then reload this page.', true);
        return;
    }

    const decodeVapidKey = (key) => {
        const padded = key + '='.repeat((4 - (key.length % 4)) % 4);
        const decoded = atob(padded.replace(/-/g, '+').replace(/_/g, '/'));
        return Uint8Array.from(decoded, (character) => character.charCodeAt(0));
    };
    const subscriptionMarker = async (subscription) => {
        const digest = await crypto.subtle.digest('SHA-256', new TextEncoder().encode(subscription.endpoint));
        const endpointHash = [...new Uint8Array(digest)].map((byte) => byte.toString(16).padStart(2, '0')).join('');
        return `${userId}:${endpointHash}`;
    };
    const isSubscriptionSynced = async (subscription) => {
        try {
            return sessionStorage.getItem(markerKey) === await subscriptionMarker(subscription);
        } catch {
            return false;
        }
    };
    const saveSubscription = async (subscription) => {
        if (await isSubscriptionSynced(subscription)) return;
        const response = await fetch(controls[0].dataset.storeUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify(subscription.toJSON()),
        });
        const payload = await response.json().catch(() => ({}));
        if (!response.ok) throw new Error(payload.message || 'Could not enable push notifications.');
        try {
            sessionStorage.setItem(markerKey, await subscriptionMarker(subscription));
        } catch {
            // The subscription remains functional if browser storage is unavailable.
        }
    };
    let registrationPromise;
    const getRegistration = () => {
        registrationPromise ||= navigator.serviceWorker.register('/sw.js', { scope: '/' });
        return registrationPromise;
    };
    const syncSubscriptionState = async () => {
        try {
            const registration = await getRegistration();
            const subscription = await registration.pushManager.getSubscription();
            if (subscription && Notification.permission === 'granted') {
                await saveSubscription(subscription);
                setUi('Disable', 'Push notifications are enabled on this device.', false, true);
            } else {
                setUi('Enable', 'Enable browser permission to receive account updates. iPhone and iPad require adding YeneBid to the Home Screen.');
            }
        } catch {
            setUi('Enable', 'Could not set up notifications. Reload and check your browser settings.', false);
        }
    };

    buttons.forEach((button) => {
        if (button.dataset.bound === '1') return;
        button.dataset.bound = '1';
        button.addEventListener('click', async () => {
            button.disabled = true;
            setUi('Working…', 'Updating browser notifications.', true);
            try {
                const registration = await getRegistration();
                let subscription = await registration.pushManager.getSubscription();
                if (subscription && Notification.permission === 'granted' && await isSubscriptionSynced(subscription)) {
                    const response = await fetch(controls[0].dataset.deleteUrl, {
                        method: 'DELETE',
                        credentials: 'same-origin',
                        headers: {
                            Accept: 'application/json',
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': csrfToken,
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                        body: JSON.stringify({ endpoint: subscription.endpoint }),
                    });
                    if (!response.ok) throw new Error('Could not disable push notifications on this device.');
                    await subscription.unsubscribe();
                    try {
                        sessionStorage.removeItem(markerKey);
                    } catch {
                        // No action needed when browser storage is unavailable.
                    }
                    setUi('Enable', 'Push notifications are disabled on this device.');
                    return;
                }

                if (Notification.permission !== 'granted') {
                    const permission = await Notification.requestPermission();
                    if (permission !== 'granted') throw new Error('Browser permission was not granted.');
                }
                if (!subscription) {
                    subscription = await registration.pushManager.subscribe({
                        userVisibleOnly: true,
                        applicationServerKey: decodeVapidKey(publicKey),
                    });
                }
                await saveSubscription(subscription);
                setUi('Disable', 'Push notifications are enabled on this device.', false, true);
            } catch (error) {
                setUi('Enable', error.message || 'Could not enable push notifications.');
            }
        });
    });

    navigator.serviceWorker.addEventListener('message', (event) => {
        if (event.data?.type !== 'yenebid-push') return;
        const payload = event.data.payload || {};
        const unread = Math.max(0, Number(payload.unreadCount) || 0);
        document.querySelectorAll('[data-unread-notification-badge]').forEach((badge) => {
            badge.textContent = String(unread);
            badge.hidden = unread === 0;
        });
        document.querySelectorAll('form[data-mark-notifications-read]').forEach((form) => {
            const button = form.querySelector('button[type="submit"]');
            if (button) button.disabled = unread === 0;
            if (unread > 0) delete form.dataset.submitting;
        });
        if (!payload.id) return;
        const notificationId = String(payload.id);
        const requested = payload.url || '/notifications';
        let destination = new URL('/notifications', window.location.origin);
        try {
            const candidate = new URL(requested, window.location.origin);
            if (candidate.origin === window.location.origin) destination = candidate;
        } catch {
            // Keep the safe local notifications page.
        }
        document.querySelectorAll('[data-notification-list]').forEach((list) => {
            if ([...list.querySelectorAll('[data-notification-id]')].some((row) => row.dataset.notificationId === notificationId)) return;
            list.querySelector('[data-no-notifications]')?.remove();
            const link = document.createElement('a');
            link.href = destination.href;
            link.dataset.notificationRow = '';
            link.dataset.notificationId = notificationId;
            link.className = 'block border-b border-line/70 px-3.5 py-2.5 text-left hover:bg-brand-soft/50';
            const title = document.createElement('p');
            title.className = 'text-xs font-semibold leading-snug text-ink';
            title.textContent = payload.title || 'YeneBid update';
            const body = document.createElement('p');
            body.className = 'mt-0.5 line-clamp-2 text-[11px] leading-snug text-ink/55';
            body.textContent = payload.body || '';
            link.append(title, body);
            list.prepend(link);
        });
    });

    syncSubscriptionState();
}

const mobileAuthQuery = window.matchMedia('(max-width: 767px)');

document.querySelectorAll('[data-auth-loading-form]').forEach((form) => {
    const button = form.querySelector('[data-auth-submit]');
    const label = button?.querySelector('[data-auth-submit-label]');
    const spinner = button?.querySelector('[data-auth-spinner]');
    const initialLabel = label?.textContent?.trim() || 'Continue';

    form.addEventListener('submit', () => {
        if (!button || button.disabled || form.dataset.authLoading === '1') return;

        form.dataset.authLoading = '1';
        button.disabled = true;
        button.setAttribute('aria-busy', 'true');
        if (label) label.textContent = form.dataset.loadingLabel || 'Please wait…';
        if (spinner) spinner.hidden = false;
    });

    window.addEventListener('pageshow', () => {
        if (form.dataset.authLoading !== '1') return;
        form.dataset.authLoading = '0';
        button.disabled = false;
        button.removeAttribute('aria-busy');
        if (label) label.textContent = initialLabel;
        if (spinner) spinner.hidden = true;
    });
});

document.addEventListener('click', (event) => {
    if (!mobileAuthQuery.matches) return;
    const anchor = event.target.closest('a[href]');
    if (!anchor || anchor.closest('[data-mobile-auth-sheet]')) return;

    let targetUrl;
    try {
        targetUrl = new URL(anchor.href, window.location.href);
    } catch {
        return;
    }
    if (targetUrl.origin !== window.location.origin) return;

    const path = targetUrl.pathname.replace(/\/+$/, '');
    const explicitTab = anchor.dataset.mobileAuthOpen;
    const targetTab = explicitTab === 'register' || explicitTab === 'login'
        ? explicitTab
        : path === '/register' ? 'register' : path === '/login' ? 'login' : null;
    if (!targetTab) return;

    event.preventDefault();
    const continuation = anchor.dataset.mobileAuthContinue === 'bid' ? '#place-bid' : window.location.hash;
    const returnTo = anchor.dataset.mobileAuthContinue === 'profile'
        ? `${targetUrl.pathname}${targetUrl.search}${targetUrl.hash}`
        : `${window.location.pathname}${window.location.search}${continuation}`;
    document.querySelectorAll('[data-mobile-auth-return]').forEach((input) => {
        input.value = returnTo;
    });
    window.dispatchEvent(new CustomEvent('mobile-auth-open', { detail: { tab: targetTab } }));
});

document.querySelectorAll('[data-mobile-auth-form]').forEach((form) => {
    const button = form.querySelector('[data-mobile-auth-submit]');
    const label = button?.querySelector('[data-auth-submit-label]');
    const spinner = button?.querySelector('[data-auth-spinner]');
    const errorBox = form.querySelector('[data-mobile-auth-errors]');
    const initialLabel = label?.textContent?.trim() || 'Continue';

    const showErrors = (messages) => {
        if (!errorBox) return;
        const safeMessages = messages.map((message) => String(message).trim()).filter(Boolean);
        errorBox.replaceChildren(...(safeMessages.length ? safeMessages : ['Please check the information and try again.']).map((message) => {
            const item = document.createElement('p');
            item.textContent = message;
            return item;
        }));
        errorBox.hidden = false;
        errorBox.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
    };

    form.addEventListener('invalid', (event) => {
        if (!mobileAuthQuery.matches || !event.target?.validationMessage) return;
        event.preventDefault();
        showErrors([event.target.validationMessage]);
    }, true);

    form.addEventListener('submit', async (event) => {
        if (!mobileAuthQuery.matches) return;
        event.preventDefault();
        if (!button || button.disabled || form.dataset.mobileAuthPending === '1') return;

        const password = form.querySelector('[data-mobile-register-password]');
        const confirmation = form.querySelector('[data-mobile-password-confirmation]');
        if (password && confirmation) confirmation.value = password.value;

        form.dataset.mobileAuthPending = '1';
        errorBox?.replaceChildren();
        if (errorBox) errorBox.hidden = true;
        button.disabled = true;
        button.setAttribute('aria-busy', 'true');
        if (label) label.textContent = form.dataset.loadingLabel || 'Please wait…';
        if (spinner) spinner.hidden = false;

        let navigating = false;
        try {
            const response = await fetch(form.action, {
                method: (form.method || 'POST').toUpperCase(),
                body: new FormData(form),
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-Mobile-Auth': '1',
                },
            });
            const contentType = response.headers.get('content-type') || '';
            const payload = contentType.includes('application/json') ? await response.json() : null;

            if (response.ok) {
                const destination = payload?.redirect || (response.redirected ? response.url : window.location.href);
                const target = new URL(destination, window.location.href);
                if (target.origin !== window.location.origin) {
                    throw new Error('The sign-in response returned an unexpected destination.');
                }
                window.location.assign(target.href);
                navigating = true;
                return;
            }

            const validationMessages = Object.values(payload?.errors || {}).flat();
            if (validationMessages.length) {
                showErrors(validationMessages);
            } else if (response.status === 419) {
                showErrors(['Your session expired. Refresh the page and try again.']);
            } else {
                showErrors([payload?.message || 'We could not complete that request. Please try again.']);
            }
        } catch (error) {
            showErrors([error instanceof Error && error.message.includes('unexpected destination')
                ? error.message
                : 'Connection problem. Check your internet and try again.']);
        } finally {
            if (!navigating) {
                form.dataset.mobileAuthPending = '0';
                button.disabled = false;
                button.removeAttribute('aria-busy');
                if (label) label.textContent = initialLabel;
                if (spinner) spinner.hidden = true;
            }
        }
    });
});

document.querySelectorAll('[data-mobile-register-password]').forEach((passwordInput) => {
    const confirmation = passwordInput.closest('form')?.querySelector('[data-mobile-password-confirmation]');
    const syncConfirmation = () => {
        if (confirmation) confirmation.value = passwordInput.value;
    };
    passwordInput.addEventListener('input', syncConfirmation);
    syncConfirmation();
});

document.querySelectorAll('.mobile-auth-phone input').forEach((phoneInput) => {
    phoneInput.addEventListener('input', () => {
        phoneInput.value = phoneInput.value.replace(/\D/g, '').slice(0, 9);
    });
});

document.querySelectorAll('[data-mobile-telegram-start]').forEach((startForm) => {
    const statusLine = document.querySelector('[data-mobile-telegram-status]');
    const phoneInput = document.querySelector('[data-mobile-registration-phone]');
    const registerButton = document.querySelector('[data-mobile-auth-form][action$="/register"] [data-mobile-auth-submit]');
    const statusUrl = startForm.dataset.statusUrl;
    let timer = null;
    let polling = false;

    const stopPolling = () => {
        window.clearTimeout(timer);
        polling = false;
    };
    const pollStatus = async () => {
        if (polling) return;
        polling = true;
        try {
            const response = await fetch(statusUrl, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            });
            if (response.status === 429) {
                const retry = Math.max(5, Number(response.headers.get('Retry-After')) || 6);
                if (statusLine) statusLine.textContent = `Telegram is still checking. Retrying in ${retry} seconds.`;
                timer = window.setTimeout(pollStatus, retry * 1000);
                return;
            }
            if (!response.ok) throw new Error(`Verification status returned ${response.status}.`);
            const result = await response.json();
            if (result.status === 'verified' && result.phone) {
                if (phoneInput) phoneInput.value = result.phone;
                if (registerButton) registerButton.disabled = false;
                if (statusLine) statusLine.textContent = 'Telegram phone verified. You can finish registration.';
                stopPolling();
                return;
            }
            if (result.status === 'expired' || result.status === 'unavailable') {
                if (statusLine) statusLine.textContent = 'Phone verification expired. Start verification again.';
                stopPolling();
                return;
            }
            if (statusLine) statusLine.textContent = 'Waiting for you to share your own Telegram phone in the bot…';
            timer = window.setTimeout(pollStatus, 6000);
        } catch {
            if (statusLine) statusLine.textContent = 'Could not check verification yet. Keep this sheet open and try again.';
            timer = window.setTimeout(pollStatus, 8000);
        } finally {
            polling = false;
        }
    };

    startForm.addEventListener('submit', () => {
        if (statusLine) statusLine.textContent = 'Opening Telegram. Share your own phone number, then return here.';
        window.clearTimeout(timer);
        timer = window.setTimeout(pollStatus, 1200);
    });
    if (startForm.dataset.challengeActive === '1') {
        timer = window.setTimeout(pollStatus, 1200);
    }
});

const auctionListing = document.querySelector('[data-auction-listing]');
if (auctionListing) {
    const resultsRegion = auctionListing.querySelector('[data-auction-results]');
    const heroRegion = auctionListing.querySelector('#auction-hero-region');
    const listStatus = auctionListing.querySelector('[data-auction-list-status]');
    let activeRequest = null;
    let requestId = 0;
    let pageRequest = null;
    let pageRequestId = 0;
    let pageObserver = null;
    let loadStatusTimer = null;
    let autoLoadPaused = false;

    const syncListingControls = (url) => {
        const status = url.searchParams.get('status') || 'live';
        const filterForm = auctionListing.querySelector('#auction-filters');
        const sortForm = auctionListing.querySelector('#auction-sort');
        auctionListing.querySelectorAll('[data-auction-status-link]').forEach((link) => {
            const selected = link.dataset.auctionStatusLink === status;
            link.classList.toggle('pill-link-active', selected);
            if (selected) link.setAttribute('aria-current', 'page');
            else link.removeAttribute('aria-current');
        });
        [filterForm, sortForm].forEach((form) => {
            const input = form?.querySelector('input[name="status"]');
            if (input) input.value = status;
        });
        const categoryValue = url.searchParams.get('category') || '';
        const searchValue = url.searchParams.get('q') || '';
        const sortValue = url.searchParams.get('sort') || 'expiry';
        const category = filterForm?.querySelector('[name="category"]');
        const search = filterForm?.querySelector('[name="q"]');
        const filterSort = filterForm?.querySelector('input[name="sort"]');
        const sort = sortForm?.querySelector('select[name="sort"]');
        const sortCategory = sortForm?.querySelector('input[name="category"]');
        const sortSearch = sortForm?.querySelector('input[name="q"]');
        if (category) category.value = categoryValue;
        if (search) search.value = searchValue;
        if (filterSort) filterSort.value = sortValue;
        if (sort) sort.value = sortValue;
        if (sortCategory) sortCategory.value = categoryValue;
        if (sortSearch) sortSearch.value = searchValue;
    };

    const setLoadMoreStatus = (message) => {
        const status = resultsRegion?.querySelector('[data-auction-load-status]');
        if (!status) return;
        status.textContent = message;
        status.hidden = !message;
    };

    const setRetryVisible = (visible) => {
        const button = resultsRegion?.querySelector('[data-auction-load-retry]');
        if (button) button.hidden = !visible;
    };

    const syncPageObserver = () => {
        if (!pageObserver || !resultsRegion) return;
        pageObserver.disconnect();
        if (autoLoadPaused) return;
        const sentinel = resultsRegion.querySelector('[data-auction-load-more]');
        if (sentinel?.dataset.hasMore === '1' && sentinel.dataset.nextPageUrl) {
            pageObserver.observe(sentinel);
        }
    };

    const loadNextAuctionPage = async () => {
        const sentinel = resultsRegion?.querySelector('[data-auction-load-more]');
        if (!sentinel || sentinel.dataset.hasMore !== '1' || !sentinel.dataset.nextPageUrl
            || pageRequest || activeRequest) return;

        const url = new URL(sentinel.dataset.nextPageUrl, window.location.href);
        if (url.origin !== window.location.origin) return;
        url.searchParams.set('append', '1');

        const controller = new AbortController();
        pageRequest = controller;
        const currentPageRequestId = ++pageRequestId;
        setRetryVisible(false);
        resultsRegion.setAttribute('aria-busy', 'true');
        setLoadMoreStatus('Loading more auctions…');

        try {
            const response = await fetch(url.href, {
                credentials: 'same-origin',
                signal: controller.signal,
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            if (!response.ok) throw new Error(`Auction page returned ${response.status}.`);
            const payload = await response.json();
            if (typeof payload.resultsHtml !== 'string' || typeof payload.hasMorePages !== 'boolean'
                || (payload.hasMorePages && typeof payload.nextPageUrl !== 'string')) {
                throw new Error('Auction page response was incomplete.');
            }
            if (currentPageRequestId !== pageRequestId) return;

            const template = document.createElement('template');
            template.innerHTML = payload.resultsHtml;
            const incomingGrid = template.content.querySelector('[data-auction-grid]');
            const currentGrid = resultsRegion.querySelector('[data-auction-grid]');
            if (!incomingGrid || !currentGrid) throw new Error('Auction cards were missing from the response.');

            [...incomingGrid.children]
                .filter((card) => !card.hasAttribute('data-auction-empty-state'))
                .forEach((card) => currentGrid.append(card));

            const incomingPagination = template.content.querySelector('[data-auction-pagination]');
            const currentPagination = resultsRegion.querySelector('[data-auction-pagination]');
            if (incomingPagination && currentPagination) currentPagination.replaceWith(incomingPagination);

            const currentSentinel = resultsRegion.querySelector('[data-auction-load-more]');
            if (currentSentinel) {
                currentSentinel.dataset.hasMore = payload.hasMorePages ? '1' : '0';
                currentSentinel.dataset.nextPageUrl = payload.nextPageUrl || '';
            }

            setRetryVisible(false);
            if (payload.hasMorePages) {
                autoLoadPaused = false;
                setLoadMoreStatus(`Loaded ${Number(payload.count) || 0} more auctions.`);
                window.clearTimeout(loadStatusTimer);
                loadStatusTimer = window.setTimeout(() => setLoadMoreStatus(''), 1800);
            } else {
                setLoadMoreStatus('You’ve reached the end of this list.');
            }
            auctionListing.dispatchEvent(new CustomEvent('auction-list:page-loaded', { detail: payload }));
        } catch (error) {
            if (error.name !== 'AbortError' && currentPageRequestId === pageRequestId) {
                autoLoadPaused = true;
                pageObserver?.disconnect();
                setLoadMoreStatus('Could not load more auctions. Try again.');
                setRetryVisible(true);
            }
        } finally {
            if (currentPageRequestId === pageRequestId) {
                pageRequest = null;
                resultsRegion.setAttribute('aria-busy', 'false');
                syncPageObserver();
            }
        }
    };

    const loadAuctionUrl = async (url, { pushState = true } = {}) => {
        if (!resultsRegion || url.origin !== window.location.origin) return;
        activeRequest?.abort();
        autoLoadPaused = false;
        pageRequestId += 1;
        pageRequest?.abort();
        pageRequest = null;
        pageObserver?.disconnect();
        const controller = new AbortController();
        activeRequest = controller;
        const currentRequestId = ++requestId;
        resultsRegion.setAttribute('aria-busy', 'true');
        resultsRegion.classList.add('is-loading');
        if (listStatus) listStatus.textContent = 'Loading auctions…';

        try {
            const response = await fetch(url.href, {
                credentials: 'same-origin',
                signal: controller.signal,
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            if (!response.ok) throw new Error(`Auction list returned ${response.status}.`);
            const payload = await response.json();
            if (typeof payload.resultsHtml !== 'string' || typeof payload.heroHtml !== 'string') {
                throw new Error('Auction list response was incomplete.');
            }
            if (currentRequestId !== requestId) return;
            resultsRegion.innerHTML = payload.resultsHtml;
            setRetryVisible(false);
            setLoadMoreStatus('');
            if (heroRegion) heroRegion.innerHTML = payload.heroHtml;
            syncListingControls(url);
            syncPageObserver();
            if (pushState) window.history.pushState({ auctionListing: true }, '', url.href);
            if (listStatus) {
                const total = Number(payload.total) || 0;
                listStatus.textContent = `${total} auction${total === 1 ? '' : 's'} found.`;
            }
            auctionListing.dispatchEvent(new CustomEvent('auction-list:updated', { detail: payload }));
        } catch (error) {
            if (error.name !== 'AbortError' && currentRequestId === requestId && listStatus) {
                listStatus.textContent = 'Could not load auctions. Check your connection and try again.';
            }
        } finally {
            if (currentRequestId === requestId) {
                resultsRegion.setAttribute('aria-busy', 'false');
                resultsRegion.classList.remove('is-loading');
                activeRequest = null;
                syncPageObserver();
            }
        }
    };

    if (resultsRegion && 'IntersectionObserver' in window) {
        resultsRegion.classList.add('has-infinite-scroll');
        pageObserver = new IntersectionObserver((entries) => {
            if (entries.some((entry) => entry.isIntersecting)) loadNextAuctionPage();
        }, { rootMargin: '650px 0px', threshold: 0 });
        syncPageObserver();
    }

    resultsRegion?.addEventListener('click', (event) => {
        if (!(event.target instanceof Element) || !event.target.closest('[data-auction-load-retry]')) return;
        autoLoadPaused = false;
        loadNextAuctionPage();
    });

    auctionListing.addEventListener('click', (event) => {
        const link = event.target.closest('.pill-nav a, [data-auction-results] nav[role="navigation"] a, [data-auction-results] nav[aria-label] a');
        if (!link || !auctionListing.contains(link) || event.defaultPrevented || event.button !== 0
            || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || link.target === '_blank') return;
        const url = new URL(link.href, window.location.href);
        if (url.origin !== window.location.origin) return;
        event.preventDefault();
        loadAuctionUrl(url);
    });

    auctionListing.addEventListener('submit', (event) => {
        const form = event.target.closest('[data-auction-filter-form]');
        if (!form) return;
        event.preventDefault();
        const url = new URL(form.action || window.location.href, window.location.href);
        url.search = '';
        for (const [key, value] of new FormData(form).entries()) {
            const normalized = String(value).trim();
            if (normalized) url.searchParams.append(key, normalized);
        }
        loadAuctionUrl(url);
    });

    window.addEventListener('popstate', () => {
        loadAuctionUrl(new URL(window.location.href), { pushState: false });
    });
    syncListingControls(new URL(window.location.href));
}

function initWinnersDateRanges() {
    document.querySelectorAll('[data-winners-date-range]').forEach((range) => {
        const from = range.querySelector('input[name="from"]');
        const to = range.querySelector('input[name="to"]');
        if (!from || !to) return;

        const syncBounds = () => {
            from.max = to.value || '';
            to.min = from.value || '';
        };

        from.addEventListener('change', syncBounds);
        to.addEventListener('change', syncBounds);
        syncBounds();
    });
}

function initNotificationPolling() {
    const root = document.querySelector('[data-notification-poller]');
    if (!root) return;

    const pollUrl = new URL(root.dataset.pollUrl, window.location.href);
    const badges = [...document.querySelectorAll('[data-unread-notification-badge]')];
    let cursor = Number(root.dataset.afterId) || 0;
    let timer = null;
    let inFlight = false;
    let visibleToastCount = 0;
    const notificationQueue = [];

    const dismissToast = (toast) => {
        if (!toast || toast.dataset.dismissPending === '1') return;
        toast.dataset.dismissPending = '1';
        toast.classList.add('notification-toast--closing');
        window.setTimeout(() => {
            toast.remove();
            visibleToastCount = Math.max(0, visibleToastCount - 1);
            flushNotificationQueue();
        }, 180);
    };

    const renderToast = (notification) => {
        const toast = document.createElement('article');
        toast.className = 'notification-toast';
        toast.setAttribute('role', 'status');

        const header = document.createElement('div');
        header.className = 'notification-toast__header';
        const titleGroup = document.createElement('div');
        titleGroup.className = 'notification-toast__title-group';

        const eyebrow = document.createElement('span');
        eyebrow.className = 'notification-toast__eyebrow';
        eyebrow.textContent = 'New notification';
        const title = document.createElement('strong');
        title.className = 'notification-toast__title';
        title.textContent = notification.title || 'YeneBid update';
        titleGroup.append(eyebrow, title);

        const close = document.createElement('button');
        close.type = 'button';
        close.className = 'notification-toast__close';
        close.setAttribute('aria-label', 'Dismiss notification');
        close.textContent = '×';
        close.addEventListener('click', () => dismissToast(toast));
        header.append(titleGroup, close);

        const body = document.createElement('p');
        body.className = 'notification-toast__body';
        body.textContent = notification.body || '';
        toast.append(header, body);

        const template = root.dataset.readUrlTemplate || '';
        const actionUrl = new URL(
            template.replace('NOTIFICATION_ID', encodeURIComponent(String(notification.id))),
            window.location.href,
        );
        if (actionUrl.origin === window.location.origin) {
            const form = document.createElement('form');
            form.method = 'POST';
            form.action = actionUrl.href;
            form.className = 'notification-toast__actions';

            const csrf = document.createElement('input');
            csrf.type = 'hidden';
            csrf.name = '_token';
            csrf.value = root.dataset.csrf || '';
            const open = document.createElement('button');
            open.type = 'submit';
            open.className = 'notification-toast__open';
            open.textContent = 'Open notification';
            form.append(csrf, open);
            toast.append(form);
        }

        root.append(toast);
        visibleToastCount += 1;
        window.setTimeout(() => {
            if (toast.isConnected) dismissToast(toast);
        }, 9000);
    };

    const flushNotificationQueue = () => {
        while (root.isConnected && visibleToastCount < 3 && notificationQueue.length) {
            renderToast(notificationQueue.shift());
        }
    };

    const queueNotification = (notification) => {
        notificationQueue.push(notification);
        flushNotificationQueue();
    };

    const updateUnreadBadge = (count) => {
        const unread = Math.max(0, Number(count) || 0);
        badges.forEach((badge) => {
            badge.textContent = String(unread);
            badge.hidden = unread === 0;
        });
    };

    const poll = async () => {
        timer = null;
        if (!root.isConnected) return;
        if (document.hidden) {
            timer = window.setTimeout(poll, 45000);
            return;
        }
        if (inFlight) return;

        inFlight = true;
        let nextDelay = 15000;
        try {
            const url = new URL(pollUrl.href);
            url.searchParams.set('after_id', String(cursor));
            const response = await fetch(url.href, {
                credentials: 'same-origin',
                cache: 'no-store',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            if (response.status === 401 || response.status === 419) {
                root.remove();
                return;
            }
            if (!response.ok) throw new Error(`Notification poll returned ${response.status}.`);

            const payload = await response.json();
            if (!Array.isArray(payload.notifications)) throw new Error('Notification response was incomplete.');
            const nextCursor = Number(payload.cursor);
            if (Number.isSafeInteger(nextCursor) && nextCursor >= cursor) cursor = nextCursor;
            root.dataset.afterId = String(cursor);
            updateUnreadBadge(payload.unread_count);
            payload.notifications.forEach(queueNotification);
            if (payload.has_more) nextDelay = 650;
        } catch {
            nextDelay = 45000;
        } finally {
            inFlight = false;
            if (root.isConnected) timer = window.setTimeout(poll, nextDelay);
        }
    };

    document.addEventListener('visibilitychange', () => {
        if (!document.hidden && root.isConnected) {
            window.clearTimeout(timer);
            timer = window.setTimeout(poll, 250);
        }
    });

    timer = window.setTimeout(poll, 1800);
}

function initWinnerDateRanges() {
    document.querySelectorAll('[data-winners-date-range]').forEach((range) => {
        const from = range.querySelector('input[name="from"]');
        const to = range.querySelector('input[name="to"]');
        if (!from || !to) return;

        const syncBounds = () => {
            from.max = to.value || '';
            to.min = from.value || '';
        };

        from.addEventListener('change', syncBounds);
        to.addEventListener('change', syncBounds);
        syncBounds();
    });
}

Alpine.start();
initModernSelects();
initWinnerDateRanges();
initWebPushControls();
initCouponBonusDrawer();

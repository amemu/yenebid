<?php

namespace App\Http\Controllers;

use App\Models\Content;
use App\Models\Role;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\BonusService;
use App\Services\VerificationService;
use App\Support\EthiopianPhone;
use App\Support\TelegramAuth;
use App\Support\TelegramRegistrationChallenge;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function __construct(
        private readonly VerificationService $verification,
        private readonly AuditLogger $audit,
    ) {}

    public function showRegister(Request $request)
    {
        $smsOtpEnabled = $this->verification->usesSmsOtp();
        if (! $smsOtpEnabled && ! $request->session()->has('registration_telegram_state')) {
            $request->session()->put('registration_telegram_state', Str::random(40));
        }

        $telegramRegistration = $smsOtpEnabled ? null : $this->registrationTelegram($request);
        $verifiedPhone = $telegramRegistration ? $this->registrationVerifiedPhone($request) : null;

        return view('auth.register', [
            'heroImageUrl' => Content::query()->where('slug', 'register')->where('is_published', true)->first()?->heroImageUrl(),
            'telegramLoginEnabled' => TelegramAuth::loginWidgetEnabled(),
            'telegramBotUsername' => TelegramAuth::botUsername(),
            'telegramRegistration' => $telegramRegistration,
            'telegramRegistrationState' => $request->session()->get('registration_telegram_state'),
            'telegramPhone' => $verifiedPhone ? EthiopianPhone::localDigits($verifiedPhone) : '',
            'telegramPhoneVerified' => $verifiedPhone !== null,
            'telegramPhoneChallengeActive' => $request->session()->has('registration_telegram_phone_challenge'),
            'smsOtpEnabled' => $smsOtpEnabled,
            'smsOtpReady' => $this->verification->smsOtpReady(),
        ]);
    }

    public function connectTelegramForRegistration(Request $request)
    {
        abort_unless(! $this->verification->usesSmsOtp() && TelegramAuth::loginWidgetEnabled(), 404);
        $state = $request->session()->get('registration_telegram_state');
        if (! is_string($state) || ! is_string($request->query('state'))
            || ! hash_equals($state, $request->query('state'))) {
            return redirect()->to($this->mobileAuthReturnUrl($request))->withErrors([
                'telegram' => 'Your Telegram connection expired. Please connect Telegram again from this registration page.',
            ]);
        }

        $payload = $request->only([
            'id', 'first_name', 'last_name', 'username', 'photo_url', 'auth_date', 'hash',
            'allows_write_to_pm',
        ]);
        if (! TelegramAuth::verifyLoginPayload($payload)) {
            return redirect()->to($this->mobileAuthReturnUrl($request))->withErrors([
                'telegram' => 'Telegram could not be verified. Please connect again.',
            ]);
        }
        if (User::query()->where('telegram_id', (string) $payload['id'])->exists()) {
            return redirect()->to(route('login'))->with('error', 'This Telegram account is already linked. Sign in or use password recovery instead.');
        }

        $request->session()->regenerate();
        $request->session()->put('registration_telegram', [
            'id' => (string) $payload['id'],
            'username' => $payload['username'] ?? null,
            'first_name' => $payload['first_name'] ?? '',
            'connected_at' => now()->timestamp,
        ]);
        $request->session()->forget('registration_telegram_state');

        return redirect()->to($this->mobileAuthReturnUrl($request))
            ->with('success', 'Telegram connected. Verify the phone linked to that account, then finish registration to activate your account.')
            ->with('mobile_auth_open_tab', 'register');
    }

    public function startTelegramPhoneVerification(Request $request)
    {
        abort_unless(! $this->verification->usesSmsOtp(), 404);
        $telegram = $this->registrationTelegram($request);
        if (! TelegramAuth::loginWidgetEnabled() || ! $telegram) {
            return redirect()->route('register')->withErrors([
                'telegram' => 'Connect your Telegram account before verifying its phone number.',
            ]);
        }

        $botUsername = ltrim(TelegramAuth::botUsername(), '@');
        if (! preg_match('/^[A-Za-z0-9_]{5,32}$/', $botUsername)
            || blank(config('services.telegram.bot_token'))
            || blank(config('services.telegram.webhook_secret'))) {
            return redirect()->route('register')->withErrors([
                'telegram' => 'Telegram phone verification is not configured yet. Please try again later or contact support.',
            ]);
        }

        $token = Str::random(40);
        TelegramRegistrationChallenge::issue(
            $token,
            $telegram['id'],
            TelegramRegistrationChallenge::PURPOSE_REGISTRATION,
        );
        $request->session()->put('registration_telegram_phone_challenge', $token);
        $request->session()->forget([
            'registration_telegram_verified_phone',
            'registration_telegram_phone_verified_at',
        ]);

        return redirect()->away('https://t.me/'.$botUsername.'?start=phone_'.$token);
    }

    public function telegramPhoneVerificationStatus(Request $request): JsonResponse
    {
        abort_unless(! $this->verification->usesSmsOtp(), 404);
        $telegram = $this->registrationTelegram($request);
        if (! $telegram) {
            return response()->json(['status' => 'unavailable'], 403);
        }

        $verifiedPhone = $this->registrationVerifiedPhone($request);
        if ($verifiedPhone !== null) {
            return response()->json([
                'status' => 'verified',
                'phone' => EthiopianPhone::localDigits($verifiedPhone),
            ]);
        }

        $token = $request->session()->get('registration_telegram_phone_challenge');
        if (! is_string($token) || $token === '') {
            return response()->json(['status' => 'idle']);
        }

        $challenge = TelegramRegistrationChallenge::find(
            $token,
            $telegram['id'],
            TelegramRegistrationChallenge::PURPOSE_REGISTRATION,
        );
        if (! $challenge) {
            $request->session()->forget('registration_telegram_phone_challenge');

            return response()->json(['status' => 'expired']);
        }

        if (($challenge['status'] ?? null) === 'verified' && is_string($challenge['phone'] ?? null)) {
            $request->session()->put([
                'registration_telegram_verified_phone' => $challenge['phone'],
                'registration_telegram_phone_verified_at' => now()->timestamp,
            ]);

            return response()->json([
                'status' => 'verified',
                'phone' => EthiopianPhone::localDigits($challenge['phone']),
            ]);
        }

        return response()->json(['status' => 'pending']);
    }

    private function registrationTelegram(Request $request): ?array
    {
        $telegram = $request->session()->get('registration_telegram');
        if (! is_array($telegram) || empty($telegram['id'])
            || ($telegram['connected_at'] ?? 0) <= now()->subMinutes(15)->timestamp) {
            $request->session()->forget('registration_telegram');

            return null;
        }

        return $telegram;
    }

    private function registrationVerifiedPhone(Request $request): ?string
    {
        $phone = $request->session()->get('registration_telegram_verified_phone');
        $verifiedAt = (int) $request->session()->get('registration_telegram_phone_verified_at', 0);
        if (! is_string($phone) || $phone === ''
            || $verifiedAt < now()->subMinutes(TelegramRegistrationChallenge::TTL_MINUTES)->timestamp) {
            $request->session()->forget([
                'registration_telegram_verified_phone',
                'registration_telegram_phone_verified_at',
            ]);

            return null;
        }

        return $phone;
    }

    public function register(Request $request)
    {
        $hasMobileReturn = $this->preserveMobileAuthReturn($request);
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:60'],
            'last_name' => ['required', 'string', 'max:60'],
            'phone' => ['required', 'string', 'max:32', EthiopianPhone::rule()],
            'password' => ['required', 'confirmed', PasswordRule::min(4)],
            'address' => ['nullable', 'string', 'max:255'],
            'terms' => ['accepted'],
        ]);

        if ($this->verification->usesSmsOtp()) {
            return $this->registerWithSmsOtp($request, $data);
        }

        $telegram = $this->registrationTelegram($request);
        if (! TelegramAuth::loginWidgetEnabled() || ! $telegram) {
            throw ValidationException::withMessages([
                'telegram' => 'Connect Telegram on the registration page before creating your account.',
            ]);
        }
        if (User::query()->where('telegram_id', $telegram['id'])->exists()) {
            $request->session()->forget('registration_telegram');
            throw ValidationException::withMessages([
                'telegram' => 'This Telegram account is already registered. Please sign in instead.',
            ]);
        }

        $phone = $this->registrationVerifiedPhone($request);
        if (! $phone) {
            throw ValidationException::withMessages([
                'phone' => 'Verify your Telegram phone number before creating your account.',
            ]);
        }
        if (! hash_equals($phone, EthiopianPhone::normalize($data['phone']))) {
            throw ValidationException::withMessages([
                'phone' => 'The mobile number must match the phone verified through Telegram.',
            ]);
        }
        if (User::query()->where('phone', $phone)->exists()) {
            throw ValidationException::withMessages(['phone' => 'This mobile number is already registered.']);
        }

        $user = DB::transaction(function () use ($data, $phone, $telegram): User {
            $user = new User([
                'username' => null,
                'email' => null,
                'phone' => $phone,
                'telegram_id' => $telegram['id'],
                'telegram_username' => $telegram['username'],
                'password' => $data['password'],
                'status' => 'active',
                'phone_verified_at' => now(),
            ]);
            $user->syncDisplayName($data['first_name'], $data['last_name']);
            $user->save();

            $user->profile()->create([
                'address' => $data['address'] ?? null,
                'country' => 'Ethiopia',
                'terms_accepted_at' => now(),
                'privacy_accepted_at' => null,
            ]);

            $role = Role::query()->where('slug', 'participant')->first();
            if ($role) {
                $user->roles()->syncWithoutDetaching([$role->id]);
            }

            return $user;
        });

        $challengeToken = $request->session()->get('registration_telegram_phone_challenge');
        if (is_string($challengeToken)) {
            TelegramRegistrationChallenge::forget($challengeToken);
        }
        $request->session()->forget([
            'registration_telegram',
            'registration_telegram_state',
            'registration_telegram_phone_challenge',
            'registration_telegram_verified_phone',
            'registration_telegram_phone_verified_at',
        ]);
        $this->audit->activity($user, 'registered');
        app(BonusService::class)->awardWelcome($user);
        Auth::login($user);
        $request->session()->regenerate();

        $successMessage = 'Telegram phone verified. Your account is active and ready to use.';
        if ($this->isMobileAuthAjax($request)) {
            $destination = $hasMobileReturn
                ? redirect()->intended(route('dashboard'))->getTargetUrl()
                : route('dashboard');

            return $this->mobileAuthRedirect($request, $destination, 'success', $successMessage);
        }

        return ($hasMobileReturn ? redirect()->intended(route('dashboard')) : redirect()->route('dashboard'))
            ->with('success', $successMessage);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function registerWithSmsOtp(Request $request, array $data)
    {
        if (! $this->verification->smsOtpReady()) {
            throw ValidationException::withMessages([
                'phone' => 'SMS phone verification is not configured. Please contact support.',
            ]);
        }

        $phone = EthiopianPhone::normalize($data['phone']);
        if (User::query()->where('phone', $phone)->exists()) {
            throw ValidationException::withMessages(['phone' => 'This mobile number is already registered.']);
        }

        $user = DB::transaction(function () use ($data, $phone): User {
            $user = new User([
                'username' => null,
                'email' => null,
                'phone' => $phone,
                'telegram_id' => null,
                'telegram_username' => null,
                'password' => $data['password'],
                'status' => 'pending',
                'phone_verified_at' => null,
            ]);
            $user->syncDisplayName($data['first_name'], $data['last_name']);
            $user->save();

            $user->profile()->create([
                'address' => $data['address'] ?? null,
                'country' => 'Ethiopia',
                'terms_accepted_at' => now(),
                'privacy_accepted_at' => null,
            ]);

            $role = Role::query()->where('slug', 'participant')->first();
            if ($role) {
                $user->roles()->syncWithoutDetaching([$role->id]);
            }

            return $user;
        });

        $challengeToken = $request->session()->get('registration_telegram_phone_challenge');
        if (is_string($challengeToken)) {
            TelegramRegistrationChallenge::forget($challengeToken);
        }
        $request->session()->forget([
            'registration_telegram',
            'registration_telegram_state',
            'registration_telegram_phone_challenge',
            'registration_telegram_verified_phone',
            'registration_telegram_phone_verified_at',
        ]);
        $this->audit->activity($user, 'registered', ['verification' => 'sms']);
        app(BonusService::class)->awardWelcome($user);
        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put('registration_otp_pending', true);

        try {
            $this->verification->sendPhoneCode($user);
        } catch (ValidationException) {
            $message = 'Your account was created, but we could not send the SMS code. Use the resend option after checking the phone number.';
            if ($this->isMobileAuthAjax($request)) {
                return $this->mobileAuthRedirect($request, route('dashboard'), 'error', $message);
            }

            return redirect()->route('dashboard')
                ->with('error', $message);
        }

        $message = 'Your account was created. Enter the SMS code to verify your phone number.';
        if ($this->isMobileAuthAjax($request)) {
            return $this->mobileAuthRedirect($request, route('dashboard'), 'success', $message);
        }

        return redirect()->route('dashboard')
            ->with('success', $message);
    }

    public function showLogin()
    {
        return view('auth.login', [
            'heroImageUrl' => Content::query()->where('slug', 'login')->where('is_published', true)->first()?->heroImageUrl(),
            'telegramAuthEnabled' => TelegramAuth::phoneAuthEnabled(),
            'telegramLoginEnabled' => TelegramAuth::loginWidgetEnabled(),
            'telegramBotUsername' => TelegramAuth::botUsername(),
        ]);
    }

    public function loginWithTelegram(Request $request)
    {
        abort_unless(TelegramAuth::loginWidgetEnabled(), 404);

        $payload = $request->only([
            'id', 'first_name', 'last_name', 'username', 'photo_url', 'auth_date', 'hash',
            'allows_write_to_pm',
        ]);

        if (! TelegramAuth::verifyLoginPayload($payload)) {
            throw ValidationException::withMessages([
                'telegram' => 'Telegram login could not be verified. Please try again.',
            ]);
        }

        $telegramId = (string) $payload['id'];
        $user = User::query()->where('telegram_id', $telegramId)->first();

        if (! $user) {
            return redirect()
                ->route('login')
                ->with('telegram_unlinked', true);
        }

        if ($user->status !== 'active') {
            throw ValidationException::withMessages(['telegram' => 'This account is not active.']);
        }

        if ($user->two_factor_enabled) {
            $request->session()->put('pending_2fa_user', $user->id);
            $this->verification->sendLoginCode($user);

            if ($this->isMobileAuthAjax($request)) {
                return $this->mobileAuthRedirect($request, route('two-factor.challenge'));
            }

            return redirect()->route('two-factor.challenge');
        }

        Auth::login($user, true);
        $request->session()->regenerate();
        $user->forceFill([
            'last_login_at' => now(),
            'telegram_username' => $payload['username'] ?? $user->telegram_username,
        ])->save();
        $this->audit->activity($user, 'login', ['via' => 'telegram']);

        return redirect()->intended(route('dashboard'));
    }

    public function login(Request $request)
    {
        $this->preserveMobileAuthReturn($request);
        $credentials = $request->validate([
            'phone' => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);

        $phone = EthiopianPhone::normalize($credentials['phone']);
        $key = $phone.'|'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages([
                'phone' => 'Too many sign-in attempts. Try again in '.RateLimiter::availableIn($key).' seconds.',
            ]);
        }

        $user = User::query()->where('phone', $phone)->first();
        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            RateLimiter::hit($key, 60);
            $this->audit->activity(null, 'login_failed', ['phone' => $phone]);
            throw ValidationException::withMessages(['phone' => 'These credentials do not match our records.']);
        }

        if ($user->two_factor_enabled) {
            $request->session()->put('pending_2fa_user', $user->id);
            $this->verification->sendLoginCode($user);

            return redirect()->route('two-factor.challenge');
        }

        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();
        RateLimiter::clear($key);
        $user->forceFill(['last_login_at' => now()])->save();
        $this->audit->activity($user, 'login');

        if ($this->isMobileAuthAjax($request)) {
            return $this->mobileAuthRedirect(
                $request,
                redirect()->intended(route('dashboard'))->getTargetUrl(),
            );
        }

        return redirect()->intended(route('dashboard'));
    }

    private function isMobileAuthAjax(Request $request): bool
    {
        return $request->header('X-Mobile-Auth') === '1';
    }

    private function mobileAuthRedirect(Request $request, string $destination, ?string $flashKey = null, ?string $flashMessage = null): JsonResponse
    {
        if ($flashKey !== null && $flashMessage !== null) {
            $request->session()->flash($flashKey, $flashMessage);
        }

        return response()->json(['redirect' => $destination])
            ->header('Cache-Control', 'no-store');
    }

    private function preserveMobileAuthReturn(Request $request): bool
    {
        $candidate = $request->input('auth_return_to');
        if (! is_string($candidate) || $candidate === '' || str_starts_with($candidate, '//') || str_contains($candidate, '\\')) {
            return false;
        }

        $parts = parse_url($candidate);
        $path = $parts['path'] ?? null;
        if (! is_string($path) || ! str_starts_with($path, '/') || isset($parts['scheme']) || isset($parts['host'])
            || in_array($path, ['/login', '/register', '/forgot-password'], true)) {
            return false;
        }

        $destination = $path.(! empty($parts['query']) ? '?'.$parts['query'] : '')
            .(! empty($parts['fragment']) ? '#'.$parts['fragment'] : '');
        $request->session()->put('url.intended', url($destination));
        return true;
    }

    private function mobileAuthReturnUrl(Request $request): string
    {
        $candidate = $request->session()->pull('mobile_auth_return_to');
        if (! is_string($candidate) || $candidate === '' || str_starts_with($candidate, '//') || str_contains($candidate, '\\')) {
            return route('register');
        }

        $parts = parse_url($candidate);
        $path = $parts['path'] ?? null;
        if (! is_string($path) || ! str_starts_with($path, '/') || isset($parts['scheme']) || isset($parts['host'])
            || in_array($path, ['/login', '/register', '/forgot-password'], true)) {
            return route('register');
        }

        return url($path.(! empty($parts['query']) ? '?'.$parts['query'] : '')
            .(! empty($parts['fragment']) ? '#'.$parts['fragment'] : ''));
    }

    public function showTwoFactor()
    {
        abort_unless(session('pending_2fa_user'), 403);

        return view('auth.two-factor');
    }

    public function confirmTwoFactor(Request $request)
    {
        $data = $request->validate(['code' => ['required', 'digits:6']]);
        $user = User::query()->find(session('pending_2fa_user'));
        abort_unless($user, 403);

        if (! $this->verification->confirmLoginCode($user, $data['code'])) {
            throw ValidationException::withMessages(['code' => 'That code is invalid or expired.']);
        }

        $request->session()->forget('pending_2fa_user');
        Auth::login($user);
        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->save();
        $this->audit->activity($user, 'login');

        return redirect()->intended(route('dashboard'));
    }

    public function logout(Request $request)
    {
        $this->audit->activity($request->user(), 'logout');
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }

    public function showVerifyNotice(Request $request)
    {
        return redirect()->to(route('profile').'#phone')
            ->with('success', 'Verify your phone number to place bids.');
    }

    public function resendVerification(Request $request)
    {
        $this->verification->sendPhoneCode($request->user());

        return redirect()->to(route('profile').'#phone')
            ->with('success', 'A verification code was sent to your mobile number.');
    }

    public function verifyEmail(Request $request, int $id, string $hash)
    {
        return redirect()->route('profile');
    }

    public function showForgot()
    {
        return view('auth.forgot', [
            'telegramBotUsername' => TelegramAuth::botUsername(),
            'smsOtpEnabled' => $this->verification->usesSmsOtp(),
            'smsOtpReady' => $this->verification->smsOtpReady(),
        ]);
    }

    public function sendReset(Request $request)
    {
        $data = $request->validate(['phone' => ['required', 'string']]);
        $phone = EthiopianPhone::normalize($data['phone']);
        $phoneKey = 'password-reset-send:'.hash('sha256', $phone);
        $ipKey = 'password-reset-send-ip:'.$request->ip();
        if (RateLimiter::tooManyAttempts($phoneKey, 1) || RateLimiter::tooManyAttempts($ipKey, 5)) {
            throw ValidationException::withMessages([
                'phone' => 'Please wait before requesting another code. You can request one code per minute.',
            ]);
        }
        RateLimiter::hit($phoneKey, 60);
        RateLimiter::hit($ipKey, 60);
        $user = User::query()->where('phone', $phone)->first();

        $code = (string) random_int(100000, 999999);
        if (! $user || ! $this->verification->dispatchResetCode($user, $code)) {
            $message = $this->verification->usesSmsOtp()
                ? 'We could not send an SMS reset code. Check the registered number and SMS settings, then try again.'
                : 'We could not send a Telegram reset code. Check that this is your registered mobile number, your account has its Telegram ID linked, and you have pressed Start in our bot. If you blocked the bot, unblock it and try again.';
            throw ValidationException::withMessages([
                'phone' => $message,
            ]);
        }

        $user->forceFill([
            'two_factor_code' => Hash::make('reset:'.$code),
            'two_factor_expires_at' => now()->addMinutes(15),
        ])->save();
        $request->session()->put('password_reset_phone', $phone);

        return redirect()->route('password.reset', ['token' => 'otp'])
            ->with('success', 'Your reset code was sent by '.($this->verification->usesSmsOtp() ? 'SMS' : 'Telegram').'. Enter it below with your new password. The code expires in 15 minutes.');
    }

    public function showReset(Request $request, string $token)
    {
        return view('auth.reset', [
            'token' => $token,
            'phone' => session('password_reset_phone', old('phone')),
            'telegramBotUsername' => TelegramAuth::botUsername(),
            'smsOtpEnabled' => $this->verification->usesSmsOtp(),
            'smsOtpReady' => $this->verification->smsOtpReady(),
        ]);
    }

    public function reset(Request $request)
    {
        $data = $request->validate([
            'phone' => ['required', 'string'],
            'code' => ['required', 'digits:6'],
            'password' => ['required', 'confirmed', PasswordRule::min(4)],
        ]);

        $phone = EthiopianPhone::normalize($data['phone']);
        $key = 'password-reset-verify:'.hash('sha256', $phone);
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages([
                'code' => 'Too many incorrect codes. Wait 15 minutes before trying again.',
            ]);
        }

        $updated = DB::transaction(function () use ($phone, $data): bool {
            $user = User::query()->where('phone', $phone)->lockForUpdate()->first();
            if (! $user
                || ! $user->two_factor_code
                || ! $user->two_factor_expires_at
                || now()->greaterThanOrEqualTo($user->two_factor_expires_at)
                || ! Hash::check('reset:'.$data['code'], $user->two_factor_code)
            ) {
                return false;
            }

            $user->forceFill([
                'password' => Hash::make($data['password']),
                'remember_token' => Str::random(60),
                'two_factor_code' => null,
                'two_factor_expires_at' => null,
            ])->save();

            // Remember-token rotation does not invalidate database sessions.
            // Use the same connection and table as Laravel's session handler.
            // Let deletion failures abort recovery instead of reporting success.
            if (config('session.driver') === 'database') {
                DB::connection(config('session.connection'))
                    ->table(config('session.table'))
                    ->where('user_id', $user->getAuthIdentifier())
                    ->delete();
            }

            return true;
        });

        if (! $updated) {
            RateLimiter::hit($key, 900);
            throw ValidationException::withMessages(['code' => 'That reset code is invalid or expired.']);
        }

        RateLimiter::clear($key);
        $request->session()->forget('password_reset_phone');

        return redirect()->route('login')->with('success', 'Password updated. Sign in with your phone number.');
    }
}

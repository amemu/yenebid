<?php

namespace App\Http\Controllers;

use App\Models\AuctionResult;
use App\Models\AuctionSettlement;
use App\Models\Auction;
use App\Models\BonusTransaction;
use App\Models\Category;
use App\Models\PaymentTransaction;
use App\Models\SupportTicket;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\BonusService;
use App\Services\ImageOptimizer;
use App\Services\NotificationService;
use App\Services\VerificationService;
use App\Services\WalletService;
use App\Support\EthiopianPhone;
use App\Support\Reference;
use App\Support\TelegramAuth;
use App\Support\TelegramRegistrationChallenge;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class AccountController extends Controller
{
    public function __construct(
        private readonly VerificationService $verification,
        private readonly AuditLogger $audit,
        private readonly NotificationService $notifications,
        private readonly WalletService $wallets,
    ) {}

    public function dashboard(Request $request)
    {
        $user = $request->user()->load('profile');
        $hasWelcomeAward = BonusTransaction::query()
            ->where('user_id', $user->id)
            ->where('type', 'welcome')
            ->exists();
        if ($user->phone_verified_at && ($user->bonus_reset_at || ! $hasWelcomeAward)) {
            app(BonusService::class)->awardWelcome($user);
        }
        $wallet = $this->wallets->provision($user);
        $transactions = $wallet->transactions()->latest()->limit(7)->get();

        return view('account.dashboard', [
            'user' => $user,
            'phoneOtpRetryAfter' => $this->verification->phoneCodeRetryAfter($user),
            'phoneOtpPending' => ! $user->phone_verified_at
                && filled($user->two_factor_code)
                && $user->two_factor_expires_at?->isFuture(),
            'smsOtpEnabled' => $this->verification->usesSmsOtp(),
            'smsOtpReady' => $this->verification->smsOtpReady(),
            'telegramPhoneEnabled' => TelegramAuth::loginWidgetEnabled(),
            'wallet' => $wallet,
            'pendingDeposits' => PaymentTransaction::query()->walletDeposits()->where('user_id', $user->id)->whereIn('status', ['pending', 'pending_review'])->sum('amount'),
            'totalDeposits' => $wallet->transactions()->where('type', 'deposit')->sum('amount'),
            'totalFees' => (string) \Brick\Math\BigDecimal::of((string) $wallet->transactions()->where('type', 'participation_fee')->sum('amount'))
                ->plus((string) PaymentTransaction::query()->directEntryFees()->where('user_id', $user->id)->sum('amount'))->toScale(2),
            'bidCount' => $user->bids()->where('status', 'accepted')->count(),
            'activeAuctions' => $user->participations()->where('status', 'active')->whereHas('auction', fn ($query) => $query->where('status', 'live'))->count(),
            'recentBonusTotal' => BonusTransaction::query()
                ->where('user_id', $user->id)
                ->where('credited_at', '>=', now('UTC')->subDays(50))
                ->whereIn('status', ['credited', 'used', 'expired'])
                ->sum('amount'),
            'won' => AuctionResult::query()->where('winner_user_id', $user->id)->whereNotNull('published_at')->count(),
            'pendingPayments' => AuctionSettlement::query()->where('user_id', $user->id)->where('status', 'pending')->count(),
            'transactions' => $transactions,
            'myAuctions' => $user->participations()
                ->whereHas('auction', fn ($query) => $query->where('status', '!=', 'archived'))
                ->with(['auction.images', 'auction.result'])->latest('joined_at')->limit(3)->get(),
            'results' => AuctionResult::query()->with('auction')
                ->whereHas('auction', fn ($query) => $query->where('status', '!=', 'archived'))
                ->whereHas('auction.participants', fn ($query) => $query->where('user_id', $user->id))
                ->whereNotNull('published_at')->latest('published_at')->limit(5)->get(),
            'notifications' => $user->platformNotifications()->latest()->limit(3)->get(),
        ]);
    }

    public function winnings(Request $request)
    {
        $data = $request->validate([
            'sort' => ['nullable', 'in:date_newest,date_oldest,amount_high,amount_low,auction_az'],
        ]);
        $sort = $data['sort'] ?? 'date_newest';
        $results = AuctionResult::query()
            ->with(['auction.category', 'auction.images', 'winningBid', 'settlement.delivery'])
            ->where('winner_user_id', $request->user()->id)
            ->whereNotNull('published_at');

        $results = match ($sort) {
            'date_oldest' => $results->orderBy('published_at')->orderBy('id'),
            'amount_high' => $results->orderByDesc('winning_amount')->orderByDesc('published_at'),
            'amount_low' => $results->orderBy('winning_amount')->orderByDesc('published_at'),
            'auction_az' => $results->orderBy(
                AuctionResult::query()->select('title')
                    ->from('auction_items')
                    ->whereColumn('auction_items.id', 'auction_results.auction_id')
                    ->limit(1)
            )->orderByDesc('published_at'),
            default => $results->latest('published_at')->orderByDesc('id'),
        };

        return view('account.winnings', [
            'results' => $results->paginate(12)->withQueryString(),
            'sort' => $sort,
        ]);
    }

    public function auctions(Request $request)
    {
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'auction_status' => ['nullable', 'in:all,draft,scheduled,live,paused,awaiting_approval,completed,completed_no_winner,cancelled'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'condition' => ['nullable', 'in:all,new,used,refurbished'],
            'outcome' => ['nullable', 'in:all,won,not_won'],
            'joined_from' => ['nullable', 'date'],
            'joined_to' => ['nullable', 'date', 'after_or_equal:joined_from'],
            'closes_from' => ['nullable', 'date'],
            'closes_to' => ['nullable', 'date', 'after_or_equal:closes_from'],
            'entry_fee_min' => ['nullable', 'numeric', 'min:0'],
            'entry_fee_max' => ['nullable', 'numeric', 'min:0'],
            'min_bid_from' => ['nullable', 'numeric', 'min:0'],
            'max_bid_to' => ['nullable', 'numeric', 'min:0'],
            'sort' => ['nullable', 'in:joined_newest,joined_oldest,title_az,title_za,category_az,status_az,fee_low,fee_high,closing_soon,closing_latest,bid_low,bid_high,estimated_low,estimated_high'],
        ]);
        $user = $request->user();
        $filters = [
            'q' => trim((string) ($data['q'] ?? '')),
            'auction_status' => $data['auction_status'] ?? 'all',
            'category_id' => (string) ($data['category_id'] ?? ''),
            'condition' => $data['condition'] ?? 'all',
            'outcome' => $data['outcome'] ?? 'all',
            'joined_from' => $data['joined_from'] ?? '',
            'joined_to' => $data['joined_to'] ?? '',
            'closes_from' => $data['closes_from'] ?? '',
            'closes_to' => $data['closes_to'] ?? '',
            'entry_fee_min' => $data['entry_fee_min'] ?? '',
            'entry_fee_max' => $data['entry_fee_max'] ?? '',
            'min_bid_from' => $data['min_bid_from'] ?? '',
            'max_bid_to' => $data['max_bid_to'] ?? '',
            'sort' => $data['sort'] ?? 'joined_newest',
        ];
        $query = $user->participations()
            ->whereHas('auction', fn ($builder) => $builder->where('status', '!=', 'archived'))
            ->with(['auction.category', 'auction.images', 'auction.result']);

        if ($filters['q'] !== '') {
            $like = '%'.$filters['q'].'%';
            $query->whereHas('auction', function ($auction) use ($like): void {
                $auction->where(function ($search) use ($like): void {
                    $search->where('title', 'like', $like)
                        ->orWhere('reference', 'like', $like)
                        ->orWhere('slug', 'like', $like)
                        ->orWhere('description', 'like', $like)
                        ->orWhere('location', 'like', $like)
                        ->orWhere('condition', 'like', $like)
                        ->orWhereHas('category', fn ($category) => $category->where('name', 'like', $like));
                });
            });
        }

        if ($filters['auction_status'] !== 'all') {
            $query->whereHas('auction', fn ($auction) => $auction->where('status', $filters['auction_status']));
        }
        if ($filters['category_id'] !== '') {
            $query->whereHas('auction', fn ($auction) => $auction->where('category_id', $filters['category_id']));
        }
        if ($filters['condition'] !== 'all') {
            $query->whereHas('auction', fn ($auction) => $auction->where('condition', $filters['condition']));
        }
        if ($filters['outcome'] === 'won') {
            $query->whereHas('auction.result', fn ($result) => $result
                ->where('winner_user_id', $user->id)
                ->whereNotNull('published_at'));
        } elseif ($filters['outcome'] === 'not_won') {
            $query->whereDoesntHave('auction.result', fn ($result) => $result
                ->where('winner_user_id', $user->id)
                ->whereNotNull('published_at'));
        }
        if ($filters['joined_from'] !== '') {
            $query->where('joined_at', '>=', $filters['joined_from'].' 00:00:00');
        }
        if ($filters['joined_to'] !== '') {
            $query->where('joined_at', '<=', $filters['joined_to'].' 23:59:59');
        }
        if ($filters['closes_from'] !== '') {
            $query->whereHas('auction', fn ($auction) => $auction->where('closes_at', '>=', $filters['closes_from'].' 00:00:00'));
        }
        if ($filters['closes_to'] !== '') {
            $query->whereHas('auction', fn ($auction) => $auction->where('closes_at', '<=', $filters['closes_to'].' 23:59:59'));
        }
        if ($filters['entry_fee_min'] !== '') {
            $query->where('fee_amount', '>=', $filters['entry_fee_min']);
        }
        if ($filters['entry_fee_max'] !== '') {
            $query->where('fee_amount', '<=', $filters['entry_fee_max']);
        }
        if ($filters['min_bid_from'] !== '') {
            $query->whereHas('auction', fn ($auction) => $auction->where('min_bid', '>=', $filters['min_bid_from']));
        }
        if ($filters['max_bid_to'] !== '') {
            $query->whereHas('auction', fn ($auction) => $auction->where('max_bid', '<=', $filters['max_bid_to']));
        }

        $auctionValue = static fn (string $column) => Auction::query()
            ->select($column)
            ->whereColumn('auction_items.id', 'auction_participants.auction_id')
            ->limit(1);
        $query = match ($filters['sort']) {
            'joined_oldest' => $query->orderBy('joined_at')->orderBy('id'),
            'title_az' => $query->orderBy($auctionValue('title'))->orderByDesc('joined_at'),
            'title_za' => $query->orderByDesc($auctionValue('title'))->orderByDesc('joined_at'),
            'category_az' => $query->orderBy(Auction::query()
                ->join('categories', 'categories.id', '=', 'auction_items.category_id')
                ->select('categories.name')
                ->whereColumn('auction_items.id', 'auction_participants.auction_id')
                ->limit(1))->orderByDesc('joined_at'),
            'status_az' => $query->orderBy($auctionValue('status'))->orderByDesc('joined_at'),
            'fee_low' => $query->orderBy('fee_amount')->orderByDesc('joined_at'),
            'fee_high' => $query->orderByDesc('fee_amount')->orderByDesc('joined_at'),
            'closing_soon' => $query->orderBy($auctionValue('closes_at'))->orderByDesc('joined_at'),
            'closing_latest' => $query->orderByDesc($auctionValue('closes_at'))->orderByDesc('joined_at'),
            'bid_low' => $query->orderBy($auctionValue('min_bid'))->orderByDesc('joined_at'),
            'bid_high' => $query->orderByDesc($auctionValue('max_bid'))->orderByDesc('joined_at'),
            'estimated_low' => $query->orderBy($auctionValue('estimated_value'))->orderByDesc('joined_at'),
            'estimated_high' => $query->orderByDesc($auctionValue('estimated_value'))->orderByDesc('joined_at'),
            default => $query->latest('joined_at')->orderByDesc('id'),
        };

        $participations = $query->paginate(12)->withQueryString();

        if ($request->boolean('ajax')) {
            return response()
                ->view('account.partials.auction-items', ['participations' => $participations])
                ->header('X-Has-More', $participations->hasMorePages() ? '1' : '0');
        }

        return view('account.auctions', [
            'participations' => $participations,
            'filters' => $filters,
            'categories' => Category::query()
                ->whereIn('id', Auction::query()
                    ->where('status', '!=', 'archived')
                    ->whereHas('participants', fn ($participants) => $participants->where('user_id', $user->id))
                    ->whereNotNull('category_id')
                    ->distinct()
                    ->select('category_id'))
                ->orderBy('name')
                ->get(['id', 'name']),
        ]);
    }

    public function bids(Request $request)
    {
        $data = $request->validate([
            'filter' => ['nullable', 'in:active,expired'],
            'q' => ['nullable', 'string', 'max:120'],
        ]);
        $filter = (string) ($data['filter'] ?? 'active') ?: 'active';
        $term = trim((string) ($data['q'] ?? ''));

        $query = $request->user()->bids()
            ->whereHas('auction', fn ($builder) => $builder->where('status', '!=', 'archived'))
            ->with(['auction.images', 'auction.category']);

        if ($filter === 'expired') {
            $query->whereHas('auction', fn ($builder) => $builder->where(function ($inner): void {
                $inner->whereIn('status', ['completed', 'completed_no_winner', 'cancelled'])
                    ->orWhere('closes_at', '<=', now());
            }));
        } else {
            $filter = 'active';
            $query->whereHas('auction', fn ($builder) => $builder->whereIn('status', ['live', 'scheduled', 'paused', 'awaiting_approval'])
                ->where('closes_at', '>', now()));
        }

        if ($term !== '') {
            $like = '%'.$term.'%';
            $query->where(function ($inner) use ($like): void {
                $inner->where('reference', 'like', $like)
                    ->orWhereHas('auction', function ($auction) use ($like): void {
                        $auction->where('title', 'like', $like)
                            ->orWhere('reference', 'like', $like)
                            ->orWhere('slug', 'like', $like);
                    });
            });
        }

        $bids = $query->latest('submitted_at')->paginate(12)->withQueryString();

        if ($request->boolean('ajax')) {
            return response()
                ->view('account.partials.bid-items', ['bids' => $bids])
                ->header('X-Has-More', $bids->hasMorePages() ? '1' : '0');
        }

        return view('account.bids', [
            'bids' => $bids,
            'filter' => $filter,
            'q' => $term,
        ]);
    }

    public function notifications(Request $request)
    {
        $notifications = $request->user()->platformNotifications()->latest()->paginate(10);

        if ($request->boolean('ajax')) {
            return response()
                ->view('account.partials.notification-items', ['notifications' => $notifications])
                ->header('X-Has-More', $notifications->hasMorePages() ? '1' : '0');
        }

        return view('account.notifications', [
            'notifications' => $notifications,
        ]);
    }

    public function notificationUpdates(Request $request)
    {
        $validated = $request->validate([
            'after_id' => ['nullable', 'integer', 'min:0', 'max:2147483647'],
        ]);
        $afterId = (int) ($validated['after_id'] ?? 0);
        $batch = $request->user()
            ->platformNotifications()
            ->where('id', '>', $afterId)
            ->orderBy('id')
            ->limit(11)
            ->get(['id', 'title', 'body', 'data', 'created_at']);
        $hasMore = $batch->count() > 10;
        $notifications = $batch->take(10)->values();

        return response()->json([
            'notifications' => $notifications->map(function ($notification): array {
                return [
                    'id' => (int) $notification->id,
                    'title' => (string) $notification->title,
                    'body' => (string) $notification->body,
                    'created_at' => $notification->created_at?->toIso8601String(),
                ];
            })->all(),
            'cursor' => (int) ($notifications->last()?->id ?? $afterId),
            'has_more' => $hasMore,
            'unread_count' => $request->user()->platformNotifications()->whereNull('read_at')->count(),
        ]);
    }

    public function readNotification(Request $request, int $notification)
    {
        $item = $request->user()->platformNotifications()->findOrFail($notification);
        $item->read_at = $item->read_at ?: now();
        $item->save();

        $url = $item->data['url'] ?? route('notifications.index');
        $destination = route('notifications.index');
        if (is_string($url) && $url !== '' && ! preg_match('/[\r\n]/', $url)) {
            $parts = parse_url($url);
            $sameHostAbsolute = is_array($parts)
                && isset($parts['host'])
                && strcasecmp($parts['host'], $request->getHost()) === 0
                && (! isset($parts['scheme']) || strtolower($parts['scheme']) === strtolower($request->getScheme()));
            $safeRelative = is_array($parts)
                && ! isset($parts['host'])
                && str_starts_with($url, '/')
                && ! str_starts_with($url, '//')
                && ! str_contains($url, '\\');
            if ($sameHostAbsolute || $safeRelative) {
                $destination = $url;
            }
        }

        return redirect()->to($destination);
    }

    public function markNotificationsRead(Request $request)
    {
        $updated = $request->user()->platformNotifications()->whereNull('read_at')->update(['read_at' => now()]);

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'updated_count' => $updated,
                'unread_count' => 0,
            ]);
        }

        return back();
    }

    public function profile(Request $request)
    {
        $user = $request->user()->load('profile', 'activities');

        return view('account.profile', [
            'user' => $user,
            'smsOtpEnabled' => $this->verification->usesSmsOtp(),
            'smsOtpReady' => $this->verification->smsOtpReady(),
            'phoneOtpPending' => ! $user->phone_verified_at
                && filled($user->two_factor_code)
                && $user->two_factor_expires_at?->isFuture(),
            'phoneOtpRetryAfter' => $this->verification->phoneCodeRetryAfter($user),
            'telegramPhoneEnabled' => TelegramAuth::loginWidgetEnabled(),
        ]);
    }

    public function updateProfile(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:60'],
            'last_name' => ['required', 'string', 'max:60'],
            'address' => ['required', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:120'],
            'avatar' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        $user->syncDisplayName($data['first_name'], $data['last_name']);
        $user->save();

        $profileData = [
            'address' => $data['address'],
            'city' => $data['city'] ?? null,
            'country' => 'Ethiopia',
        ];

        $existingAvatarPath = $user->profile?->avatar_path;
        if ($request->hasFile('avatar')) {
            $profileData['avatar_path'] = app(ImageOptimizer::class)->store($request->file('avatar'), 'avatars');
        }

        $user->profile()->updateOrCreate(['user_id' => $user->id], $profileData);
        if ($existingAvatarPath && isset($profileData['avatar_path']) && $existingAvatarPath !== $profileData['avatar_path']) {
            Storage::disk('public')->delete($existingAvatarPath);
        }
        $this->audit->activity($user, 'profile_updated');

        return back()->with('success', 'Profile updated.');
    }

    public function phoneAvailability(Request $request)
    {
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:32', EthiopianPhone::rule()],
        ]);

        $phone = EthiopianPhone::normalize($data['phone']);
        $available = ! User::query()
            ->where('phone', $phone)
            ->where('id', '!=', $request->user()->id)
            ->exists();

        return response()->json(['available' => $available]);
    }

    public function startPhoneTelegramVerification(Request $request)
    {
        $user = $request->user();
        $telegramId = trim((string) $user->telegram_id);
        $botUsername = TelegramAuth::botUsername();

        if ($telegramId === '' || $botUsername === '' || TelegramAuth::botToken() === '') {
            throw ValidationException::withMessages([
                'phone' => 'Link your Telegram account before changing your mobile number.',
            ]);
        }

        $token = Str::random(48);
        TelegramRegistrationChallenge::issue(
            $token,
            $telegramId,
            TelegramRegistrationChallenge::PURPOSE_PROFILE_PHONE_CHANGE,
        );
        $request->session()->put('profile_phone_change_challenge', $token);

        return redirect()->away('https://t.me/'.$botUsername.'?start=phone_'.$token);
    }

    public function phoneTelegramVerificationStatus(Request $request)
    {
        $telegramId = trim((string) $request->user()->telegram_id);
        if ($telegramId === '') {
            return response()->json(['status' => 'unlinked']);
        }

        $token = $request->session()->get('profile_phone_change_challenge');
        if (! is_string($token) || $token === '') {
            return response()->json(['status' => 'not_started']);
        }

        $challenge = TelegramRegistrationChallenge::find(
            $token,
            $telegramId,
            TelegramRegistrationChallenge::PURPOSE_PROFILE_PHONE_CHANGE,
        );
        if (! $challenge) {
            $request->session()->forget('profile_phone_change_challenge');

            return response()->json(['status' => 'expired']);
        }

        if (($challenge['status'] ?? '') !== 'verified' || blank($challenge['phone'] ?? null)) {
            return response()->json(['status' => 'pending']);
        }

        return response()->json([
            'status' => 'verified',
            'phone' => (string) $challenge['phone'],
        ]);
    }

    public function updatePhone(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:32', EthiopianPhone::rule()],
        ]);

        $phone = EthiopianPhone::normalize($data['phone']);
        $other = User::query()
            ->where('phone', $phone)
            ->where('id', '!=', $user->id)
            ->first(['id', 'status']);
        if ($other) {
            $message = $other->status === 'active'
                ? 'This phone number is already registered to an active account. Please use a different number.'
                : 'This phone number is already registered. Please use a different number.';

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => $message,
                    'errors' => ['phone' => [$message]],
                ], 422);
            }

            return redirect()
                ->to(route('profile').'#phone')
                ->withInput()
                ->with('error', $message);
        }

        if ($this->verification->usesSmsOtp()) {
            if (! $this->verification->smsOtpReady()) {
                throw ValidationException::withMessages([
                    'phone' => 'SMS phone verification is not configured. Please contact support.',
                ]);
            }

            if ($phone === $user->phone && $user->phone_verified_at) {
                if ($request->expectsJson()) {
                    return response()->json([
                        'success' => true,
                        'verified' => true,
                        'phone' => $user->phone,
                        'message' => 'Phone number unchanged and already verified.',
                    ]);
                }

                return redirect()->to(route('profile').'#phone')
                    ->with('success', 'Phone number unchanged and already verified.');
            }

            $this->verification->sendPhoneCode($user, $phone);
            if ($phone !== $user->phone) {
                $user->forceFill([
                    'phone' => $phone,
                    'phone_verified_at' => null,
                    'status' => $user->status === 'active' ? 'pending' : $user->status,
                ])->save();
                $this->audit->activity($user, 'phone_changed', ['verification' => 'sms']);
            }

            if ($request->expectsJson()) {
                return response()->json([
                    'success' => true,
                    'code_sent' => true,
                    'phone' => $user->phone,
                    'retry_after' => $this->verification->phoneCodeRetryAfter($user),
                    'message' => 'A verification code was sent to your mobile number. Your account remains unverified until you confirm it.',
                ]);
            }

            return redirect()->to(route('profile').'#phone')
                ->with('success', 'An SMS verification code was sent to your mobile number. Your account remains unverified until you confirm it.');
        }

        if ($phone === $user->phone) {
            if ($user->phone_verified_at) {
                if ($request->expectsJson()) {
                    return response()->json([
                        'success' => true,
                        'verified' => true,
                        'phone' => $user->phone,
                        'message' => 'Phone number unchanged and already verified.',
                    ]);
                }

                return redirect()->to(route('profile').'#phone')
                    ->with('success', 'Phone number unchanged and already verified.');
            }

            $this->verification->sendPhoneCode($user);

            if ($request->expectsJson()) {
                return response()->json([
                    'success' => true,
                    'code_sent' => true,
                    'phone' => $user->phone,
                    'retry_after' => $this->verification->phoneCodeRetryAfter($user),
                    'message' => 'A verification code was sent. Check your linked Telegram account.',
                ]);
            }

            return redirect()->to(route('profile').'#phone')
                ->with('success', 'OTP sent. Check your linked Telegram account, or SMS if Telegram is not linked.');
        }

        if (blank($user->telegram_id)) {
            throw ValidationException::withMessages([
                'phone' => 'Link your Telegram account before changing your mobile number.',
            ]);
        }

        $verifiedContact = $this->verifiedPhoneChangeContact($request, (string) $user->telegram_id);
        if ($verifiedContact === null) {
            throw ValidationException::withMessages([
                'phone' => 'Verify your own Telegram contact before changing your mobile number.',
            ]);
        }

        if (! hash_equals($verifiedContact, $phone)) {
            throw ValidationException::withMessages([
                'phone' => 'This number does not match the contact shared from your linked Telegram account. No change was made.',
            ]);
        }

        $token = (string) $request->session()->pull('profile_phone_change_challenge', '');
        if ($token !== '') {
            TelegramRegistrationChallenge::forget($token);
        }

        $user->forceFill([
            'phone' => $phone,
            'phone_verified_at' => null,
            'status' => $user->status === 'active' ? 'pending' : $user->status,
        ])->save();
        $this->verification->sendPhoneCode($user->fresh());
        $this->audit->activity($user, 'phone_changed');

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'code_sent' => true,
                'phone' => $user->phone,
                'retry_after' => $this->verification->phoneCodeRetryAfter($user),
                'message' => 'Phone updated. A verification code was sent to your linked Telegram account.',
            ]);
        }

        return redirect()->to(route('profile').'#phone')
            ->with('success', 'Phone updated. Your account is unverified until you confirm the OTP.');
    }

    private function verifiedPhoneChangeContact(Request $request, string $telegramId): ?string
    {
        $token = $request->session()->get('profile_phone_change_challenge');
        if (! is_string($token) || $token === '') {
            return null;
        }

        $challenge = TelegramRegistrationChallenge::find(
            $token,
            $telegramId,
            TelegramRegistrationChallenge::PURPOSE_PROFILE_PHONE_CHANGE,
        );
        if (! $challenge
            || ($challenge['status'] ?? '') !== 'verified'
            || blank($challenge['phone'] ?? null)) {
            return null;
        }

        try {
            return EthiopianPhone::normalize((string) $challenge['phone']);
        } catch (ValidationException) {
            return null;
        }
    }

    public function updatePassword(Request $request)
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::min(4)],
        ]);

        $request->user()->forceFill(['password' => Hash::make($data['password'])])->save();
        $this->audit->activity($request->user(), 'password_changed');

        return back()->with('success', 'Password updated.');
    }

    public function toggleTwoFactor(Request $request)
    {
        $user = $request->user();
        $user->two_factor_enabled = ! $user->two_factor_enabled;
        $user->save();
        $this->audit->activity($user, $user->two_factor_enabled ? 'two_factor_enabled' : 'two_factor_disabled');

        return back()->with('success', $user->two_factor_enabled ? 'Email sign-in codes are now required.' : 'Two-factor sign-in is off.');
    }

    public function sendPhoneCode(Request $request)
    {
        $user = $request->user();
        $this->verification->sendPhoneCode($user);
        $message = $user->telegram_id
            ? ($this->verification->usesSmsOtp()
                ? 'A verification code was sent by SMS.'
                : 'A verification code was sent to your linked Telegram account.')
            : 'A verification code was sent to your mobile number.';

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'code_sent' => true,
                'retry_after' => $this->verification->phoneCodeRetryAfter($user),
                'message' => $message,
            ]);
        }

        return back()->with('success', $message);
    }

    public function confirmPhone(Request $request)
    {
        $data = $request->validate(['code' => ['required', 'digits:6']]);
        $user = $request->user();
        if (! $this->verification->confirmPhone($user, $data['code'])) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'That code is invalid or expired.',
                    'errors' => ['code' => ['That code is invalid or expired.']],
                ], 422);
            }

            return back()->with('error', 'That code is invalid or expired.');
        }

        if ($user->status === 'pending') {
            $user->forceFill(['status' => 'active'])->save();
        }

        $registrationOtpPending = $request->session()->pull('registration_otp_pending', false);
        if ($registrationOtpPending || $user->bonus_reset_at) {
            app(BonusService::class)->awardWelcome($user->fresh());
        }

        if ($registrationOtpPending) {
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => true,
                    'verified' => true,
                    'phone' => $user->phone,
                    'message' => ($this->verification->usesSmsOtp() ? 'SMS' : 'Telegram').' OTP confirmed. Your account is ready for bidding.',
                ]);
            }

            return redirect()->route('dashboard')
                ->with('success', ($this->verification->usesSmsOtp() ? 'SMS' : 'Telegram').' OTP confirmed. Welcome to your 5Santim dashboard.');
        }

        $message = $this->verification->usesSmsOtp()
            ? 'SMS OTP confirmed. Your account is verified for bidding.'
            : ($user->telegram_id
                ? 'Telegram OTP confirmed. Your account is verified for bidding.'
                : 'Mobile number verified. You can place bids.');

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'verified' => true,
                'phone' => $user->phone,
                'message' => $message,
            ]);
        }

        return redirect()->to(route('profile').'#phone')->with('success', $message);
    }

    public function submitIdentity(Request $request)
    {
        $data = $request->validate([
            'document' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
        ]);

        $path = app(ImageOptimizer::class)->store($data['document'], 'identity', 'local');
        $user = $request->user();
        $user->identity_status = 'pending';
        $user->save();
        $user->profile()->updateOrCreate(['user_id' => $user->id], [
            'identity_document_path' => $path,
            'identity_submitted_at' => now(),
            'identity_rejection_reason' => null,
        ]);
        $this->audit->activity($user, 'identity_submitted');

        return back()->with('success', 'Identity document submitted for review.');
    }

    public function tickets(Request $request)
    {
        return view('account.tickets', [
            'items' => SupportTicket::query()->where('user_id', $request->user()->id)->latest()->paginate(15),
        ]);
    }

    public function createTicket(Request $request)
    {
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:160'],
            'body' => ['required', 'string', 'max:5000'],
            'attachment' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
        ]);

        $ticket = SupportTicket::query()->create([
            'reference' => Reference::make('SUP'),
            'user_id' => $request->user()->id,
            'subject' => $data['subject'],
            'body' => $data['body'],
            'status' => 'open',
        ]);

        if ($request->hasFile('attachment')) {
            $file = $request->file('attachment');
            $ticket->forceFill([
                'attachment_path' => app(ImageOptimizer::class)->store($file, 'support/'.$ticket->id, 'local'),
                'attachment_name' => $file->getClientOriginalName(),
                'attachment_disk' => 'local',
            ])->save();
        }

        return redirect()->route('support.show', $ticket)->with('success', 'Support request sent.');
    }

    public function showTicket(Request $request, SupportTicket $ticket)
    {
        abort_unless($ticket->user_id === $request->user()->id || $request->user()->canAdmin('tickets.read'), 403);
        $ticket->load('messages.user');

        return view('account.ticket', ['ticket' => $ticket]);
    }

    public function replyTicket(Request $request, SupportTicket $ticket)
    {
        abort_unless($ticket->user_id === $request->user()->id || $request->user()->canAdmin('tickets.update'), 403);
        $data = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
            'attachment' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
        ]);

        $payload = ['user_id' => $request->user()->id, 'body' => $data['body']];
        if ($request->hasFile('attachment')) {
            $file = $request->file('attachment');
            $payload['attachment_path'] = app(ImageOptimizer::class)->store($file, 'support/'.$ticket->id, 'local');
            $payload['attachment_name'] = $file->getClientOriginalName();
            $payload['attachment_disk'] = 'local';
        }

        $ticket->messages()->create($payload);

        if ($request->user()->id === $ticket->user_id && $ticket->status === 'answered') {
            $ticket->status = 'open';
            $ticket->save();
        }

        if ($request->user()->canAdmin('tickets.update') && $ticket->user_id !== $request->user()->id) {
            $ticket->status = 'answered';
            $ticket->save();
            $this->notifications->send($ticket->user, 'support_reply', 'Support replied', $ticket->subject, route('support.show', $ticket));
        }

        return back()->with('success', 'Reply sent.');
    }

    public function downloadTicketAttachment(Request $request, SupportTicket $ticket)
    {
        abort_unless($ticket->user_id === $request->user()->id || $request->user()->canAdmin('tickets.download'), 403);
        abort_unless($ticket->hasAttachment() && Storage::disk($ticket->attachment_disk)->exists($ticket->attachment_path), 404);

        return Storage::disk($ticket->attachment_disk)->download($ticket->attachment_path, $ticket->attachment_name ?: 'attachment');
    }

    public function downloadMessageAttachment(Request $request, SupportTicket $ticket, int $message)
    {
        abort_unless($ticket->user_id === $request->user()->id || $request->user()->canAdmin('tickets.download'), 403);
        $item = $ticket->messages()->whereKey($message)->firstOrFail();
        abort_unless($item->hasAttachment() && Storage::disk($item->attachment_disk)->exists($item->attachment_path), 404);

        return Storage::disk($item->attachment_disk)->download($item->attachment_path, $item->attachment_name ?: 'attachment');
    }
}

<?php

namespace App\Providers;

use App\Models\SystemSetting;
use App\Models\NavigationItem;
use App\Models\PaymentMethod;
use App\Models\AuctionCoupon;
use App\Models\BonusProgram;
use App\Models\User;
use App\Services\WalletDepositMethodCatalog;
use App\Services\WalletService;
use App\Support\Seo;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Schema::defaultStringLength(191);

        if (str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        RateLimiter::for('login', function (Request $request) {
            return Limit::perMinute(5)->by(strtolower((string) $request->input('phone')).'|'.$request->ip());
        });

        RateLimiter::for('bids', function (Request $request) {
            return Limit::perMinute(30)->by((string) ($request->user()?->id ?: $request->ip()));
        });

        RateLimiter::for('registration', function (Request $request) {
            $session = hash('sha256', $request->session()->getId());

            return [
                Limit::perMinute(10)->by('registration-session:'.$session),
                Limit::perHour(40)->by('registration-ip:'.$request->ip()),
            ];
        });

        RateLimiter::for('telegram-contact-start', function (Request $request) {
            $session = hash('sha256', $request->session()->getId());

            return [
                Limit::perMinute(12)->by('telegram-contact-start-session:'.$session),
                Limit::perHour(60)->by('telegram-contact-start-ip:'.$request->ip()),
            ];
        });

        RateLimiter::for('telegram-contact-status', function (Request $request) {
            $session = hash('sha256', $request->session()->getId());

            return [
                Limit::perMinute(120)->by('telegram-contact-status-session:'.$session),
                Limit::perHour(3000)->by('telegram-contact-status-ip:'.$request->ip()),
            ];
        });

        RateLimiter::for('phone-availability', function (Request $request) {
            $userId = $request->user()->id;

            return [
                Limit::perMinute(10)->by('phone-availability-minute-user:'.$userId),
                Limit::perHour(30)->by('phone-availability-hour-user:'.$userId),
            ];
        });

        RateLimiter::for('notification-poll', function (Request $request) {
            $userId = $request->user()?->id ?: $request->ip();

            return Limit::perMinute(30)->by('notification-poll:'.$userId);
        });

        View::composer(['layouts.app', 'layouts.admin'], function ($view): void {
            /** @var User|null $user */
            $user = auth()->user();
            if ($user && ! $user->relationLoaded('profile')) {
                $user->load('profile');
            }
            $navNotifications = $user
                ? $user->platformNotifications()->whereNull('read_at')->latest()->limit(8)->get()
                : collect();
            $view->with('navWallet', $user ? app(WalletService::class)->provision($user) : null);
            $view->with('unreadNotifications', $user ? $user->platformNotifications()->whereNull('read_at')->count() : 0);
            $view->with('navNotifications', $navNotifications);
        });

        View::composer('layouts.app', function ($view): void {
            $user = auth()->user();
            $walletDepositMethods = $user && Schema::hasTable((new PaymentMethod)->getTable())
                ? app(WalletDepositMethodCatalog::class)->enabled()
                : collect();
            $view->with('walletDepositMethods', $walletDepositMethods);

            $items = Schema::hasTable('navigation_items')
                ? NavigationItem::query()->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get()
                : collect([
                    (object) ['label_en' => 'Home', 'label_am' => 'ዋና ገጽ', 'url' => '/'],
                    (object) ['label_en' => 'Live', 'label_am' => 'የቀጥታ', 'url' => '/auctions?status=live'],
                    (object) ['label_en' => 'Upcoming', 'label_am' => 'በቅርቡ', 'url' => '/auctions?status=upcoming'],
                    (object) ['label_en' => 'How it works', 'label_am' => 'እንዴት ይሰራል', 'url' => '/how-it-works'],
                    (object) ['label_en' => 'Winners', 'label_am' => 'አሸናፊዎች', 'url' => '/winners'],
                    (object) ['label_en' => 'Bonus', 'label_am' => 'ቦነስ', 'url' => '/bonus'],
                    (object) ['label_en' => 'Contact', 'label_am' => 'አግኙን', 'url' => '/contact'],
                ]);

            $view->with('siteMenuItems', $items);
        });

        View::composer('layouts.app', function ($view): void {
            $view->with('platformName', platform_name());
            $publicCoupons = collect();
            if (Schema::hasTable('auction_coupons') && Schema::hasColumn('auction_coupons', 'show_on_website')) {
                $now = now('UTC');
                $publicCoupons = AuctionCoupon::query()
                    ->where('show_on_website', true)
                    ->where('active', true)
                    ->where(fn ($query) => $query->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
                    ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>=', $now))
                    ->orderByDesc('discount_percent')
                    ->orderBy('code')
                    ->get(['id', 'code', 'discount_percent']);
            }
            $view->with('publicCouponPromotions', $publicCoupons);
            $publicBonusPrograms = collect();
            if (
                Schema::hasTable('bonus_programs')
                && Schema::hasColumn('bonus_programs', 'enabled')
                && Schema::hasColumn('bonus_programs', 'campaign_start_at')
                && Schema::hasColumn('bonus_programs', 'campaign_end_at')
            ) {
                $now = now('UTC');
                $publicBonusPrograms = BonusProgram::query()
                    ->where('enabled', true)
                    ->whereIn('type', ['welcome', 'loyalty', 'deposit'])
                    ->where(fn ($query) => $query->whereNull('campaign_start_at')->orWhere('campaign_start_at', '<=', $now))
                    ->where(fn ($query) => $query->whereNull('campaign_end_at')->orWhere('campaign_end_at', '>=', $now))
                    ->orderBy('display_order')
                    ->limit(3)
                    ->get();
            }
            $view->with('publicBonusPrograms', $publicBonusPrograms);
            $view->with('siteContact', [
                'telegram' => 'https://t.me/Vsantim_support',
                'phone' => '+251 70 166 2627',
                'office' => 'Gulf Aziz Building, Bole',
            ]);
            $view->with('telegramWidget', [
                'enabled' => (bool) SystemSetting::flag('telegram_widget_enabled', true),
                'url' => 'https://t.me/Vsantim_support',
                'label' => 'Chat on Telegram',
            ]);

            if (! $view->offsetExists('seo')) {
                $routeName = request()->route()?->getName();
                $seoKey = match ($routeName) {
                    'home' => 'home',
                    'auctions.index' => 'auctions',
                    'winners' => 'winners',
                    'login' => 'login',
                    'register' => 'register',
                    'help' => 'help-center',
                    'how' => 'how-it-works',
                    'terms' => 'terms',
                    'privacy' => 'privacy',
                    'contact' => 'contact',
                    default => null,
                };
                $view->with('seo', Seo::resolve([], $seoKey));
            }
        });

        View::composer('layouts.admin', function ($view): void {
            $view->with('platformName', platform_name());
        });
    }
}

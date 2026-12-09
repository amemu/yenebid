<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\Admin\AuctionController as AdminAuctionController;
use App\Http\Controllers\Admin\AccountActivityController;
use App\Http\Controllers\Admin\BonusController as AdminBonusController;
use App\Http\Controllers\Admin\CouponController as AdminCouponController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\FinanceController;
use App\Http\Controllers\Admin\MediaController;
use App\Http\Controllers\Admin\OversightController;
use App\Http\Controllers\Admin\PaymentMethodController;
use App\Http\Controllers\Admin\SystemController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BonusController;
use App\Http\Controllers\SiteController;
use App\Http\Controllers\TelegramContactWebhookController;
use App\Http\Controllers\TradeController;
use App\Http\Controllers\WalletController;
use Illuminate\Support\Facades\Route;

Route::get('/', [SiteController::class, 'home'])->name('home');
Route::get('/auctions', [SiteController::class, 'auctions'])->name('auctions.index');
Route::get('/auctions/{auction}', [SiteController::class, 'show'])->name('auctions.show');
Route::get('/winners', [SiteController::class, 'winners'])->name('winners');
Route::get('/bonus', [BonusController::class, 'index'])->name('bonuses.index');
Route::get('/api/bonuses', [BonusController::class, 'apiIndex'])->middleware('throttle:60,1')->name('api.bonuses');
Route::get('/how-it-works', fn () => app(SiteController::class)->page('how-it-works'))->name('how');
Route::get('/help', fn () => app(SiteController::class)->page('help-center'))->name('help');
Route::get('/contact', fn () => app(SiteController::class)->page('contact'))->name('contact');
Route::post('/contact', [SiteController::class, 'contactSubmit'])->middleware('throttle:10,1')->name('contact.submit');
Route::get('/terms', fn () => app(SiteController::class)->page('terms'))->name('terms');
Route::get('/privacy', fn () => app(SiteController::class)->page('privacy'))->name('privacy');
Route::get('/pages/{slug}', [SiteController::class, 'page'])->name('pages.show');

Route::get('/api/auctions', [SiteController::class, 'apiAuctions'])->name('api.auctions');
Route::get('/api/auctions/suggest', [SiteController::class, 'searchSuggest'])->name('api.auctions.suggest');
Route::get('/api/auctions/featured', [SiteController::class, 'featuredAuctions'])->middleware('throttle:60,1')->name('api.auctions.featured');
Route::get('/api/auctions/{auction}', [SiteController::class, 'apiAuction'])->name('api.auctions.show');
Route::post('/webhooks/telegram/contact', [TelegramContactWebhookController::class, 'handle'])
    ->name('telegram.contact-webhook');

Route::middleware('guest')->group(function (): void {
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:registration');
    Route::post('/register/telegram/phone', [AuthController::class, 'startTelegramPhoneVerification'])
        ->middleware('throttle:telegram-contact-start')->name('register.telegram.phone.start');
    Route::get('/register/telegram/phone/status', [AuthController::class, 'telegramPhoneVerificationStatus'])
        ->middleware('throttle:telegram-contact-status')->name('register.telegram.phone.status');
    Route::get('/auth/telegram/register', [AuthController::class, 'connectTelegramForRegistration'])
        ->middleware('throttle:20,1')->name('register.telegram');
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');
    Route::get('/forgot-password', [AuthController::class, 'showForgot'])->name('password.request');
    Route::post('/forgot-password', [AuthController::class, 'sendReset'])->name('password.email');
    Route::get('/reset-password/{token}', [AuthController::class, 'showReset'])->name('password.reset');
    Route::post('/reset-password', [AuthController::class, 'reset'])->name('password.update');
    Route::get('/two-factor', [AuthController::class, 'showTwoFactor'])->name('two-factor.challenge');
    Route::post('/two-factor', [AuthController::class, 'confirmTwoFactor'])->name('two-factor.confirm');
});

Route::get('/auth/telegram', [AuthController::class, 'loginWithTelegram'])
    ->middleware('throttle:20,1')
    ->name('login.telegram');

Route::get('/email/verify/{id}/{hash}', [AuthController::class, 'verifyEmail'])->middleware('signed')->name('verification.verify');
Route::post('/webhooks/chapa', [WalletController::class, 'chapaWebhook'])->name('payments.chapa.webhook');
Route::post('/webhooks/starpay', [WalletController::class, 'starpayWebhook'])->name('payments.starpay.webhook');
Route::post('/webhooks/arifpay', [WalletController::class, 'arifpayWebhook'])->name('payments.arifpay.webhook');

Route::middleware('auth')->group(function (): void {
    Route::get('/api/me/bonuses', [BonusController::class, 'apiMine'])->middleware('throttle:60,1')->name('api.me.bonuses');
    Route::post('/notifications/push-subscriptions', [\App\Http\Controllers\WebPushSubscriptionController::class, 'store'])
        ->middleware('throttle:20,1')->name('notifications.push.store');
    Route::delete('/notifications/push-subscriptions', [\App\Http\Controllers\WebPushSubscriptionController::class, 'destroy'])
        ->middleware('throttle:20,1')->name('notifications.push.destroy');
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/email/verify', [AuthController::class, 'showVerifyNotice'])->name('verification.notice');
    Route::post('/email/verify/resend', [AuthController::class, 'resendVerification'])->name('verification.resend');

    Route::get('/dashboard', [AccountController::class, 'dashboard'])->name('dashboard');
    Route::get('/my-winnings', [AccountController::class, 'winnings'])->name('my.winnings');
    Route::get('/my-winnings/{auctionResult}/receiving-note', [\App\Http\Controllers\AccountReceivingNoteController::class, 'download'])
        ->middleware('throttle:10,1')->name('my.winnings.receiving-note');
    Route::get('/my-auctions', [AccountController::class, 'auctions'])->name('my.auctions');
    Route::get('/my-bids', [AccountController::class, 'bids'])->name('my.bids');
    Route::get('/notifications', [AccountController::class, 'notifications'])->name('notifications.index');
    Route::get('/notifications/poll', [AccountController::class, 'notificationUpdates'])
        ->middleware('throttle:notification-poll')
        ->name('notifications.poll');
    Route::post('/notifications/{notification}/read', [AccountController::class, 'readNotification'])->name('notifications.read');
    Route::post('/notifications/read-all', [AccountController::class, 'markNotificationsRead'])->name('notifications.read-all');
    Route::get('/profile', [AccountController::class, 'profile'])->name('profile');
    Route::put('/profile', [AccountController::class, 'updateProfile'])->name('profile.update');
    Route::put('/profile/phone', [AccountController::class, 'updatePhone'])->middleware('throttle:10,1')->name('profile.phone');
    Route::get('/profile/phone/availability', [AccountController::class, 'phoneAvailability'])->middleware('throttle:phone-availability')->name('profile.phone.availability');
    Route::post('/profile/phone/telegram/start', [AccountController::class, 'startPhoneTelegramVerification'])->middleware('throttle:telegram-contact-start')->name('profile.phone.telegram.start');
    Route::get('/profile/phone/telegram/status', [AccountController::class, 'phoneTelegramVerificationStatus'])->middleware('throttle:telegram-contact-status')->name('profile.phone.telegram.status');
    Route::put('/profile/password', [AccountController::class, 'updatePassword'])->name('profile.password');
    Route::post('/profile/two-factor', [AccountController::class, 'toggleTwoFactor'])->name('profile.two-factor');
    Route::post('/profile/phone/send', [AccountController::class, 'sendPhoneCode'])->name('profile.phone.send');
    Route::post('/profile/phone/confirm', [AccountController::class, 'confirmPhone'])->name('profile.phone.confirm');
    Route::post('/profile/identity', [AccountController::class, 'submitIdentity'])->name('profile.identity');
    Route::get('/support', [AccountController::class, 'tickets'])->name('support.index');
    Route::post('/support', [AccountController::class, 'createTicket'])->name('support.store');
    Route::get('/support/{ticket}', [AccountController::class, 'showTicket'])->name('support.show');
    Route::post('/support/{ticket}/reply', [AccountController::class, 'replyTicket'])->name('support.reply');
    Route::get('/support/{ticket}/attachment', [AccountController::class, 'downloadTicketAttachment'])->name('support.attachment');
    Route::get('/support/{ticket}/messages/{message}/attachment', [AccountController::class, 'downloadMessageAttachment'])->name('support.message.attachment');

    Route::get('/wallet', [WalletController::class, 'index'])->name('wallet.index');
    Route::get('/wallet/deposit', [WalletController::class, 'depositForm'])->name('wallet.deposit');
    Route::post('/wallet/deposit', [WalletController::class, 'deposit'])->middleware(['active', 'throttle:10,1'])->name('wallet.deposit.store');
    Route::get('/wallet/starpay/institutions', [WalletController::class, 'starpayInstitutions'])->middleware(['active', 'throttle:30,1'])->name('wallet.starpay.institutions');
    Route::get('/wallet/arifpay/wallets', [WalletController::class, 'arifpayWallets'])->middleware(['active', 'throttle:30,1'])->name('wallet.arifpay.wallets');
    Route::get('/wallet/deposits/{payment}', [WalletController::class, 'show'])->name('wallet.deposits.show');
    Route::get('/wallet/deposits/{payment}/status', [WalletController::class, 'depositStatus'])->middleware('throttle:30,1')->name('wallet.deposits.status');
    Route::get('/wallet/deposits/{payment}/arifpay-boa-handoff', [WalletController::class, 'arifpayBoaHandoff'])->middleware('throttle:10,1')->name('wallet.deposits.arifpay.boa-handoff');
    Route::post('/wallet/deposits/{payment}/otp', [WalletController::class, 'confirmStarPayOtp'])->middleware(['active', 'throttle:5,1'])->name('wallet.deposits.otp');
    Route::get('/wallet/deposits/{payment}/instructions', [WalletController::class, 'instructions'])->name('wallet.deposits.instructions');
    Route::get('/wallet/deposits/{payment}/return', [WalletController::class, 'returned'])->name('wallet.deposits.return');
    Route::get('/wallet/sandbox/{payment}', [WalletController::class, 'sandboxCheckout'])->name('payments.sandbox.checkout');
    Route::post('/wallet/sandbox/{payment}', [WalletController::class, 'sandboxConfirm'])->name('payments.sandbox.confirm');
    Route::get('/api/wallet', [WalletController::class, 'apiWallet'])->name('api.wallet');

    Route::post('/auctions/{auction}/participate', [TradeController::class, 'participate'])->middleware('active')->name('auctions.participate');
    Route::post('/auctions/{auction}/coupon/quote', [TradeController::class, 'couponQuote'])->middleware(['active', 'throttle:20,1'])->name('auctions.coupons.quote');
    Route::post('/auctions/{auction}/bids', [TradeController::class, 'bid'])->middleware('active')->name('auctions.bids.store');
    Route::post('/auctions/{auction}/bids/direct-pay', [TradeController::class, 'directPayBid'])->middleware('active')->name('auctions.bids.direct-pay');

    Route::prefix('admin')->name('admin.')->middleware('staff')->group(function (): void {
        Route::get('/', AdminDashboardController::class)->name('dashboard');
        Route::get('/admins/create', [\App\Http\Controllers\Admin\AdminAccessController::class, 'create'])->name('admins.create');
        Route::post('/admins', [\App\Http\Controllers\Admin\AdminAccessController::class, 'store'])->middleware('throttle:10,1')->name('admins.store');
        Route::get('/admins/{user}/permissions', [\App\Http\Controllers\Admin\AdminAccessController::class, 'edit'])->name('admins.permissions.edit');
        Route::put('/admins/{user}/permissions', [\App\Http\Controllers\Admin\AdminAccessController::class, 'update'])->middleware('throttle:20,1')->name('admins.permissions.update');

        Route::middleware('permission:users.manage')->group(function (): void {
            Route::get('/account-activity', [AccountActivityController::class, 'index'])->name('account-activity.index');
            Route::get('/users', [OversightController::class, 'users'])->name('users.index');
            Route::get('/participants', [OversightController::class, 'participants'])->name('participants.index');
            Route::get('/participants/export.xlsx', [\App\Http\Controllers\Admin\AdminDataExportController::class, 'participants'])->name('exports.participants');
            Route::get('/admins', [OversightController::class, 'admins'])->name('admins.index');
            Route::post('/users/bulk', [OversightController::class, 'bulkUsers'])->name('users.bulk');
            Route::get('/users/{user}', [OversightController::class, 'showUser'])->name('users.show');
            Route::put('/users/{user}', [OversightController::class, 'updateUser'])->name('users.update');
            Route::post('/users/{user}/ban', [OversightController::class, 'banUser'])->name('users.ban');
            Route::post('/users/{user}/unban', [OversightController::class, 'unbanUser'])->name('users.unban');
            Route::post('/users/{user}/password', [OversightController::class, 'updatePassword'])->name('users.password');
            Route::get('/users/{user}/identity', [OversightController::class, 'identity'])->name('users.identity');
            Route::post('/users/{user}/purge-media', [OversightController::class, 'purgeMedia'])->name('users.purge-media');
            Route::post('/users/{user}/bonus-reset', [AdminBonusController::class, 'resetUser'])->name('users.bonus-reset');
        });

        Route::middleware('permission:auctions.manage')->group(function (): void {
            Route::get('/coupons', [AdminCouponController::class, 'index'])->name('coupons.index');
            Route::get('/coupons/create', [AdminCouponController::class, 'create'])->name('coupons.create');
            Route::post('/coupons', [AdminCouponController::class, 'store'])->name('coupons.store');
            Route::get('/coupons/{coupon}/edit', [AdminCouponController::class, 'edit'])->name('coupons.edit');
            Route::put('/coupons/{coupon}', [AdminCouponController::class, 'update'])->name('coupons.update');
            Route::get('/auctions', [AdminAuctionController::class, 'index'])->name('auctions.index');
            Route::get('/auctions/export.xlsx', [\App\Http\Controllers\Admin\AdminDataExportController::class, 'auctions'])->name('exports.auctions');
            Route::post('/auctions/bulk', [AdminAuctionController::class, 'bulk'])->name('auctions.bulk');
            Route::get('/auctions/create', [AdminAuctionController::class, 'create'])->name('auctions.create');
            Route::post('/auctions', [AdminAuctionController::class, 'store'])->name('auctions.store');
            Route::get('/auctions/media-library', [AdminAuctionController::class, 'mediaLibrary'])->name('auctions.media-library');
            Route::get('/auctions/{auction}', [AdminAuctionController::class, 'show'])->name('auctions.show');
            Route::get('/auctions/{auction}/edit', [AdminAuctionController::class, 'edit'])->name('auctions.edit');
            Route::put('/auctions/{auction}', [AdminAuctionController::class, 'update'])->name('auctions.update');
            Route::post('/auctions/{auction}/duplicate', [AdminAuctionController::class, 'duplicate'])->name('auctions.duplicate');
            Route::post('/auctions/{auction}/publish', [AdminAuctionController::class, 'publish'])->name('auctions.publish');
            Route::post('/auctions/{auction}/transition', [AdminAuctionController::class, 'transition'])->name('auctions.transition');
            Route::post('/auctions/{auction}/cancel', [AdminAuctionController::class, 'cancel'])->name('auctions.cancel');
            Route::post('/auctions/{auction}/close', [AdminAuctionController::class, 'close'])->name('auctions.close');
            Route::post('/auctions/{auction}/feature', [AdminAuctionController::class, 'feature'])->name('auctions.feature');
            Route::put('/auctions/{auction}/pickup', [AdminAuctionController::class, 'updatePickup'])->name('auctions.pickup');
            Route::delete('/auctions/{auction}', [AdminAuctionController::class, 'destroy'])->name('auctions.destroy');
        });

        Route::middleware('permission:bids.view')->group(function (): void {
            Route::get('/bids', [OversightController::class, 'bids'])->name('bids.index');
            Route::get('/bids/export.xlsx', [\App\Http\Controllers\Admin\AdminDataExportController::class, 'bids'])->name('exports.bids');
        });
        Route::middleware('permission:bids.invalidate')->post('/bids/{bid}/invalidate', [OversightController::class, 'invalidateBid'])->name('bids.invalidate');
        Route::middleware('permission:results.review')->group(function (): void {
            Route::get('/results', [OversightController::class, 'results'])->name('results.index');
            Route::get('/results/export.xlsx', [\App\Http\Controllers\Admin\AdminDataExportController::class, 'results'])->name('exports.results');
            Route::get('/results/{result}/export.xlsx', [\App\Http\Controllers\Admin\AdminDataExportController::class, 'result'])->name('exports.result');
            Route::get('/results/{result}', [OversightController::class, 'showResult'])->name('results.show');
            Route::post('/results/{result}/publish', [OversightController::class, 'publishResult'])->name('results.publish');
        });

        Route::middleware('permission:wallets.manage')->group(function (): void {
            Route::get('/wallets', [FinanceController::class, 'wallets'])->name('wallets.index');
            Route::get('/wallets/export.xlsx', [\App\Http\Controllers\Admin\AdminDataExportController::class, 'wallets'])->name('exports.wallets');
            Route::get('/wallets/{wallet}', [FinanceController::class, 'showWallet'])->name('wallets.show');
            Route::get('/ledger', [FinanceController::class, 'ledger'])->name('ledger');
        });
        Route::middleware('permission:wallets.adjust')->post('/wallets/{wallet}/adjust', [FinanceController::class, 'adjust'])->name('wallets.adjust');
        Route::middleware(['permission:wallets.adjust', 'throttle:10,1'])->post('/users/{user}/wallet-top-up', [FinanceController::class, 'topUpUser'])->name('users.wallet-top-up');
        Route::middleware('permission:payments.verify')->group(function (): void {
            Route::get('/payments', [FinanceController::class, 'payments'])->name('payments.index');
            Route::get('/payments/export.xlsx', [\App\Http\Controllers\Admin\AdminDataExportController::class, 'payments'])->name('exports.payments');
            Route::post('/payments/bulk', [FinanceController::class, 'bulkPayments'])->name('payments.bulk');
            Route::delete('/payments/manual-top-ups/{transaction}', [FinanceController::class, 'deleteManualTopUp'])->name('payments.manual-top-ups.delete');
            Route::get('/payments/{payment}', [FinanceController::class, 'showPayment'])->name('payments.show');
            Route::delete('/payments/{payment}', [FinanceController::class, 'deletePayment'])->name('payments.delete');
            Route::post('/payments/{payment}/approve', [FinanceController::class, 'approvePayment'])->name('payments.approve');
            Route::post('/payments/{payment}/reject', [FinanceController::class, 'rejectPayment'])->name('payments.reject');
        });
        Route::middleware('permission:direct-payments.read')->get('/direct-payments', [\App\Http\Controllers\Admin\DirectPaymentReportController::class, 'index'])->name('direct-payments.index');
        Route::middleware('permission:direct-payments.delete')->post('/direct-payments/bulk-delete', [\App\Http\Controllers\Admin\DirectPaymentReportController::class, 'bulkDelete'])->name('direct-payments.bulk-delete');
        Route::middleware('permission:settlements.manage')->group(function (): void {
            Route::get('/settlements', [FinanceController::class, 'settlements'])->name('settlements.index');
            Route::get('/settlements/export.xlsx', [\App\Http\Controllers\Admin\AdminDataExportController::class, 'settlements'])->name('exports.settlements');
        });
        Route::middleware('permission:refunds.manage')->get('/refunds', [FinanceController::class, 'refunds'])->name('refunds.index');
        Route::middleware('permission:deliveries.manage')->group(function (): void {
            Route::get('/deliveries', [FinanceController::class, 'deliveries'])->name('deliveries.index');
            Route::get('/deliveries/export.xlsx', [\App\Http\Controllers\Admin\AdminDataExportController::class, 'deliveries'])->name('exports.deliveries');
            Route::post('/deliveries/bulk', [FinanceController::class, 'bulkDeliveries'])->name('deliveries.bulk');
            Route::put('/deliveries/{delivery}', [FinanceController::class, 'updateDelivery'])->name('deliveries.update');
        });
        Route::middleware('permission:tickets.manage')->group(function (): void {
            Route::get('/tickets', [SystemController::class, 'tickets'])->name('tickets.index');
            Route::get('/tickets/{ticket}', [SystemController::class, 'showTicket'])->name('tickets.show');
            Route::put('/tickets/{ticket}', [SystemController::class, 'updateTicket'])->name('tickets.update');
            Route::post('/tickets/bulk-delete', [SystemController::class, 'deleteClosedTickets'])->middleware('throttle:10,1')->name('tickets.bulk-delete');
        });
        Route::middleware('permission:content.manage')->group(function (): void {
            Route::get('/navigation', [\App\Http\Controllers\Admin\NavigationController::class, 'index'])->name('navigation.index');
            Route::post('/navigation', [\App\Http\Controllers\Admin\NavigationController::class, 'store'])->middleware('throttle:30,1')->name('navigation.store');
            Route::put('/navigation/{navigationItem}', [\App\Http\Controllers\Admin\NavigationController::class, 'update'])->middleware('throttle:60,1')->name('navigation.update');
            Route::delete('/navigation/{navigationItem}', [\App\Http\Controllers\Admin\NavigationController::class, 'destroy'])->middleware('throttle:30,1')->name('navigation.destroy');
            Route::get('/categories', [SystemController::class, 'categories'])->name('categories.index');
            Route::post('/categories', [SystemController::class, 'storeCategory'])->name('categories.store');
            Route::put('/categories/{category}', [SystemController::class, 'updateCategory'])->name('categories.update');
            Route::delete('/categories/{category}', [SystemController::class, 'destroyCategory'])->name('categories.destroy');
            Route::post('/categories/bulk', [SystemController::class, 'bulkCategories'])->name('categories.bulk');
            Route::get('/content', [SystemController::class, 'content'])->name('content.index');
            Route::get('/content/create', [SystemController::class, 'createContent'])->name('content.create');
            Route::post('/content', [SystemController::class, 'storeContent'])->name('content.store');
            Route::get('/content/{content}/edit', [SystemController::class, 'editContent'])->name('content.edit');
            Route::put('/content/{content}', [SystemController::class, 'updateContent'])->name('content.update');
            Route::patch('/content/{content}/publish', [SystemController::class, 'toggleContentPublish'])->name('content.publish');
            Route::delete('/content/{content}', [SystemController::class, 'destroyContent'])->name('content.destroy');
            Route::get('/media', [MediaController::class, 'index'])->name('media.index');
            Route::post('/media', [MediaController::class, 'upload'])->middleware('throttle:10,1')->name('media.upload');
            Route::get('/media/download', [MediaController::class, 'download'])->name('media.download');
            Route::delete('/media', [MediaController::class, 'destroy'])->name('media.destroy');
        });
        Route::middleware('permission:settings.manage')->group(function (): void {
            Route::get('/bonuses', [AdminBonusController::class, 'index'])->name('bonuses.index');
            Route::put('/bonuses/caps', [AdminBonusController::class, 'updateCaps'])->middleware('throttle:30,1')->name('bonuses.caps');
            Route::get('/bonuses/report', [AdminBonusController::class, 'reportIndex'])->name('bonuses.report');
            Route::get('/bonuses/report.xlsx', [AdminBonusController::class, 'exportReport'])->middleware('throttle:30,1')->name('bonuses.report.xlsx');
            Route::get('/bonuses/report.csv', [AdminBonusController::class, 'reportCsv'])->middleware('throttle:30,1')->name('bonuses.report.csv');
            Route::post('/bonuses/transactions/cancel-selected', [AdminBonusController::class, 'cancelSelected'])->middleware('throttle:30,1')->name('bonuses.cancel-selected');
            Route::put('/bonuses/{bonusProgram}', [AdminBonusController::class, 'update'])->middleware('throttle:30,1')->name('bonuses.update');
            Route::post('/bonuses/transactions/{bonusTransaction}/extend', [AdminBonusController::class, 'extend'])->middleware('throttle:30,1')->name('bonuses.extend');
            Route::post('/bonuses/transactions/{bonusTransaction}/cancel', [AdminBonusController::class, 'cancel'])->middleware('throttle:30,1')->name('bonuses.cancel');
            Route::get('/settings', [SystemController::class, 'settings'])->name('settings');
            Route::put('/settings', [SystemController::class, 'updateSettings'])->name('settings.update');
            Route::get('/telegram', [SystemController::class, 'telegram'])->name('telegram');
            Route::put('/telegram', [SystemController::class, 'updateTelegram'])->name('telegram.update');
            Route::get('/payment-methods', [PaymentMethodController::class, 'index'])->name('payment-methods.index');
            Route::get('/payment-methods/create', [PaymentMethodController::class, 'create'])->name('payment-methods.create');
            Route::post('/payment-methods', [PaymentMethodController::class, 'store'])->name('payment-methods.store');
            Route::get('/payment-methods/{paymentMethod}/edit', [PaymentMethodController::class, 'edit'])->name('payment-methods.edit');
            Route::put('/payment-methods/{paymentMethod}', [PaymentMethodController::class, 'update'])->name('payment-methods.update');
            Route::post('/payment-methods/{paymentMethod}/toggle', [PaymentMethodController::class, 'toggle'])->name('payment-methods.toggle');
            Route::put('/payment-methods/starpay/credentials', [PaymentMethodController::class, 'updateStarPay'])->name('payment-methods.starpay');
            Route::post('/payment-methods/starpay/test', [PaymentMethodController::class, 'testStarPay'])->middleware('throttle:5,1')->name('payment-methods.starpay.test');
            Route::put('/payment-methods/arifpay/credentials', [PaymentMethodController::class, 'updateArifPay'])->name('payment-methods.arifpay');
            Route::get('/backups', [SystemController::class, 'backups'])->name('backups');
            Route::post('/backups', [SystemController::class, 'runBackup'])->name('backups.run');
        });
        Route::middleware('permission:audit.view')->get('/audit', [SystemController::class, 'audit'])->name('audit');
        Route::middleware('permission:audit.view')->group(function (): void {
            Route::get('/error-logs', [SystemController::class, 'errorLogs'])->name('error-logs.index');
            Route::get('/error-logs/{errorLog}', [SystemController::class, 'showErrorLog'])->name('error-logs.show');
        });
        Route::middleware('permission:reports.view')->group(function (): void {
            Route::get('/reports', [SystemController::class, 'reports'])->name('reports');
            Route::get('/reports/export/{type}', [SystemController::class, 'export'])->name('reports.export');
        });
    });
});

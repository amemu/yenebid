@php
    $menu = [
        'admin.dashboard' => 'Dashboard', 'admin.participants.index' => 'Participants',
        'admin.account-activity.index' => 'Account activity', 'admin.admins.index' => 'System admins',
        'admin.auctions.index' => 'Auctions', 'admin.coupons.index' => 'Coupon codes',
        'admin.bids.index' => 'Bids', 'admin.results.index' => 'Results',
        'admin.wallets.index' => 'Wallets', 'admin.ledger' => 'Ledger',
        'admin.payments.index' => 'Deposits', 'admin.direct-payments.index' => 'Direct payment report',
        'admin.payment-methods.index' => 'Payment methods',
        'admin.bonuses.index' => 'Bonus management', 'admin.bonuses.report' => 'Bonus report',
        'admin.settlements.index' => 'Settlements', 'admin.refunds.index' => 'Refunds',
        'admin.deliveries.index' => 'Deliveries', 'admin.tickets.index' => 'Tickets',
        'admin.categories.index' => 'Categories', 'admin.content.index' => 'CMS & SEO',
        'admin.navigation.index' => 'Menu management', 'admin.media.index' => 'Media',
        'admin.telegram' => 'Telegram login', 'admin.settings' => 'Settings',
        'admin.reports' => 'Reports', 'admin.audit' => 'Audit', 'admin.error-logs.index' => 'Error logs',
        'admin.backups' => 'Backups',
    ];
@endphp
@foreach ($menu as $name => $label)
    @if (\App\Support\AdminPermissions::canRoute(auth()->user(), $name))
        <a class="block rounded-2xl px-3 py-2.5 hover:bg-white/10 {{ request()->routeIs($name) ? 'bg-white/15 text-white' : '' }}" href="{{ route($name) }}">{{ $label }}</a>
    @endif
@endforeach
<a class="mt-4 block rounded-2xl px-3 py-2.5 hover:bg-white/10" href="{{ route('home') }}">View website</a>

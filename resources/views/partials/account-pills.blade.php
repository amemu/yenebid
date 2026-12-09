@php
    $pills = [
        ['label' => 'Dashboard', 'route' => 'dashboard'],
        ['label' => 'My profile', 'route' => 'profile'],
        ['label' => 'Wallet', 'route' => 'wallet.index'],
        ['label' => 'My auctions', 'route' => 'my.auctions'],
        ['label' => 'My bids', 'route' => 'my.bids'],
        ['label' => 'Notifications', 'route' => 'notifications.index'],
        ['label' => 'Support', 'route' => 'support.index'],
    ];
@endphp
<nav class="pill-nav">
    @foreach ($pills as $pill)
        <a href="{{ route($pill['route']) }}"
           class="pill-link {{ request()->routeIs($pill['route']) || request()->routeIs(str_replace('.index', '.*', $pill['route'])) ? 'pill-link-active' : '' }}">
            {{ $pill['label'] }}
        </a>
    @endforeach
    @if (auth()->user()->roles()->whereIn('slug', ['admin', 'finance', 'support'])->exists())
        <a href="{{ route('admin.dashboard') }}" class="pill-link">Administration</a>
    @endif
</nav>

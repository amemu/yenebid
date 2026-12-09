<?php

// Every admin route must be explicitly registered here. Unknown routes are denied.
return [
    'dashboard' => ['label' => 'Dashboard', 'legacy' => null, 'actions' => [
        'read' => ['dashboard'],
    ]],
    'participants' => ['label' => 'Participants', 'legacy' => 'users.manage', 'actions' => [
        'read' => ['users.index', 'participants.index', 'users.show'],
        'update' => ['users.update', 'users.ban', 'users.unban'],
        'delete' => ['users.purge-media'],
        'password' => ['users.password'],
        'identity' => ['users.identity'],
        'export' => ['exports.participants'],
        'bulk' => ['users.bulk'],
    ]],
    'admins' => ['label' => 'System administrators', 'legacy' => 'roles.manage', 'actions' => [
        'read' => ['admins.index'],
        'create' => ['admins.create', 'admins.store'],
        'update' => [],
        'delete' => [],
        'permissions' => ['admins.permissions.edit', 'admins.permissions.update'],
        'password' => [],
        'identity' => [],
    ]],
    'account-activity' => ['label' => 'Account activity', 'legacy' => 'users.manage', 'actions' => [
        'read' => ['account-activity.index'],
    ]],
    'auctions' => ['label' => 'Auctions', 'legacy' => 'auctions.manage', 'actions' => [
        'read' => ['auctions.index', 'auctions.show'],
        'create' => ['auctions.create', 'auctions.store', 'auctions.duplicate'],
        'update' => ['auctions.edit', 'auctions.update', 'auctions.pickup', 'auctions.feature', 'auctions.media-library'],
        'delete' => ['auctions.destroy'],
        'publish' => ['auctions.publish'],
        'transition' => ['auctions.transition', 'auctions.close', 'auctions.cancel'],
        'export' => ['exports.auctions'],
        'bulk' => ['auctions.bulk'],
    ]],
    'coupons' => ['label' => 'Coupon codes', 'legacy' => 'auctions.manage', 'actions' => [
        'read' => ['coupons.index'],
        'create' => ['coupons.create', 'coupons.store'],
        'update' => ['coupons.edit', 'coupons.update'],
    ]],
    'bids' => ['label' => 'Bids', 'legacy' => 'bids.view', 'actions' => [
        'read' => ['bids.index'], 'export' => ['exports.bids'], 'invalidate' => ['bids.invalidate'],
    ]],
    'results' => ['label' => 'Results', 'legacy' => 'results.review', 'actions' => [
        'read' => ['results.index', 'results.show'], 'export' => ['exports.results', 'exports.result'],
        'publish' => ['results.publish'],
    ]],
    'wallets' => ['label' => 'Wallets', 'legacy' => 'wallets.manage', 'actions' => [
        'read' => ['wallets.index', 'wallets.show'], 'export' => ['exports.wallets'],
        'adjust' => ['wallets.adjust'], 'top-up' => ['users.wallet-top-up'],
    ]],
    'ledger' => ['label' => 'Ledger', 'legacy' => 'wallets.manage', 'actions' => ['read' => ['ledger']]],
    'payments' => ['label' => 'Deposits', 'legacy' => 'payments.verify', 'actions' => [
        'read' => ['payments.index', 'payments.show'], 'export' => ['exports.payments'],
        'approve' => ['payments.approve'], 'reject' => ['payments.reject'],
        'delete' => ['payments.delete'], 'reverse-top-up' => ['payments.manual-top-ups.delete'],
        'bulk' => ['payments.bulk'],
    ]],
    'direct-payments' => ['label' => 'Direct payment report', 'legacy' => null, 'actions' => [
        'read' => ['direct-payments.index'],
        'delete' => ['direct-payments.bulk-delete'],
    ]],
    'settlements' => ['label' => 'Settlements', 'legacy' => 'settlements.manage', 'actions' => [
        'read' => ['settlements.index'], 'export' => ['exports.settlements'],
    ]],
    'refunds' => ['label' => 'Refunds', 'legacy' => 'refunds.manage', 'actions' => ['read' => ['refunds.index']]],
    'deliveries' => ['label' => 'Deliveries', 'legacy' => 'deliveries.manage', 'actions' => [
        'read' => ['deliveries.index'], 'update' => ['deliveries.update'], 'export' => ['exports.deliveries'],
        'bulk' => ['deliveries.bulk'],
    ]],
    'tickets' => ['label' => 'Support tickets', 'legacy' => 'tickets.manage', 'actions' => [
        'read' => ['tickets.index', 'tickets.show'], 'update' => ['tickets.update'], 'delete' => ['tickets.bulk-delete'],
        'download' => [],
    ]],
    'categories' => ['label' => 'Categories', 'legacy' => 'content.manage', 'actions' => [
        'read' => ['categories.index'], 'create' => ['categories.store'], 'update' => ['categories.update'],
        'delete' => ['categories.destroy'], 'bulk' => ['categories.bulk'],
    ]],
    'content' => ['label' => 'CMS and SEO', 'legacy' => 'content.manage', 'actions' => [
        'read' => ['content.index'], 'create' => ['content.create', 'content.store'],
        'update' => ['content.edit', 'content.update'], 'delete' => ['content.destroy'], 'publish' => ['content.publish'],
    ]],
    'navigation' => ['label' => 'Menu management', 'legacy' => 'content.manage', 'actions' => [
        'read' => ['navigation.index'], 'create' => ['navigation.store'],
        'update' => ['navigation.update'], 'delete' => ['navigation.destroy'],
    ]],
    'media' => ['label' => 'Media', 'legacy' => 'content.manage', 'actions' => [
        'read' => ['media.index'], 'create' => ['media.upload'], 'delete' => ['media.destroy'], 'download' => ['media.download'],
    ]],
    'payment-methods' => ['label' => 'Payment methods', 'legacy' => 'settings.manage', 'actions' => [
        'read' => ['payment-methods.index'], 'create' => ['payment-methods.create', 'payment-methods.store'],
        'update' => ['payment-methods.edit', 'payment-methods.update', 'payment-methods.toggle'],
        'credentials' => ['payment-methods.starpay', 'payment-methods.arifpay'],
        'test' => ['payment-methods.starpay.test'],
    ]],
    'bonuses' => ['label' => 'Bonus management', 'legacy' => 'settings.manage', 'actions' => [
        'read' => ['bonuses.index'], 'update' => ['bonuses.update', 'bonuses.caps'],
        'extend' => ['bonuses.extend'], 'cancel' => ['bonuses.cancel', 'bonuses.cancel-selected'],
        'reset' => ['users.bonus-reset'],
    ]],
    'bonus-report' => ['label' => 'Bonus report', 'legacy' => 'settings.manage', 'actions' => [
        'read' => ['bonuses.report'], 'export' => ['bonuses.report.csv', 'bonuses.report.xlsx'],
    ]],
    'telegram' => ['label' => 'Telegram login', 'legacy' => 'settings.manage', 'actions' => [
        'read' => ['telegram'], 'update' => ['telegram.update'],
    ]],
    'settings' => ['label' => 'Settings', 'legacy' => 'settings.manage', 'actions' => [
        'read' => ['settings'], 'update' => ['settings.update'],
    ]],
    'reports' => ['label' => 'Reports', 'legacy' => 'reports.view', 'actions' => [
        'read' => ['reports'], 'export' => ['reports.export'],
    ]],
    'audit' => ['label' => 'Audit log', 'legacy' => 'audit.view', 'actions' => ['read' => ['audit']]],
    'error-logs' => ['label' => 'Error logs', 'legacy' => 'audit.view', 'actions' => ['read' => ['error-logs.index', 'error-logs.show']]],
    'backups' => ['label' => 'Backups', 'legacy' => 'settings.manage', 'actions' => [
        'read' => ['backups'], 'create' => ['backups.run'],
    ]],
];

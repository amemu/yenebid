<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Request;

class AdminPermissions
{
    public static function catalog(): array
    {
        return config('admin_permissions', []);
    }

    public static function slugs(): array
    {
        $slugs = [];
        foreach (self::catalog() as $module => $group) {
            foreach ($group['actions'] as $action => $_) {
                if ($action !== 'bulk') {
                    $slugs[] = $module.'.'.$action;
                }
            }
        }
        return $slugs;
    }

    public static function forRoute(?string $name): ?string
    {
        foreach (self::catalog() as $module => $group) {
            foreach ($group['actions'] as $action => $routes) {
                if (in_array($name, array_map(fn ($route) => 'admin.'.$route, $routes), true)) {
                    return $module.'.'.$action;
                }
            }
        }
        return null;
    }

    public static function allows(User $user, string $permission): bool
    {
        [$module, $action] = array_pad(explode('.', $permission, 2), 2, '');
        $group = self::catalog()[$module] ?? null;
        if (! $group || ! array_key_exists($action, $group['actions'])) {
            return false;
        }
        if ($user->hasFullAdminAccess()) {
            return true;
        }
        if ($action === 'bulk') {
            return collect(array_keys($group['actions']))
                ->reject(fn ($action) => in_array($action, ['bulk', 'read', 'export', 'identity', 'password'], true))
                ->contains(fn ($action) => self::allows($user, $module.'.'.$action));
        }
        if ($user->admin_permissions !== null) {
            return in_array($permission, $user->admin_permissions, true);
        }
        // Preserve old finance/support roles, but never grant staff-management
        // authority just because a role can manage participants.
        $legacy = match ($permission) {
            'bids.invalidate' => 'bids.invalidate',
            'wallets.adjust', 'wallets.top-up' => 'wallets.adjust',
            default => $group['legacy'],
        };
        $user->loadMissing('roles.permissions');
        return $legacy !== null && $user->roles->flatMap->permissions->contains('slug', $legacy);
    }

    public static function required(Request $request): ?string
    {
        $permission = self::forRoute($request->route()?->getName());
        $name = $request->route()?->getName();
        $target = $request->route('user');
        if ($target instanceof User && $target->isStaff() && str_starts_with((string) $permission, 'participants.')) {
            $permission = 'admins.'.explode('.', $permission, 2)[1];
        }
        if ($name === 'admin.users.bulk') {
            $module = $request->input('scope') === 'admin' ? 'admins' : 'participants';
            return $module.'.'.($request->input('bulk_action') === 'delete' ? 'delete' : 'update');
        }
        $bulk = [
            'admin.auctions.bulk' => ['auctions', ['delete' => 'delete', 'publish' => 'publish', 'close' => 'transition', 'cancel' => 'transition', 'pause' => 'transition', 'live' => 'transition', 'archive' => 'transition', 'resume' => 'transition']],
            'admin.categories.bulk' => ['categories', ['delete' => 'delete']],
            'admin.payments.bulk' => ['payments', ['delete' => 'delete', 'approve' => 'approve', 'reject' => 'reject']],
            'admin.deliveries.bulk' => ['deliveries', []],
        ];
        if (isset($bulk[$name])) {
            [$module, $actions] = $bulk[$name];
            $action = $request->input('bulk_action', $request->input('action', ''));
            return $module.'.'.($actions[$action] ?? 'update');
        }
        return $permission;
    }

    public static function uiRules(User $user): array
    {
        $rules = [];
        foreach (app('router')->getRoutes() as $route) {
            if (! str_starts_with((string) $route->getName(), 'admin.')) {
                continue;
            }
            $permission = self::forRoute($route->getName());
            $target = request()->route('user');
            if ($target instanceof User && $target->isStaff() && str_starts_with((string) $permission, 'participants.')) {
                $permission = 'admins.'.explode('.', $permission, 2)[1];
            }
            $path = '/'.ltrim($route->uri(), '/');
            $pattern = preg_replace('/\\\\\{[^}]+\\\\\}/', '[^/]+', preg_quote($path, '~'));
            $scope = request()->routeIs('admin.admins.index') ? 'admin' : 'participant';
            $choices = self::bulkChoices($user, $route->getName(), $scope);
            $isChoiceBulk = in_array($route->getName(), ['admin.users.bulk', 'admin.auctions.bulk', 'admin.categories.bulk', 'admin.payments.bulk'], true);
            $rules[] = [
                'pattern' => '^'.$pattern.'/?$',
                'methods' => $route->methods(),
                'allowed' => $isChoiceBulk ? count($choices) > 0 : ($permission !== null && self::allows($user, $permission)),
                'name' => $route->getName(),
                'bulk_choices' => $isChoiceBulk ? $choices : null,
            ];
        }
        return $rules;
    }

    public static function canRoute(User $user, string $route): bool
    {
        $permission = self::forRoute($route);
        return $permission !== null && self::allows($user, $permission);
    }

    public static function bulkChoices(User $user, string $name, string $scope = 'participant'): array
    {
        $map = match ($name) {
            'admin.users.bulk' => array_fill_keys(['ban', 'unban', 'verify_identity', 'mark_pending', 'verify_account', 'unverify_account'], ($scope === 'admin' ? 'admins' : 'participants').'.update')
                + ['delete' => ($scope === 'admin' ? 'admins' : 'participants').'.delete'],
            'admin.auctions.bulk' => [
                'pause' => 'auctions.transition', 'live' => 'auctions.transition',
                'archive' => 'auctions.transition', 'cancel' => 'auctions.transition',
                'feature' => 'auctions.update', 'unfeature' => 'auctions.update',
            ],
            'admin.categories.bulk' => ['activate' => 'categories.update', 'deactivate' => 'categories.update', 'delete' => 'categories.delete'],
            'admin.payments.bulk' => ['approve' => 'payments.approve', 'reject' => 'payments.reject', 'delete' => 'payments.delete'],
            default => [],
        };
        return array_keys(array_filter($map, fn ($permission) => self::allows($user, $permission)));
    }
}

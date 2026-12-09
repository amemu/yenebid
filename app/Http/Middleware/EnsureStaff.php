<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use App\Models\User;
use App\Support\AdminAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EnsureStaff
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->isStaff() || $user->status !== 'active') {
            abort(403);
        }

        $permission = \App\Support\AdminPermissions::required($request);
        if ($request->routeIs('admin.dashboard') && ! $user->canAdmin('dashboard.read')) {
            foreach (\App\Support\AdminPermissions::catalog() as $group) {
                foreach ($group['actions']['read'] ?? [] as $route) {
                    if (\App\Support\AdminPermissions::canRoute($user, 'admin.'.$route)) {
                        return redirect()->route('admin.'.$route);
                    }
                }
            }
        }
        abort_unless($permission !== null && $user->canAdmin($permission), 403);

        if ($request->isMethodSafe()) {
            return $next($request);
        }

        return DB::transaction(function () use ($request, $next) {
            // Serialize access-changing requests against the same staff rows.
            // This prevents two concurrent removals of the last full admin.
            $staff = User::query()->whereHas('roles', fn ($q) => $q->whereIn('slug', ['admin', 'finance', 'support']))
                ->orderBy('id')->lockForUpdate()->get();
            $actor = $staff->firstWhere('id', $request->user()->id);
            abort_unless($actor && $actor->status === 'active', 403);
            $request->setUserResolver(fn () => $actor);
            $required = \App\Support\AdminPermissions::required($request);
            abort_unless($required && $actor->canAdmin($required), 403);
            $hadFullAdmin = $staff->contains(fn ($account) => $account->status === 'active' && $account->hasFullAdminAccess());
            $target = $request->route('user');
            if ($target instanceof User && $target->isStaff()) {
                AdminAccess::assertCanManage($actor, $target->fresh());
            }
            if ($request->routeIs('admin.users.bulk')) {
                foreach (User::query()->whereIn('id', (array) $request->input('ids', []))->get() as $account) {
                    if ($account->isStaff()) {
                        abort_unless($actor->hasFullAdminAccess() || $request->input('scope') === 'admin', 403);
                        AdminAccess::assertCanManage($actor, $account);
                    }
                }
            }
            if ($request->routeIs('admin.users.update') && $request->has('roles')) {
                AdminAccess::prohibitSelfAccessChange($actor, $target);
                abort_unless($actor->hasFullAdminAccess(), 403);
            }
            $fullAdmins = $staff->filter(fn ($account) => $account->status === 'active' && $account->hasFullAdminAccess());
            if ($fullAdmins->count() === 1) {
                $last = $fullAdmins->first();
                $removesLast = $target instanceof User && $target->id === $last->id && (
                    $request->routeIs('admin.users.ban')
                    || ($request->routeIs('admin.users.update') && (
                        $request->input('status') !== 'active'
                        || ($request->has('roles') && ! \App\Models\Role::query()
                            ->whereIn('id', (array) $request->input('roles'))->where('slug', 'admin')->exists())
                    ))
                    || ($request->routeIs('admin.admins.permissions.update') && ! $request->boolean('full_access'))
                );
                $removesLast = $removesLast || ($request->routeIs('admin.users.bulk')
                    && $request->input('scope') === 'admin'
                    && in_array((string) $last->id, array_map('strval', (array) $request->input('ids', [])), true)
                    && in_array($request->input('bulk_action'), ['ban', 'delete', 'unverify_account'], true));
                if ($removesLast) {
                    throw ValidationException::withMessages(['permissions' => 'At least one active full-access administrator must remain.']);
                }
            }
            $response = $next($request);
            if ($hadFullAdmin && ! User::query()->where('status', 'active')->whereNull('admin_permissions')
                ->whereHas('roles', fn ($q) => $q->where('slug', 'admin'))->exists()) {
                throw ValidationException::withMessages(['permissions' => 'At least one active full-access administrator must remain.']);
            }
            return $response;
        }, 3);
    }
}

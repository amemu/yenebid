<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePermission
{
    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $user = $request->user();

        if ($request->routeIs('admin.*')) {
            $required = \App\Support\AdminPermissions::required($request);
            abort_unless($user && $required && $user->canAdmin($required), 403);
            return $next($request);
        }

        if (! $user || ! $user->hasPermission($permission)) {
            abort(403);
        }

        return $next($request);
    }
}

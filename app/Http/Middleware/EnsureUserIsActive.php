<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->status === 'suspended') {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'This account is suspended.'], 403);
            }

            return redirect()->route('dashboard')->with('error', $user->suspension_reason ?: 'This account is suspended.');
        }

        return $next($request);
    }
}

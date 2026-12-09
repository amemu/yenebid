<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetSiteLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is('admin', 'admin/*')) {
            app()->setLocale(config('app.locale', 'en'));

            return $next($request);
        }

        $requested = $request->query('lang');
        if (is_string($requested) && in_array($requested, ['en', 'am'], true)) {
            $request->session()->put('site_locale', $requested);
        }

        $locale = $request->session()->get('site_locale', 'en');
        app()->setLocale(in_array($locale, ['en', 'am'], true) ? $locale : 'en');

        return $next($request);
    }
}

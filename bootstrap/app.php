<?php

use App\Exceptions\AuctionRuleException;
use App\Http\Middleware\EnsurePermission;
use App\Http\Middleware\EnsureStaff;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\SetSiteLocale;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withSchedule(function (Schedule $schedule): void {
        $schedule->command('auctions:sync')->everyMinute()->withoutOverlapping();
        $schedule->command('settlements:watch')->hourly()->withoutOverlapping();
        $schedule->command('errors:prune')->daily()->withoutOverlapping();
        $schedule->command('notifications:prune')->daily()->withoutOverlapping();
        $schedule->command('auctions:retention-archive')->daily()->withoutOverlapping();
        $schedule->command('bonuses:expire')->hourly()->withoutOverlapping();
    })
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [SetSiteLocale::class]);
        $middleware->alias([
            'active' => EnsureUserIsActive::class,
            'staff' => EnsureStaff::class,
            'permission' => EnsurePermission::class,
        ]);

        $middleware->validateCsrfTokens(except: [
            'webhooks/chapa',
            'webhooks/starpay',
            'webhooks/arifpay',
            'webhooks/telegram/contact',
        ]);

        $middleware->redirectGuestsTo('/login');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->report(function (\Throwable $exception): void {
            try {
                app(\App\Services\ApplicationErrorLogger::class)->record($exception, request());
            } catch (\Throwable $loggingFailure) {
                \Illuminate\Support\Facades\Log::error('Could not persist application error log.', [
                    'exception' => class_basename($loggingFailure),
                ]);
            }
        });
        $exceptions->dontFlash(['secret_key', 'webhook_secret', 'otp_code']);
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (AuctionRuleException $exception, Request $request) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'message' => $exception->getMessage(),
                    'context' => $exception->context,
                ], $exception->status, [], JSON_INVALID_UTF8_SUBSTITUTE);
            }

            return back()->withInput($request->except([
                'password', 'password_confirmation', 'current_password',
                'secret_key', 'webhook_secret', 'otp_code', 'code',
            ]))->with('error', $exception->getMessage())->with('error_context', $exception->context);
        });
    })->create();

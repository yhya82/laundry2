<?php

use App\Http\Middleware\ApplySecuritySessionLifetime;
use App\Http\Middleware\EnforcePasswordPolicy;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\ExplainSignOut;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetCurrentUserForAudit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;
use Symfony\Component\HttpKernel\Exception\HttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    // /broadcasting/auth + the private-channel rules (who may listen live).
    ->withBroadcasting(__DIR__.'/../routes/channels.php')
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
        ]);

        // Idle timeout from Settings → Security -- must run before StartSession.
        $middleware->prependToGroup('web', ApplySecuritySessionLifetime::class);

        $middleware->appendToGroup('web', EnsureUserIsActive::class);
        $middleware->appendToGroup('web', SetCurrentUserForAudit::class);
        // Temporary / expired password -> "Choose a new password" first.
        $middleware->appendToGroup('web', EnforcePasswordPolicy::class);
        // Tells the login page why someone was signed out (idle / by an Admin).
        $middleware->appendToGroup('web', ExplainSignOut::class);
        // Clickjacking / sniffing / referrer protection on every page.
        $middleware->appendToGroup('web', SecurityHeaders::class);
    })
    ->withSchedule(function (Schedule $schedule): void {
        // withoutOverlapping guards against a slow backup still running when
        // the next day's run fires; onOneServer matters once this runs on
        // more than one app node.
        $schedule->command('backup:run')->dailyAt('02:00')->withoutOverlapping()->onOneServer();
        $schedule->command('backup:cleanup')->dailyAt('03:00')->withoutOverlapping()->onOneServer();
        $schedule->command('health:monitor')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // The login (or logout) form was left open so long that its security
        // token expired. Instead of a bare "419 Page Expired", go back to the
        // login page and say so plainly (resources/views/auth/login.blade.php).
        // (Laravel turns the TokenMismatchException into a 419 HttpException
        // before these callbacks run, so that's what is matched here.)
        $exceptions->render(function (HttpException $e, Request $request) {
            // Too many sign-in requests from this device (the throttle:login
            // route limit): back to the form with the message under the
            // fields, instead of a bare "429 Too Many Requests" page.
            if ($e->getStatusCode() === 429 && $request->isMethod('post') && $request->is('login')) {
                return redirect()->route('login')
                    ->withInput($request->only('email'))
                    ->withErrors([
                        'login' => 'Too many attempts.',
                        'login_fields' => 'throttled',
                        'login_hint' => 'Try again in a minute or ask an Admin.',
                    ]);
            }

            if ($e->getStatusCode() === 419 && $request->is('login', 'logout')) {
                return redirect()->route('login')
                    ->withInput($request->only('email'))
                    ->with('login_expired', true);
            }
        });
    })->create();

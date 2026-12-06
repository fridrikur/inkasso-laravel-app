<?php

use App\Http\Middleware\CheckIpAndCountryAccess;
use App\Http\Middleware\RedirectByRole;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use App\Http\Middleware\CheckLoginIpWhitelist;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->web(append: [
            \App\Http\Middleware\CheckSessionTimeout::class,
            CheckIpAndCountryAccess::class,
        ]);

        $middleware->alias([
            'is-admin'         => \App\Http\Middleware\IsAdmin::class,
            'role'             => \Spatie\Permission\Middleware\RoleMiddleware::class,
            'permission'       => \Spatie\Permission\Middleware\PermissionMiddleware::class,
            'redirect.by.role' => RedirectByRole::class,
            'ip.whitelist'     => \App\Http\Middleware\CheckIpWhitelist::class,
            'ip.access'        => CheckIpAndCountryAccess::class,
            'login.ip.whitelist' => CheckLoginIpWhitelist::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->render(function (\Illuminate\Session\TokenMismatchException $e, $request) {
            if ($request->is('login/*') || $request->is('login')) {
                return redirect($request->fullUrl())
                    ->withInput($request->except('password'))
                    ->with('status', 'Din session udløb. Prøv at logge ind igen.');
            }
        });
    })->create();
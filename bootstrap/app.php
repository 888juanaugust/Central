<?php

use App\Client\Http\OpenCompany;
use App\Http\Middleware\EndInactiveSessions;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\TrustProxiesFromConfig;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // A deactivated user is signed out before the panel's own check would only refuse them.
        $middleware->prependToPriorityList(AuthenticatesRequests::class, EndInactiveSessions::class);
        // Several companies: the company a request works in opens before anything reads one (app/Client/Http/OpenCompany).
        $middleware->prependToPriorityList(EndInactiveSessions::class, OpenCompany::class);
        $middleware->appendToGroup('web', OpenCompany::class);
        $middleware->replace(TrustProxies::class, TrustProxiesFromConfig::class);
        $middleware->append(SecurityHeaders::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();

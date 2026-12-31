<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'role' => \Spatie\Permission\Middleware\RoleMiddleware::class,
            'permission' => \Spatie\Permission\Middleware\PermissionMiddleware::class,
            'active' => \App\Http\Middleware\EnsureAccountIsActive::class,
            'admin' => \App\Http\Middleware\EnsureAdmin::class,
            'formation.active' => \App\Http\Middleware\StudentWritable::class,
        ]);
        $middleware->validateCsrfTokens(except: ['myevc/webhooks/xpaye', 'myevc/webhooks/whatsapp/*']);   // authentifiés par leur signature ou leur adresse secrète
        $middleware->web(append: [\App\Http\Middleware\SecurityHeaders::class, \App\Http\Middleware\CaptureCampaign::class, \App\Http\Middleware\OptimiseSiteImages::class, \App\Http\Middleware\TrackSiteVisit::class]);
        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => route(auth()->user()->homeRoute()));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(fn (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e, \Illuminate\Http\Request $request) => $e->getStatusCode() === 419 ? \App\Support\SessionExpiree::reponse($request) : null);
    })->create();

<?php

use App\Exceptions\ApiErrorRenderer;
use App\Exceptions\ApiException;
use App\Http\Middleware\AddSecurityHeaders;
use App\Http\Middleware\RequireSameOriginForWrites;
use App\Http\Middleware\RestrictToLocalhost;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        apiPrefix: 'api/v1',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Dans cet ordre : les en-têtes de sécurité s'appliquent aussi aux refus.
        $middleware->prepend([AddSecurityHeaders::class, RestrictToLocalhost::class]);

        $middleware->api(append: [
            RequireSameOriginForWrites::class,
            'throttle:api',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Erreurs métier prévues : inutile de les journaliser.
        $exceptions->dontReport(ApiException::class);

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (Throwable $e, Request $request) {
            if ($request->is('api/*')) {
                return ApiErrorRenderer::render($e);
            }

            return null;
        });
    })->create();

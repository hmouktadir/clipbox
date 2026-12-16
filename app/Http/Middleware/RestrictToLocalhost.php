<?php

namespace App\Http\Middleware;

use App\Enums\ErrorCode;
use App\Exceptions\ApiErrorRenderer;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * ClipBox n'est utilisable que depuis la machine locale.
 *
 * - L'adresse du client doit être une adresse de bouclage.
 * - L'en-tête Host doit désigner la machine locale : cela bloque le
 *   « DNS rebinding », où un site distant fait pointer son propre nom vers
 *   127.0.0.1 pour lire les réponses de l'API.
 */
class RestrictToLocalhost
{
    private const LOOPBACK_IPS = ['127.0.0.1', '::1'];

    public const ALLOWED_HOSTS = ['127.0.0.1', 'localhost', '[::1]', '::1'];

    public function handle(Request $request, Closure $next): Response
    {
        if (! in_array($request->server('REMOTE_ADDR'), self::LOOPBACK_IPS, true)
            || ! in_array(strtolower($request->getHost()), self::ALLOWED_HOSTS, true)) {
            return ApiErrorRenderer::response(ErrorCode::Forbidden);
        }

        return $next($request);
    }
}

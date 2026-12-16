<?php

namespace App\Http\Middleware;

use App\Enums\ErrorCode;
use App\Exceptions\ApiErrorRenderer;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Protège l'API contre les requêtes forgées depuis un autre site ouvert dans
 * le navigateur (CSRF vers 127.0.0.1).
 *
 * Pour toute requête qui modifie quelque chose :
 * - l'en-tête X-Requested-With est exigé : un site tiers ne peut pas l'ajouter
 *   sans requête préalable CORS, que nous ne validons pas ;
 * - si le navigateur envoie un en-tête Origin, il doit être local.
 */
class RequireSameOriginForWrites
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethodSafe()) {
            return $next($request);
        }

        if ($request->header('X-Requested-With') !== 'XMLHttpRequest' || ! $this->originIsLocal($request)) {
            return ApiErrorRenderer::response(ErrorCode::Forbidden);
        }

        return $next($request);
    }

    private function originIsLocal(Request $request): bool
    {
        $origin = $request->header('Origin');

        if ($origin === null) {
            return true;
        }

        $host = parse_url($origin, PHP_URL_HOST);

        return is_string($host) && in_array(strtolower($host), RestrictToLocalhost::ALLOWED_HOSTS, true);
    }
}

<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * En-têtes de sécurité sur toutes les réponses, y compris les refus.
 *
 * - Aucun site ne peut afficher ClipBox dans un cadre : cela empêche le
 *   « clickjacking » (faire cliquer à son insu sur « Supprimer » à travers
 *   un cadre invisible posé sur une autre page).
 * - Pas de devinette du type de contenu par le navigateur.
 * - Aucune adresse de page envoyée aux autres sites.
 */
class AddSecurityHeaders
{
    public const HEADERS = [
        'Content-Security-Policy' => "frame-ancestors 'none'",
        'X-Frame-Options' => 'DENY',
        'X-Content-Type-Options' => 'nosniff',
        // Pas « no-referrer » : le navigateur enverrait alors « Origin: null » sur les POST,
        // refusés par RequireSameOriginForWrites.
        'Referrer-Policy' => 'same-origin',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        foreach (self::HEADERS as $name => $value) {
            $response->headers->set($name, $value);
        }

        return $response;
    }
}

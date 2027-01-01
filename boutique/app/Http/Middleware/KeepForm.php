<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Formulaires envoyés par resources/js/formulaires.js : la page reste affichée pendant l'envoi.
 * En cas d'erreur de saisie, Laravel répond déjà en JSON ; en cas de succès, on donne l'adresse
 * suivante au lieu d'une redirection (que le navigateur suivrait en cachette, en usant le message).
 */
class KeepForm
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        return $request->hasHeader('X-Garder-Formulaire') && $response instanceof RedirectResponse
            ? response()->json(['redirect' => $response->getTargetUrl()])
            : $response;
    }
}

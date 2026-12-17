<?php

namespace App\Support;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Erreur 419 sur les pages de compte : formulaire resté ouvert trop longtemps, double clic, ou connexion déjà faite
 * dans un autre onglet. La requête périmée n'est jamais exécutée : on ramène la personne sur une page à jour.
 */
class SessionExpiree
{
    private const FORMULAIRES = ['login.attempt' => 'login', 'password.email' => 'email', 'password.update' => 'email'];

    public static function reponse(Request $request): ?RedirectResponse
    {
        $route = $request->route()?->getName();
        if ($request->expectsJson() || (! isset(self::FORMULAIRES[$route]) && $route !== 'logout')) {
            return null;   // ailleurs, la page 419 habituelle
        }
        if ($user = $request->user()) {
            $redirect = redirect()->route($user->homeRoute());

            return $route === 'logout' ? $redirect->with('toast', 'La page avait expiré. Cliquez à nouveau sur « Se déconnecter ».') : $redirect;
        }
        if ($route === 'logout') {
            return redirect()->route('login')->with('status', 'Vous êtes déconnecté. À bientôt !');
        }
        $champ = self::FORMULAIRES[$route];
        $message = 'La page était ouverte depuis trop longtemps. Elle est à jour : '.($route === 'password.email' ? 'envoyez à nouveau.' : 'saisissez à nouveau votre mot de passe.');
        $url = match ($route) {
            'login.attempt' => route('login'),
            'password.email' => route('password.request'),
            // Même lien de réinitialisation, avec ses paramètres
            default => route('password.reset', ['token' => (string) $request->input('token') ?: 'expire', 'email' => $request->input('email')] + ($request->boolean('activation') ? ['activation' => 1] : [])),
        };

        return redirect()->to($url)->withInput($request->only($champ))->withErrors([$champ => $message]);
    }
}

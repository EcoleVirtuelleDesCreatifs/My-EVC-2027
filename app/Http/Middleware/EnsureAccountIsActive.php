<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Un compte suspendu est déconnecté et dirigé vers la page « Compte suspendu ». */
class EnsureAccountIsActive
{
    private const ENTREPRISE = ['entreprise.*', 'myevc', 'myevc.notifications', 'myevc.profil', 'fichier.reco', 'fichier.reco.rapport', 'fichier.reco.tache', 'fichier.reco.document'];

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->status === 'suspendu') {
            Auth::logout();
            $request->session()->invalidate();

            return redirect()->route('compte.suspendu');
        }

        // Un responsable d'entreprise n'a accès qu'à ces pages ; tout le reste de MY EVC lui est fermé.
        if ($request->user()?->space() === 'entreprise' && ! $request->routeIs(self::ENTREPRISE)) {
            abort(403);
        }

        return $next($request);
    }
}

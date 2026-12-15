<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Un compte suspendu est déconnecté et dirigé vers la page « Compte suspendu ». */
class EnsureAccountIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->status === 'suspendu') {
            Auth::logout();
            $request->session()->invalidate();

            return redirect()->route('compte.suspendu');
        }

        return $next($request);
    }
}

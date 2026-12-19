<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Un compte désactivé ou verrouillé est déconnecté immédiatement. */
class CompteActif
{
    public function handle(Request $request, Closure $next)
    {
        if ($request->user() && ! $request->user()->actif) {
            Auth::logout();
            $request->session()->invalidate();

            return redirect()->route('connexion')->withErrors(['email' => 'Ce compte est désactivé.']);
        }

        return $next($request);
    }
}

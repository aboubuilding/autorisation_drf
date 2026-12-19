<?php

namespace App\Http\Controllers;

use App\Http\Requests\{ConnexionRequest, MotDePasseRequest};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth, RateLimiter};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function formulaire()
    {
        return view('auth.connexion');
    }

    public function connexion(ConnexionRequest $request)
    {
        // Verrouillage après cinq échecs
        $cle = Str::lower($request->input('email')).'|'.$request->ip();
        if (RateLimiter::tooManyAttempts($cle, 5)) {
            throw ValidationException::withMessages(['email' => 'Compte temporairement verrouillé. Réessayez dans '
                .ceil(RateLimiter::availableIn($cle) / 60).' minute(s).']);
        }
        if (! Auth::attempt($request->validated() + ['actif' => true], $request->boolean('souvenir'))) {
            RateLimiter::hit($cle, 900);
            throw ValidationException::withMessages(['email' => 'Identifiants incorrects ou compte désactivé.']);
        }
        RateLimiter::clear($cle);
        $request->session()->regenerate();

        return redirect()->intended(route('tableau-de-bord'));
    }

    public function deconnexion(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('connexion');
    }

    public function compte()
    {
        return view('auth.compte');
    }

    public function motDePasse(MotDePasseRequest $request)
    {
        $request->user()->update(['password' => $request->validated('password')]);

        return $this->ok('Mot de passe modifié.');
    }
}

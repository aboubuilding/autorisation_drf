<?php

use App\Http\Controllers\{AuthController, GuideController, VerificationController};
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    // Page publique : aucun contenu issu de la base
    Route::view('/presentation', 'presentation')->name('presentation');
    Route::get('/connexion', [AuthController::class, 'formulaire'])->name('connexion');
    Route::post('/connexion', [AuthController::class, 'connexion'])->middleware('throttle:20,1');
});

// Vérification publique d'un document (désactivée par défaut)
Route::get('/verification/{uuid}/{jeton}', VerificationController::class)->middleware('throttle:30,1')->name('verification');

Route::middleware(['auth', 'actif'])->group(function () {
    Route::post('/deconnexion', [AuthController::class, 'deconnexion'])->name('deconnexion');
    Route::get('/mon-compte', [AuthController::class, 'compte'])->name('compte');
    Route::put('/mon-compte/mot-de-passe', [AuthController::class, 'motDePasse'])->name('compte.mot-de-passe');
    // Guide d'utilisation du profil (PDF), servi par l'application : docs/ n'est pas public
    Route::get('/guide/{profil?}', [GuideController::class, 'telecharger'])->whereIn('profil', array_keys(GuideController::GUIDES))->name('guide');

    foreach (glob(__DIR__.'/drf/*.php') as $fichier) {
        require $fichier;
    }
});

<?php

use App\Http\Controllers\ReferentielController as C;
use Illuminate\Support\Facades\Route;

Route::controller(C::class)->group(function () {
    Route::get('/operateurs/{operateur}', 'operateur')->name('operateurs.fiche');
    Route::post('/operateurs/{operateur}/fusionner', 'fusionner')->name('operateurs.fusionner');
    Route::post('/itineraires/{itineraire}/dupliquer', 'dupliquerItineraire')->name('itineraires.dupliquer');
    Route::post('/produits/reordonner', 'reordonner')->name('referentiels.reordonner');
    Route::post('/signataires/{signataire}/designer', 'designer')->name('signataires.designer');
    Route::post('/signataires/{signataire}/cloturer', 'cloturer')->name('signataires.cloturer');
    Route::post('/structures/{structure}/par-defaut', 'parDefaut')->name('structures.defaut');
    Route::post('/utilisateurs/{user}/reinitialiser', 'reinitialiser')->name('utilisateurs.reinitialiser');
    Route::post('/referentiels/{ressource}/rapide', 'operateurRapide')->where('ressource', 'operateurs')->name('operateurs.rapide');

    Route::get('/referentiels/{ressource}', 'index')->name('referentiels.index');
    Route::post('/referentiels/{ressource}', 'store')->name('referentiels.store');
    Route::put('/referentiels/{ressource}/{id}', 'update')->whereNumber('id')->name('referentiels.update');
    Route::post('/referentiels/{ressource}/{id}/actif', 'actif')->whereNumber('id')->name('referentiels.actif');
    Route::delete('/referentiels/{ressource}/{id}', 'destroy')->whereNumber('id')->name('referentiels.destroy');
});

<?php

use App\Http\Controllers\{CoupeController, DossierController, TransportController};
use Illuminate\Support\Facades\Route;

Route::controller(TransportController::class)->prefix('transports')->name('transports.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/export', 'export')->name('export');
    Route::get('/operateurs', 'operateurs')->name('operateurs');
    Route::get('/nouveau', 'create')->name('create');
    Route::get('/source/{source}', 'source')->name('source');
    Route::post('/recapitulatif', 'recapitulatif')->name('recapitulatif');
    Route::post('/', 'store')->name('store');
    Route::get('/{transport}', 'show')->whereNumber('transport')->name('show');
    Route::get('/{transport}/modifier', 'edit')->name('edit');
    Route::put('/{transport}', 'update')->name('update');
    Route::post('/{transport}/dupliquer', 'dupliquer')->name('dupliquer');
});

Route::controller(CoupeController::class)->prefix('coupes')->name('coupes.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/export', 'export')->name('export');
    Route::get('/nouvelle', 'create')->name('create');
    Route::get('/renouvellements', 'renouvellements')->name('renouvellements');
    Route::post('/recapitulatif', 'recapitulatif')->name('recapitulatif');
    Route::post('/', 'store')->name('store');
    Route::get('/{coupe}', 'show')->whereNumber('coupe')->name('show');
    Route::get('/{coupe}/modifier', 'edit')->name('edit');
    Route::put('/{coupe}', 'update')->name('update');
    Route::post('/{coupe}/renouveler', 'renouveler')->name('renouveler');
});

Route::controller(DossierController::class)->group(function () {
    Route::get('/annulations', 'annulations')->name('annulations.index');
    Route::get('/impressions', 'impressions')->name('impressions.index');
    Route::post('/impressions/decalage', 'decalage')->name('impressions.decalage');

    Route::prefix('dossiers/{famille}/{id}')->whereIn('famille', ['transport', 'coupe'])->whereNumber('id')->name('dossiers.')->group(function () {
        Route::post('/etablir', 'etablir')->name('etablir');
        Route::post('/decision', 'decider')->name('decision');
        Route::post('/numero', 'numeroter')->name('numero');
        Route::post('/invalider', 'invalider')->name('invalider');
        Route::post('/retablir', 'retablir')->name('retablir');
        Route::post('/annuler', 'annuler')->name('annuler');
        Route::delete('/', 'supprimer')->name('supprimer');
        Route::post('/imprimer', 'imprimer')->name('imprimer');
        Route::get('/pdf', 'pdf')->name('pdf');
        Route::get('/apercu', 'apercu')->name('apercu');
        Route::get('/word', 'word')->name('word');
        Route::post('/archiver', 'archiver')->name('archiver');
    });
});

// Départs de véhicules : quantités effectivement transportées sous une autorisation



<?php

use App\Http\Controllers\RepriseController;
use Illuminate\Support\Facades\Route;

Route::controller(RepriseController::class)->prefix('reprise')->name('reprise.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/nouveau', 'create')->name('create');
    Route::post('/', 'store')->name('store');
    Route::get('/verification', 'verification')->name('verification');
    Route::get('/rapport', 'rapport')->name('rapport');
    Route::post('/recalculer', 'recalculer')->name('recalculer');
    Route::post('/cloturer', 'cloturer')->name('cloturer');
    Route::get('/lots/{lot}', 'show')->name('show');
    Route::get('/lots/{lot}/export', 'exporter')->name('exporter');
    Route::post('/lots/{lot}/analyser', 'analyser')->name('analyser');
    Route::post('/lots/{lot}/decision', 'decider')->name('decision');
    Route::post('/lots/{lot}/annuler', 'annuler')->name('annuler');
    Route::get('/documents/{element}', 'element')->name('element');
    Route::get('/documents/{element}/fichier', 'document')->name('document');
    Route::post('/documents/{element}/corriger', 'corriger')->name('corriger');
    Route::post('/documents/{element}/valider', 'valider')->name('valider');
    Route::post('/documents/{element}/rejeter', 'rejeter')->name('rejeter');
    Route::post('/documents/{element}/doublon', 'doublon')->name('doublon');
});

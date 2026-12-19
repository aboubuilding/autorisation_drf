<?php

use App\Http\Controllers\{FichierController, QuittanceController, QuotaController, SourceController};
use Illuminate\Support\Facades\Route;

Route::get('/fichiers/{fichier}', [FichierController::class, 'voir'])->name('fichiers.voir');

Route::controller(SourceController::class)->prefix('dossiers-source')->name('sources.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/export', 'export')->name('export');
    Route::get('/nouveau', 'create')->name('create');
    Route::post('/', 'store')->name('store');
    Route::get('/{source}', 'show')->name('show');
    Route::put('/{source}', 'update')->name('update');
    Route::post('/{source}/annuler', 'annuler')->name('annuler');
});
Route::get('/quotas', [QuotaController::class, 'index'])->name('quotas.index');
Route::get('/quotas/{source}/releve', [QuotaController::class, 'releve'])->name('quotas.releve');
Route::controller(QuittanceController::class)->prefix('quittances')->name('quittances.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->name('store');
    Route::put('/{quittance}', 'update')->name('update');
    Route::post('/{quittance}/scan', 'piece')->name('piece');
});

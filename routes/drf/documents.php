<?php

use App\Http\Controllers\{ArchiveController, DepotController, RapprochementController};
use Illuminate\Support\Facades\Route;

Route::controller(DepotController::class)->prefix('depot')->name('depot.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/{document}/apercu', 'apercu')->name('apercu');
    Route::get('/{document}/traiter', 'traiter')->name('traiter');
    Route::post('/{document}/joindre', 'joindre')->name('joindre');
    Route::post('/{document}/regulariser', 'regulariser')->name('regulariser');
    Route::post('/{document}/rejeter', 'rejeter')->name('rejeter');
    Route::post('/{document}/doublon', 'doublon')->name('doublon');
});
Route::get('/actes-drive', [\App\Http\Controllers\ActesDriveController::class, 'index'])->name('actes-drive.index');
Route::get('/actes-drive/fichier', [\App\Http\Controllers\ActesDriveController::class, 'fichier'])->name('actes-drive.fichier');
Route::get('/actes-drive/apercu', [\App\Http\Controllers\ActesDriveController::class, 'apercu'])->name('actes-drive.apercu');
Route::controller(\App\Http\Controllers\TransportsHistoriquesController::class)->prefix('anciens-transports')->name('transports-historiques.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/export', 'export')->name('export');
    Route::post('/verifier', 'lancer')->name('lancer');
    Route::get('/verification', 'verification')->name('verification');
    Route::get('/fichiers/{fichier}', 'fichier')->name('fichier');
    Route::get('/fichiers/{fichier}/apercu', 'apercu')->name('apercu');
    Route::get('/{acte}', 'show')->name('show');
    Route::post('/{acte}/invalider', 'invalider')->name('invalider');
    Route::post('/{acte}/retablir', 'retablir')->name('retablir');
});
Route::get('/archives', [ArchiveController::class, 'index'])->name('archives.index');
Route::post('/archives/{fichier}/verifier', [ArchiveController::class, 'verifier'])->name('archives.verifier');
Route::controller(RapprochementController::class)->prefix('rapprochement')->name('rapprochement.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/export', 'export')->name('export');
    Route::post('/lancer', 'lancer')->name('lancer');
    Route::post('/{anomalie}/resoudre', 'resoudre')->name('resoudre');
});

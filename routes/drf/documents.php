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
Route::get('/archives', [ArchiveController::class, 'index'])->name('archives.index');
Route::post('/archives/{fichier}/verifier', [ArchiveController::class, 'verifier'])->name('archives.verifier');
Route::controller(RapprochementController::class)->prefix('rapprochement')->name('rapprochement.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/export', 'export')->name('export');
    Route::post('/lancer', 'lancer')->name('lancer');
    Route::post('/{anomalie}/resoudre', 'resoudre')->name('resoudre');
});

<?php

use App\Http\Controllers\AdministrationController;
use Illuminate\Support\Facades\Route;

Route::controller(AdministrationController::class)->prefix('administration')->name('administration.')->group(function () {
    Route::get('/modeles', 'modeles')->name('modeles');
    Route::post('/modeles/decalage', 'decalage')->name('modeles.decalage');
    Route::get('/modeles/{type}/essai', 'essai')->name('modeles.essai');
    Route::post('/modeles/{type}/televerser', 'televerser')->name('modeles.televerser');
    Route::post('/modeles/{type}/activer', 'activer')->name('modeles.activer');
    Route::get('/parametres', 'parametres')->name('parametres');
    Route::post('/parametres', 'enregistrerParametres')->name('parametres.enregistrer');
    Route::post('/parametres/tester', 'testerArchive')->name('parametres.tester');
    Route::get('/audit', 'audit')->name('audit');
    Route::get('/audit/export', 'exporterAudit')->name('audit.export');
    Route::get('/systeme', 'systeme')->name('systeme');
    Route::post('/systeme/sauvegarder', 'sauvegarder')->name('systeme.sauvegarder');
    Route::get('/systeme/sauvegardes/{nom}', 'telecharger')->name('systeme.telecharger');
    Route::post('/systeme/relancer', 'relancer')->name('systeme.relancer');
    Route::post('/systeme/restauration', 'testRestauration')->name('systeme.restauration');
});

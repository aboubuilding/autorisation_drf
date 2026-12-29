<?php

use App\Http\Controllers\{AccueilController, StatistiqueController};
use Illuminate\Support\Facades\Route;

Route::get('/', AccueilController::class)->name('tableau-de-bord');
Route::get('/activite-du-jour', [AccueilController::class, 'jour'])->name('jour');

Route::controller(StatistiqueController::class)->prefix('statistiques')->name('statistiques.')->group(function () {
    Route::get('/', 'tableau')->name('tableau');
    Route::get('/rapports', 'rapports')->name('rapports');
    Route::get('/rapports/export/{format}', 'exporterRapport')->whereIn('format', ['xlsx', 'pdf'])->name('rapports.export');
    Route::post('/rapports/filtres', 'enregistrerFiltres')->name('filtres');
    Route::get('/alertes', 'alertes')->name('alertes');
    Route::get('/registre', 'registre')->name('registre');
    Route::get('/registre/json', 'json')->name('json');
    Route::get('/consolidation', 'consolidation')->name('consolidation');
    Route::post('/consolidation/dossiers', 'ajouterDossier')->name('consolidation.dossier');
    Route::post('/consolidation/planifier', 'planifier')->name('consolidation.planifier');
    Route::post('/consolidation/lancer', 'consolider')->name('consolidation.lancer');
});

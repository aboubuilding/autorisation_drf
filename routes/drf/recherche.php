<?php

use App\Http\Controllers\RechercheController;
use Illuminate\Support\Facades\Route;

// Recherche globale (en-tête) et multicritère
Route::get('/recherche', [RechercheController::class, 'index'])->name('recherche');

<?php

use App\Http\Controllers\SaisieMasseController;
use Illuminate\Support\Facades\Route;

Route::get('/saisie-en-masse', [SaisieMasseController::class, 'create'])->name('masse.create');
Route::post('/saisie-en-masse', [SaisieMasseController::class, 'store'])->name('masse.store');

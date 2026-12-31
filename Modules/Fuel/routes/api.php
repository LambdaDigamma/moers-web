<?php

use Illuminate\Support\Facades\Route;
use Modules\Fuel\Http\Controllers\FuelController;

Route::get('/fuel', [FuelController::class, 'prices'])->name('fuel.index');
Route::get('/fuel/{station}/history', [FuelController::class, 'history'])->whereUuid('station')->name('fuel.history');

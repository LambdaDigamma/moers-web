<?php

use Illuminate\Support\Facades\Route;
use Modules\Fuel\Http\Controllers\FuelController;

Route::get('/spritpreise', [FuelController::class, 'index'])->name('fuel.index');
Route::get('/spritpreise/{station}', [FuelController::class, 'show'])->whereUuid('station')->name('fuel.show');

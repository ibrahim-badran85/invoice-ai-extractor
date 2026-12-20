<?php

use App\Http\Controllers\Api\ExtractionController;
use Illuminate\Support\Facades\Route;

Route::post('extract', [ExtractionController::class, 'store'])
    ->middleware('throttle:extract');

Route::get('extractions/{run}', [ExtractionController::class, 'show']);

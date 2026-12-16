<?php

/*
| API REST de ClipBox, préfixée par /api/v1 (voir bootstrap/app.php).
| Les adresses inconnues renvoient une erreur NOT_FOUND au format JSON standard.
*/

use App\Http\Controllers\AnalyzeVideoController;
use Illuminate\Support\Facades\Route;

Route::post('/videos/analyze', AnalyzeVideoController::class)
    ->middleware('throttle:analyze')
    ->name('videos.analyze');

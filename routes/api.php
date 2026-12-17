<?php

/*
| API REST de ClipBox, préfixée par /api/v1 (voir bootstrap/app.php).
| Les adresses inconnues renvoient une erreur NOT_FOUND au format JSON standard.
*/

use App\Http\Controllers\AnalyzeVideoController;
use App\Http\Controllers\DownloadController;
use App\Http\Controllers\SystemController;
use Illuminate\Support\Facades\Route;

// Identifiant de téléchargement : ULID uniquement (sinon 404).
Route::pattern('download', '[0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{26}');

Route::post('/videos/analyze', AnalyzeVideoController::class)
    ->middleware('throttle:analyze')
    ->name('videos.analyze');

Route::controller(SystemController::class)
    ->prefix('system')
    ->name('system.')
    ->group(function () {
        Route::get('/status', 'status')->name('status');
        // Lance yt-dlp, FFmpeg et le runtime JavaScript (--version) : débit limité.
        Route::get('/health', 'health')->middleware('throttle:health')->name('health');
    });

Route::controller(DownloadController::class)
    ->prefix('downloads')
    ->name('downloads.')
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('throttle:downloads')->name('store');
        Route::get('/{download}', 'show')->name('show');
        Route::post('/{download}/cancel', 'cancel')->name('cancel');
        Route::post('/{download}/retry', 'retry')->middleware('throttle:downloads')->name('retry');
        Route::delete('/{download}', 'destroy')->name('destroy');
        Route::get('/{download}/file', 'file')->name('file');
    });

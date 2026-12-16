<?php

use Illuminate\Support\Facades\Route;

// Application React (SPA) : toutes les adresses hors /api renvoient la même page.
Route::view('/{path?}', 'app')->where('path', '^(?!api(/|$)).*$');

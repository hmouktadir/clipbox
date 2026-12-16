<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Téléchargements « en cours » sans signe de vie : passés en échec relançable.
Schedule::command('clipbox:fail-stale')->everyMinute()->withoutOverlapping();

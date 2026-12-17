<?php

use App\System\Heartbeats;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Téléchargements « en cours » sans signe de vie : passés en échec relançable.
Schedule::command('clipbox:fail-stale')->everyMinute()->withoutOverlapping();

// Fichiers dont la durée de conservation est dépassée (désactivable : CLIPBOX_RETENTION_DAYS=0).
Schedule::command('clipbox:cleanup')->hourly()->withoutOverlapping();

// Signal de vie du planificateur, affiché sur la page Diagnostic.
Schedule::call(fn () => app(Heartbeats::class)->beat(Heartbeats::SCHEDULER))
    ->everyMinute()
    ->name('clipbox:scheduler-heartbeat');

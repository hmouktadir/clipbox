<?php

namespace Tests;

use App\Process\ProcessLauncher;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Process;
use Tests\Support\StrayProcessLauncher;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Aucun processus réel (donc aucun appel réseau par yt-dlp) : toute
        // commande lancée via Process ou ProcessLauncher doit être simulée.
        Process::preventStrayProcesses();
        Process::fake([]);
        $this->app->instance(ProcessLauncher::class, new StrayProcessLauncher);
    }
}

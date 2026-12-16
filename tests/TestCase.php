<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Process;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Aucun processus réel (donc aucun appel réseau par yt-dlp) : toute
        // commande lancée via Process doit avoir été simulée par le test.
        Process::preventStrayProcesses();
        Process::fake([]);
    }
}

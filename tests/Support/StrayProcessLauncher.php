<?php

namespace Tests\Support;

use App\Process\ProcessLauncher;
use App\Process\RunningProcess;
use RuntimeException;

/**
 * Lanceur par défaut des tests : tout lancement non simulé échoue.
 */
final class StrayProcessLauncher implements ProcessLauncher
{
    public function start(array $command, string $workingDirectory): RunningProcess
    {
        throw new RuntimeException('Processus réel interdit dans les tests : '.implode(' ', $command));
    }
}

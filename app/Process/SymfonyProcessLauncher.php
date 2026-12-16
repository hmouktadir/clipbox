<?php

namespace App\Process;

use Symfony\Component\Process\Process;

/**
 * Lance les processus avec Symfony Process. Le délai maximal est surveillé
 * par l'appelant (pas de pcntl sous Windows), d'où l'absence de timeout ici.
 */
final class SymfonyProcessLauncher implements ProcessLauncher
{
    public function start(array $command, string $workingDirectory): RunningProcess
    {
        $process = new Process($command, $workingDirectory, ChildEnvironment::variables(), null, null);
        $process->start();

        return new SymfonyRunningProcess($process);
    }
}

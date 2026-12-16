<?php

namespace App\Process;

/**
 * Lance un processus surveillé. Remplacé par un faux dans les tests.
 */
interface ProcessLauncher
{
    /**
     * @param  list<string>  $command  tableau d'arguments, jamais une chaîne shell
     */
    public function start(array $command, string $workingDirectory): RunningProcess;
}

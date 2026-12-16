<?php

namespace App\Process;

use Symfony\Component\Process\Process;

final class SymfonyRunningProcess implements RunningProcess
{
    public function __construct(private readonly Process $process) {}

    public function isRunning(): bool
    {
        return $this->process->isRunning();
    }

    public function readOutput(): string
    {
        return $this->process->getIncrementalOutput();
    }

    public function readErrorOutput(): string
    {
        return $this->process->getIncrementalErrorOutput();
    }

    public function exitCode(): ?int
    {
        return $this->process->getExitCode();
    }

    public function stop(): void
    {
        if (! $this->process->isRunning()) {
            return;
        }

        $pid = $this->process->getPid();

        // Sous Windows, tuer seulement le parent laisserait ffmpeg ou deno
        // tourner : taskkill /T arrête toute l'arborescence.
        if (PHP_OS_FAMILY === 'Windows' && $pid !== null) {
            (new Process(['taskkill', '/PID', (string) $pid, '/T', '/F']))->run();
        }

        $this->process->stop(5);
    }
}

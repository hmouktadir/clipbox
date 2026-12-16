<?php

namespace App\Process;

interface RunningProcess
{
    public function isRunning(): bool;

    /**
     * Sortie standard produite depuis le dernier appel.
     */
    public function readOutput(): string;

    /**
     * Sortie d'erreur produite depuis le dernier appel.
     */
    public function readErrorOutput(): string;

    /**
     * Code de sortie, null tant que le processus tourne.
     */
    public function exitCode(): ?int;

    /**
     * Arrête le processus et tous ses enfants (ffmpeg, runtime JavaScript…).
     */
    public function stop(): void;
}

<?php

namespace Tests\Support;

use App\Process\RunningProcess;
use Closure;

/**
 * Processus simulé : chaque appel à isRunning() joue une étape (sorties
 * produites, action éventuelle) ; après la dernière, le processus est fini.
 */
final class ScriptedProcess implements RunningProcess
{
    private int $step = 0;

    private string $out = '';

    private string $err = '';

    public bool $stopped = false;

    /**
     * @param  list<array{out?: string, err?: string, do?: Closure}>  $steps
     */
    public function __construct(private readonly array $steps, private readonly int $exitCode = 0) {}

    public function isRunning(): bool
    {
        if ($this->stopped || $this->step >= count($this->steps)) {
            return false;
        }

        $step = $this->steps[$this->step++];
        $this->out .= $step['out'] ?? '';
        $this->err .= $step['err'] ?? '';

        if (isset($step['do'])) {
            ($step['do'])();
        }

        return true;
    }

    public function readOutput(): string
    {
        [$out, $this->out] = [$this->out, ''];

        return $out;
    }

    public function readErrorOutput(): string
    {
        [$err, $this->err] = [$this->err, ''];

        return $err;
    }

    public function exitCode(): ?int
    {
        return $this->stopped ? 1 : $this->exitCode;
    }

    public function stop(): void
    {
        $this->stopped = true;
    }
}

<?php

namespace Tests\Support;

use App\Process\ProcessLauncher;
use App\Process\RunningProcess;
use Closure;

/**
 * Lanceur simulé : la fabrique reçoit la commande et le dossier de travail
 * et renvoie un ScriptedProcess. Les lancements sont enregistrés.
 */
final class FakeProcessLauncher implements ProcessLauncher
{
    /** @var list<array{command: list<string>, cwd: string}> */
    public array $started = [];

    public ?ScriptedProcess $last = null;

    /**
     * @param  Closure(list<string>, string): ScriptedProcess  $factory
     */
    public function __construct(private readonly Closure $factory) {}

    public function start(array $command, string $workingDirectory): RunningProcess
    {
        $this->started[] = ['command' => $command, 'cwd' => $workingDirectory];

        return $this->last = ($this->factory)($command, $workingDirectory);
    }
}

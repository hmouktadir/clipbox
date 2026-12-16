<?php

use App\Process\SymfonyProcessLauncher;

/*
| Seul test qui lance un vrai processus : l'interpréteur PHP courant, sans
| réseau. Il vérifie la lecture incrémentale et l'arrêt sous Windows.
*/

function waitFor(Closure $condition, float $seconds = 10.0): bool
{
    $deadline = microtime(true) + $seconds;
    while (microtime(true) < $deadline) {
        if ($condition()) {
            return true;
        }
        usleep(50_000);
    }

    return false;
}

it('lit la sortie au fil de l’eau et renvoie le code de sortie', function () {
    $process = (new SymfonyProcessLauncher)->start(
        [PHP_BINARY, '-r', 'echo "ligne 1\n"; fwrite(STDERR, "erreur\n"); exit(3);'],
        sys_get_temp_dir(),
    );

    $out = '';
    $err = '';
    waitFor(function () use ($process, &$out, &$err) {
        $out .= $process->readOutput();
        $err .= $process->readErrorOutput();

        return ! $process->isRunning();
    });
    $out .= $process->readOutput();
    $err .= $process->readErrorOutput();

    expect($out)->toBe("ligne 1\n")
        ->and($err)->toBe("erreur\n")
        ->and($process->exitCode())->toBe(3);
});

it('arrête un processus qui tourne, avec ses enfants', function () {
    $marker = storage_path('framework/testing/child-alive-'.uniqid().'.txt');
    @mkdir(dirname($marker), 0777, true);

    // Le parent lance un enfant qui écrit dans un fichier toutes les 100 ms.
    $child = sprintf('while (true) { file_put_contents(%s, (string) microtime(true)); usleep(100000); }', var_export($marker, true));
    $parent = sprintf('$p = proc_open([%s, "-r", %s], [], $pipes); sleep(60);', var_export(PHP_BINARY, true), var_export($child, true));

    $process = (new SymfonyProcessLauncher)->start([PHP_BINARY, '-r', $parent], sys_get_temp_dir());

    expect(waitFor(fn () => is_file($marker)))->toBeTrue();

    $process->stop();
    expect($process->isRunning())->toBeFalse();

    // L'enfant ne doit plus écrire : le fichier ne change plus.
    usleep(500_000);
    $before = (string) @file_get_contents($marker);
    usleep(500_000);
    $after = (string) @file_get_contents($marker);
    @unlink($marker);

    expect($after)->toBe($before);
});

it('transmet TEMP et le profil Windows même quand $_SERVER ne les contient pas (requête web)', function () {
    expect(getenv('TEMP'))->toBeString()->not->toBe('');

    // Reproduit une requête web : $_SERVER ne contient que des clés du .env.
    $server = $_SERVER;
    $_SERVER = ['APP_ENV' => 'testing'];

    try {
        $process = (new SymfonyProcessLauncher)->start(
            [PHP_BINARY, '-r', 'echo getenv("TEMP"), "|", getenv("SYSTEMROOT");'],
            sys_get_temp_dir(),
        );
    } finally {
        $_SERVER = $server;
    }

    $out = '';
    waitFor(function () use ($process, &$out) {
        $out .= $process->readOutput();

        return ! $process->isRunning();
    });
    $out .= $process->readOutput();

    expect($out)->toBe(getenv('TEMP').'|'.getenv('SYSTEMROOT'));
});

<?php

use Illuminate\Support\Facades\DB;

it('donne à retry_after une marge au-delà du timeout de téléchargement', function () {
    expect(config('queue.connections.database.retry_after'))
        ->toBeGreaterThan(config('clipbox.limits.download_timeout_seconds'));
});

it('active WAL et busy_timeout sur une base SQLite fichier', function () {
    $path = tempnam(sys_get_temp_dir(), 'clipbox').'.sqlite';
    touch($path);

    config(['database.connections.sqlite_file' => array_merge(
        config('database.connections.sqlite'),
        ['database' => $path],
    )]);

    try {
        $connection = DB::connection('sqlite_file');

        expect(strtolower((string) $connection->selectOne('PRAGMA journal_mode')->journal_mode))->toBe('wal')
            ->and((int) $connection->selectOne('PRAGMA busy_timeout')->timeout)->toBe(5000)
            // synchronous = NORMAL (1)
            ->and((int) $connection->selectOne('PRAGMA synchronous')->synchronous)->toBe(1);
    } finally {
        DB::purge('sqlite_file');
        foreach ([$path, $path.'-wal', $path.'-shm'] as $file) {
            @unlink($file);
        }
    }
});

it('range les fichiers téléchargés hors du dossier public', function () {
    $root = realpath(config('filesystems.disks.downloads.root')) ?: config('filesystems.disks.downloads.root');

    expect(str_starts_with($root, public_path()))->toBeFalse()
        ->and(config('filesystems.disks.downloads.serve'))->toBeFalse()
        ->and(config('filesystems.disks.local.serve'))->toBeFalse();
});

it('n’ouvre CORS sur aucun chemin', function () {
    expect(config('cors.paths'))->toBe([]);
});

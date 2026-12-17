<?php

namespace App\System;

use App\Downloads\DiskSpace;
use App\Enums\DownloadStatus;
use App\Models\Download;
use App\Process\ChildEnvironment;
use App\YtDlp\BinaryLocator;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Throwable;

/**
 * État de l'installation pour la page Diagnostic. Aucun chemin interne n'est
 * renvoyé : seulement « trouvé ou non » et la version.
 */
class SystemDiagnostics
{
    /** Délai maximal pour lire la version d'un exécutable, en secondes. */
    private const VERSION_TIMEOUT = 15;

    /** Exécutable de chaque runtime JavaScript accepté par yt-dlp. */
    private const JS_RUNTIME_EXECUTABLES = ['deno' => 'deno', 'node' => 'node', 'bun' => 'bun', 'quickjs' => 'qjs'];

    public function __construct(
        private readonly Heartbeats $heartbeats,
        private readonly BinaryLocator $binaries,
        private readonly DiskSpace $disk,
    ) {}

    /**
     * État léger (sans lancer de processus), interrogé par l'accueil.
     *
     * @return array<string, mixed>
     */
    public function status(): array
    {
        return [
            'worker' => $this->heartbeats->state(Heartbeats::WORKER),
            'scheduler' => $this->heartbeats->state(Heartbeats::SCHEDULER),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function health(): array
    {
        $runtime = strtolower(trim((string) config('clipbox.binaries.js_runtime')));

        return $this->status() + [
            'yt_dlp' => $this->binary((string) config('clipbox.binaries.yt_dlp'), ['--version'], '/^(\S+)/'),
            'ffmpeg' => $this->binary((string) config('clipbox.binaries.ffmpeg'), ['-version'], '/^ffmpeg version (\S+)/i'),
            'js_runtime' => ['name' => $runtime] + $this->binary(
                (string) (config('clipbox.binaries.js_runtime_path') ?? (self::JS_RUNTIME_EXECUTABLES[$runtime] ?? $runtime)),
                ['--version'],
                '/(\d+\.\d+(?:\.\d+)?)/',
            ),
            'disk' => [
                'free_bytes' => $this->disk->freeBytes(),
                'min_free_bytes' => (int) config('clipbox.limits.min_free_disk_mb') * 1024 * 1024,
            ],
            'cleanup' => [
                'enabled' => (int) config('clipbox.retention.days') > 0,
                'retention_days' => max(0, (int) config('clipbox.retention.days')),
            ],
            'downloads' => [
                'queued' => Download::query()->where('status', DownloadStatus::Queued->value)->count(),
                'running' => Download::query()->whereIn('status', DownloadStatus::values(DownloadStatus::running()))->count(),
            ],
            'php_version' => PHP_VERSION,
        ];
    }

    /**
     * @param  list<string>  $arguments
     * @return array{found: bool, version: string|null}
     */
    private function binary(string $configured, array $arguments, string $versionPattern): array
    {
        $path = $this->binaries->find($configured);

        if ($path === null) {
            return ['found' => false, 'version' => null];
        }

        try {
            $result = Process::env(ChildEnvironment::variables())
                ->timeout(self::VERSION_TIMEOUT)
                ->run([$path, ...$arguments]);
        } catch (Throwable $e) {
            Log::warning('Lecture de version impossible.', ['binary' => basename($path), 'reason' => $e->getMessage()]);

            return ['found' => true, 'version' => null];
        }

        $firstLine = trim(strtok($result->output()."\n", "\n") ?: '');

        return [
            'found' => true,
            'version' => $result->successful() && preg_match($versionPattern, $firstLine, $m) === 1 ? $m[1] : null,
        ];
    }
}

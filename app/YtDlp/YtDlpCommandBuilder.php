<?php

namespace App\YtDlp;

use App\Youtube\YoutubeUrl;
use InvalidArgumentException;

/**
 * Construit les arguments de yt-dlp, sans rien exécuter.
 *
 * Toujours un tableau d'arguments (jamais une chaîne shell), aucune valeur
 * libre venant du client, et « -- » avant l'URL canonique.
 */
final class YtDlpCommandBuilder
{
    /** Runtimes JavaScript reconnus par « --js-runtimes ». */
    private const JS_RUNTIMES = ['deno', 'node', 'quickjs', 'bun'];

    /** Délai d'attente réseau de yt-dlp, en secondes (inférieur au timeout de l'analyse). */
    private const SOCKET_TIMEOUT = 20;

    public function __construct(
        private readonly string $jsRuntime = 'deno',
        private readonly ?string $jsRuntimePath = null,
    ) {
        if (! in_array($jsRuntime, self::JS_RUNTIMES, true)) {
            throw new InvalidArgumentException('Runtime JavaScript non pris en charge : JS_RUNTIME doit valoir deno, node, quickjs ou bun.');
        }
    }

    public static function fromConfig(): self
    {
        $path = config('clipbox.binaries.js_runtime_path');

        return new self(
            strtolower(trim((string) config('clipbox.binaries.js_runtime'))),
            is_string($path) && trim($path) !== '' ? trim($path, " \t\"'") : null,
        );
    }

    /**
     * Métadonnées d'une vidéo, sans téléchargement.
     *
     * @return list<string>
     */
    public function metadata(string $binary, YoutubeUrl $url): array
    {
        return [
            $binary,
            ...$this->commonOptions(),
            '--skip-download',
            '--dump-single-json',
            '--',
            $url->canonical(),
        ];
    }

    /**
     * @return list<string>
     */
    private function commonOptions(): array
    {
        return [
            '--ignore-config',
            '--no-playlist',
            '--encoding', 'utf-8',
            '--socket-timeout', (string) self::SOCKET_TIMEOUT,
            // Seul le runtime configuré est activé.
            '--no-js-runtimes',
            '--js-runtimes', $this->jsRuntimePath === null ? $this->jsRuntime : $this->jsRuntime.':'.$this->jsRuntimePath,
        ];
    }
}

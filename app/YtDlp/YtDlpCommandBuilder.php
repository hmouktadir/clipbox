<?php

namespace App\YtDlp;

use App\Downloads\DownloadSpec;
use App\Downloads\Progress\ProgressParser;
use App\Enums\OutputFormat;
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
     * Téléchargement dans le dossier de travail $workDir, sous le nom fixe
     * « media.<ext> ». La progression et le chemin final sont émis en JSON
     * (voir ProgressParser).
     *
     * Avec $infoJsonPath (réponse de l'analyse, écrite par ClipBox dans le
     * dossier de travail), yt-dlp part de ces informations au lieu de
     * réinterroger YouTube ; sinon, de l'URL canonique après « -- ».
     *
     * @return list<string>
     */
    public function download(string $binary, ?string $ffmpeg, DownloadSpec $spec, string $workDir, int $maxFilesizeMb, ?string $infoJsonPath = null): array
    {
        return [
            $binary,
            ...$this->commonOptions(),
            '--newline',
            '--progress',
            '--no-part',
            '--no-mtime',
            '--windows-filenames',
            ...($ffmpeg === null ? [] : ['--ffmpeg-location', $ffmpeg]),
            '--max-filesize', max(1, $maxFilesizeMb).'M',
            '--paths', $workDir,
            '--output', 'media.%(ext)s',
            '--progress-template', ProgressParser::DOWNLOAD_TEMPLATE,
            '--progress-template', ProgressParser::POSTPROCESS_TEMPLATE,
            '--print', ProgressParser::FORMAT_TEMPLATE,
            '--print', ProgressParser::FILE_TEMPLATE,
            ...$this->formatOptions($spec),
            ...$this->clipOptions($spec),
            ...($infoJsonPath === null ? ['--', $spec->url->canonical()] : ['--load-info-json', $infoJsonPath]),
        ];
    }

    /**
     * MP4 : la résolution demandée d'abord (la plus haute sans la dépasser),
     * puis H.264 + AAC à résolution égale ; toujours remis en conteneur MP4.
     * Audio : extraction par FFmpeg.
     *
     * @return list<string>
     */
    private function formatOptions(DownloadSpec $spec): array
    {
        $height = $spec->maxHeight();

        return match ($spec->format) {
            OutputFormat::Mp4 => [
                '--format', 'bv*+ba/b',
                '--format-sort', ($height === null ? 'res' : 'res:'.$height).',vcodec:h264,acodec:aac',
                '--merge-output-format', 'mp4',
                '--remux-video', 'mp4',
            ],
            OutputFormat::Mp3 => [
                '--format', 'ba/b',
                '--extract-audio',
                '--audio-format', 'mp3',
                '--audio-quality', '0',
            ],
            OutputFormat::M4a => [
                '--format', 'ba[acodec^=mp4a]/ba/b',
                '--extract-audio',
                '--audio-format', 'm4a',
            ],
        };
    }

    /**
     * @return list<string>
     */
    private function clipOptions(DownloadSpec $spec): array
    {
        if (! $spec->isClip()) {
            return [];
        }

        $section = '*'.($spec->clipStart ?? 0).'-'.($spec->clipEnd ?? 'inf');

        return [
            '--download-sections', $section,
            // Coupe à la seconde près (réencodage autour des points de coupe), y compris pour
            // l'audio : sans elle, un extrait audio commence au point de découpe le plus proche
            // du fichier source (vérifié : 0:30-1:00 donnait 40 s au lieu de 30).
            '--force-keyframes-at-cuts',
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

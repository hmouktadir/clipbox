<?php

namespace App\YtDlp;

use App\Enums\ErrorCode;
use Symfony\Component\Process\ExecutableFinder;

/**
 * Résout les exécutables configurés dans config/clipbox.php.
 *
 * Vérifier leur présence avant de lancer un processus évite de dépendre du
 * message, localisé, que renvoie Windows pour une commande introuvable.
 */
final class BinaryLocator
{
    public function __construct(private readonly ExecutableFinder $finder = new ExecutableFinder) {}

    /**
     * @throws YtDlpException YTDLP_MISSING
     */
    public function ytDlp(): string
    {
        return $this->find((string) config('clipbox.binaries.yt_dlp'))
            ?? throw new YtDlpException(ErrorCode::YtDlpMissing);
    }

    /**
     * @throws YtDlpException FFMPEG_MISSING
     */
    public function ffmpeg(): string
    {
        return $this->find((string) config('clipbox.binaries.ffmpeg'))
            ?? throw new YtDlpException(ErrorCode::FfmpegMissing);
    }

    /**
     * Chemin absolu ou nom présent dans le PATH ; null si introuvable.
     */
    public function find(string $configured): ?string
    {
        $configured = trim($configured, " \t\"'");

        if ($configured === '') {
            return null;
        }

        if (str_contains($configured, '/') || str_contains($configured, '\\')) {
            return is_file($configured) ? $configured : null;
        }

        return $this->finder->find($configured);
    }
}

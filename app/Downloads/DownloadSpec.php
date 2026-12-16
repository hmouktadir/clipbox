<?php

namespace App\Downloads;

use App\Enums\OutputFormat;
use App\Enums\VideoQuality;
use App\Models\Download;
use App\Youtube\YoutubeUrl;

/**
 * Ce qu'il faut télécharger : uniquement des valeurs validées (ID, enums, entiers).
 */
final class DownloadSpec
{
    public function __construct(
        public readonly YoutubeUrl $url,
        public readonly OutputFormat $format,
        public readonly ?VideoQuality $quality = null,
        public readonly ?int $clipStart = null,
        public readonly ?int $clipEnd = null,
    ) {}

    public static function fromModel(Download $download): self
    {
        return new self(
            YoutubeUrl::fromVideoId($download->video_id),
            $download->format,
            $download->format->supportsQuality() ? ($download->quality ?? VideoQuality::Best) : null,
            $download->clip_start,
            $download->clip_end,
        );
    }

    public function isClip(): bool
    {
        return $this->clipStart !== null || $this->clipEnd !== null;
    }

    /**
     * Hauteur maximale demandée à yt-dlp ; null = pas de limite. Un extrait vidéo
     * est plafonné à 1080p (VideoQuality::forClip), y compris lors d'une relance.
     */
    public function maxHeight(): ?int
    {
        if ($this->quality === null) {
            return null;
        }

        return ($this->isClip() ? VideoQuality::forClip($this->quality) : $this->quality)->maxHeight();
    }
}

<?php

namespace App\Enums;

enum VideoQuality: string
{
    case Best = 'best';
    case P1080 = '1080p';
    case P720 = '720p';
    case P480 = '480p';

    /**
     * Hauteur maximale en pixels ; null = pas de limite.
     */
    public function maxHeight(): ?int
    {
        return match ($this) {
            self::Best => null,
            self::P1080 => 1080,
            self::P720 => 720,
            self::P480 => 480,
        };
    }

    /**
     * Qualité appliquée à un extrait vidéo. Pour couper à la seconde près, FFmpeg
     * réencode l'image : au-delà de 1080p (4K…), cela demande trop de mémoire
     * (échec « malloc failed » observé avec 0,3 Go libres) et prend très longtemps.
     */
    public static function forClip(self $quality): self
    {
        $height = $quality->maxHeight();

        return $height === null || $height > self::P1080->maxHeight() ? self::P1080 : $quality;
    }

    public function label(): string
    {
        return match ($this) {
            self::Best => 'Meilleure',
            default => $this->value,
        };
    }
}

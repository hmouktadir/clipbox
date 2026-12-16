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

    public function label(): string
    {
        return match ($this) {
            self::Best => 'Meilleure',
            default => $this->value,
        };
    }
}

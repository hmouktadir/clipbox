<?php

namespace App\Enums;

enum OutputFormat: string
{
    case Mp4 = 'mp4';
    case Mp3 = 'mp3';
    case M4a = 'm4a';

    public function isAudio(): bool
    {
        return $this !== self::Mp4;
    }

    public function extension(): string
    {
        return $this->value;
    }

    public function mimeType(): string
    {
        return match ($this) {
            self::Mp4 => 'video/mp4',
            self::Mp3 => 'audio/mpeg',
            self::M4a => 'audio/mp4',
        };
    }

    /**
     * Seule la vidéo accepte un choix de qualité.
     */
    public function supportsQuality(): bool
    {
        return $this === self::Mp4;
    }

    public function label(): string
    {
        return match ($this) {
            self::Mp4 => 'Vidéo MP4',
            self::Mp3 => 'Audio MP3',
            self::M4a => 'Audio M4A',
        };
    }
}

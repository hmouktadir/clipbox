<?php

namespace App\Downloads;

use App\Models\Download;

/**
 * Nom proposé au navigateur pour le fichier final (le fichier sur le disque
 * garde un nom technique fixe). Compatible Windows : ni caractère interdit,
 * ni nom réservé, ni point ou espace final.
 */
final class DownloadFileName
{
    private const MAX_BASE_LENGTH = 150;

    private const RESERVED = '/^(con|prn|aux|nul|com[0-9]|lpt[0-9])(\..*)?$/i';

    public static function for(Download $download): string
    {
        $base = self::sanitize($download->title);
        if ($base === '') {
            $base = 'video-'.$download->video_id;
        }

        if ($download->isClip()) {
            $start = TimeCode::format($download->clip_start ?? 0, '-');
            $end = $download->clip_end === null ? 'fin' : TimeCode::format($download->clip_end, '-');
            $suffix = ' (extrait '.$start.' à '.$end.')';
        } else {
            $suffix = '';
        }

        $base = rtrim(mb_substr($base, 0, self::MAX_BASE_LENGTH), ' .');

        return $base.$suffix.'.'.$download->format->extension();
    }

    public static function sanitize(string $name): string
    {
        // Caractères interdits par Windows, de contrôle et de forçage de direction.
        $name = (string) preg_replace('/[<>:"\/\\\\|?*\p{Cc}\x{202A}-\x{202E}\x{2066}-\x{2069}]+/u', ' ', $name);
        $name = (string) preg_replace('/\s+/u', ' ', $name);
        $name = trim($name, " .\t");

        return preg_match(self::RESERVED, $name) === 1 ? '_'.$name : $name;
    }
}

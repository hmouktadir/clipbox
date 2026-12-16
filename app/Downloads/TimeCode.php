<?php

namespace App\Downloads;

/**
 * Conversion entre secondes et horodatage « m:ss » / « h:mm:ss ».
 */
final class TimeCode
{
    private const PATTERN = '/^(?:(\d{1,2}):)?(\d{1,2}):(\d{2})$/';

    /**
     * Accepte « mm:ss » ou « hh:mm:ss » (minutes et secondes de 0 à 59).
     */
    public static function parse(string $value): ?int
    {
        if (preg_match(self::PATTERN, trim($value), $m) !== 1) {
            return null;
        }

        $hours = $m[1] === '' ? 0 : (int) $m[1];
        $minutes = (int) $m[2];
        $seconds = (int) $m[3];

        if ($minutes > 59 || $seconds > 59) {
            return null;
        }

        return $hours * 3600 + $minutes * 60 + $seconds;
    }

    public static function format(int $seconds, string $separator = ':'): string
    {
        $seconds = max(0, $seconds);
        $hours = intdiv($seconds, 3600);
        $minutes = intdiv($seconds % 3600, 60);
        $rest = $seconds % 60;

        return $hours > 0
            ? sprintf('%d%s%02d%s%02d', $hours, $separator, $minutes, $separator, $rest)
            : sprintf('%d%s%02d', $minutes, $separator, $rest);
    }
}

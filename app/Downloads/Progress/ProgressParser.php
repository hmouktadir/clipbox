<?php

namespace App\Downloads\Progress;

/**
 * Lit les lignes produites par les gabarits de YtDlpCommandBuilder.
 *
 * Seul le JSON émis par ces gabarits est interprété : le texte affiché par
 * yt-dlp (barre de progression, messages) est ignoré.
 */
final class ProgressParser
{
    public const DOWNLOAD_PREFIX = 'CLIPBOX_PROGRESS';

    public const POSTPROCESS_PREFIX = 'CLIPBOX_POSTPROCESS';

    public const FORMAT_PREFIX = 'CLIPBOX_FORMAT';

    public const FILE_PREFIX = 'CLIPBOX_FILE';

    /** Gabarits passés à yt-dlp ; chaque ligne commence par son préfixe. */
    public const DOWNLOAD_TEMPLATE = 'download:'.self::DOWNLOAD_PREFIX.' {"progress":%(progress)j,"format_id":%(info.format_id)j}';

    public const POSTPROCESS_TEMPLATE = 'postprocess:'.self::POSTPROCESS_PREFIX.' %(progress)j';

    public const FORMAT_TEMPLATE = 'before_dl:'.self::FORMAT_PREFIX.' %(format_id)j';

    public const FILE_TEMPLATE = 'after_move:'.self::FILE_PREFIX.' %(filepath)j';

    public function parse(string $line): ?ProgressEvent
    {
        $line = trim($line);

        if (! str_starts_with($line, 'CLIPBOX_') || ! str_contains($line, ' ')) {
            return null;
        }

        [$prefix, $json] = explode(' ', $line, 2);
        $data = json_decode($json, true);

        return match ($prefix) {
            self::DOWNLOAD_PREFIX => is_array($data) ? $this->download($data) : null,
            self::POSTPROCESS_PREFIX => is_array($data) ? $this->postprocess($data) : null,
            self::FORMAT_PREFIX => is_string($data) && $data !== '' ? ProgressEvent::format($data) : null,
            self::FILE_PREFIX => is_string($data) && $data !== '' ? ProgressEvent::file($data) : null,
            default => null,
        };
    }

    /**
     * @param  array<mixed>  $data
     */
    private function download(array $data): ?ProgressEvent
    {
        $progress = $data['progress'] ?? null;
        if (! is_array($progress) || ! is_string($progress['status'] ?? null)) {
            return null;
        }

        return ProgressEvent::download(
            status: $progress['status'],
            downloadedBytes: self::int($progress['downloaded_bytes'] ?? null),
            totalBytes: self::int($progress['total_bytes'] ?? null) ?? self::int($progress['total_bytes_estimate'] ?? null),
            speed: self::number($progress['speed'] ?? null),
            eta: self::int($progress['eta'] ?? null),
            fragmentIndex: self::int($progress['fragment_index'] ?? null),
            fragmentCount: self::int($progress['fragment_count'] ?? null),
            formatId: is_string($data['format_id'] ?? null) ? $data['format_id'] : null,
        );
    }

    /**
     * @param  array<mixed>  $data
     */
    private function postprocess(array $data): ?ProgressEvent
    {
        if (! is_string($data['status'] ?? null)) {
            return null;
        }

        return ProgressEvent::postprocess(
            $data['status'],
            is_string($data['postprocessor'] ?? null) ? $data['postprocessor'] : null,
        );
    }

    private static function number(mixed $value): ?float
    {
        return (is_int($value) || is_float($value)) && is_finite((float) $value) && $value >= 0 ? (float) $value : null;
    }

    private static function int(mixed $value): ?int
    {
        $number = self::number($value);

        return $number === null || $number > PHP_INT_MAX ? null : (int) round($number);
    }
}

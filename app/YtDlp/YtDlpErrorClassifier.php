<?php

namespace App\YtDlp;

use App\Enums\ErrorCode;

/**
 * Associe la sortie d'erreur de yt-dlp à un ErrorCode montrable à l'utilisateur.
 *
 * S'il y a des lignes « ERROR: », seules celles-ci sont examinées, pour
 * qu'un simple avertissement ne masque pas la vraie cause. Les règles sont testées dans
 * l'ordre : les plus précises d'abord (« Private video » apparaît, par
 * exemple, dans le même message que « Video unavailable »).
 */
final class YtDlpErrorClassifier
{
    /** @var list<array{ErrorCode, list<string>}> motifs en minuscules */
    private const RULES = [
        [ErrorCode::FfmpegMissing, ['ffmpeg not found', 'ffprobe and ffmpeg not found', 'ffmpeg is not installed']],
        [ErrorCode::DiskFull, ['no space left on device', 'errno 28', 'not enough space on the disk', 'winerror 112']],
        [ErrorCode::FileTooLarge, ['larger than max-filesize']],
        [ErrorCode::AccessBlocked, ['not a bot', 'http error 429', 'too many requests']],
        [ErrorCode::VideoPrivate, ['private video', 'this video is private']],
        [ErrorCode::VideoRemoved, [
            'removed by the uploader',
            'video has been removed',
            'account associated with this video has been terminated',
            'no longer available because',
            'copyright claim',
            'violating youtube',
        ]],
        [ErrorCode::LiveNotSupported, [
            'live event will begin',
            'premieres in',
            'premiere will begin',
            'live stream recording is not available',
        ]],
        [ErrorCode::VideoRestricted, [
            'confirm your age',
            'age-restricted',
            'age restricted',
            'inappropriate for some users',
            'available in your country',
            'geo restrict',
            'geo-restrict',
            'members-only',
            'join this channel',
            'premium members',
            'requires payment',
        ]],
        [ErrorCode::FormatUnavailable, ['requested format is not available']],
        [ErrorCode::NetworkError, [
            'unable to download webpage',
            'unable to download api page',
            'unable to download json metadata',
            'getaddrinfo failed',
            'name resolution',
            'errno 11001',
            'connection refused',
            'connection reset',
            'connection aborted',
            'network is unreachable',
            'timed out',
            'transporterror',
            'ssl:',
            'http error 500',
            'http error 502',
            'http error 503',
            'http error 504',
        ]],
        [ErrorCode::YtDlpOutdated, [
            'unable to extract',
            'nsig extraction failed',
            'signature extraction failed',
            'failed to extract any player response',
            'no video formats found',
            'please report this issue',
            'latest version',
        ]],
        [ErrorCode::VideoUnavailable, ['video unavailable', 'video is unavailable', 'not available']],
    ];

    /**
     * Mémoire épuisée (FFmpeg/x264 surtout). Cherché dans toute la sortie, avant
     * les lignes « ERROR: » : FFmpeg l'écrit sur ses propres lignes
     * (« x264 [error]: malloc of size … failed ») et yt-dlp ne rapporte ensuite
     * qu'un code de sortie. Ces motifs n'apparaissent pas dans un simple avertissement.
     */
    private const MEMORY_PATTERNS = [
        'malloc of size',
        'cannot allocate memory',
        'out of memory',
        'memoryerror',
        'not enough memory',
    ];

    public function classify(string $errorOutput, ErrorCode $fallback): ErrorCode
    {
        $text = strtolower((string) preg_replace('/\e\[[0-9;]*m/', '', $errorOutput));

        // Apostrophe typographique éventuelle (« you’re », « isn’t »).
        $text = str_replace("\u{2019}", "'", $text);

        foreach (self::MEMORY_PATTERNS as $pattern) {
            if (str_contains($text, $pattern)) {
                return ErrorCode::OutOfMemory;
            }
        }

        preg_match_all('/^.*error:.*$/m', $text, $matches);
        $errorLines = implode("\n", $matches[0]);

        return $this->match($errorLines !== '' ? $errorLines : $text) ?? $fallback;
    }

    private function match(string $text): ?ErrorCode
    {
        foreach (self::RULES as [$code, $patterns]) {
            foreach ($patterns as $pattern) {
                if (str_contains($text, $pattern)) {
                    return $code;
                }
            }
        }

        return null;
    }
}

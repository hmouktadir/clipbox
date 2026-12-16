<?php

use App\Enums\ErrorCode;
use App\YtDlp\YtDlpErrorClassifier;

it('reconnaît les erreurs connues de yt-dlp', function (string $stderr, ErrorCode $expected) {
    expect((new YtDlpErrorClassifier)->classify($stderr, ErrorCode::AnalysisFailed))->toBe($expected);
})->with([
    'vidéo privée' => [
        "ERROR: [youtube] dQw4w9WgXcQ: Private video. Sign in if you've been granted access to this video",
        ErrorCode::VideoPrivate,
    ],
    'supprimée par l’auteur' => [
        'ERROR: [youtube] dQw4w9WgXcQ: Video unavailable. This video has been removed by the uploader',
        ErrorCode::VideoRemoved,
    ],
    'compte fermé' => [
        'ERROR: [youtube] dQw4w9WgXcQ: Video unavailable. This video is no longer available because the YouTube account associated with this video has been terminated.',
        ErrorCode::VideoRemoved,
    ],
    'droits d’auteur' => [
        'ERROR: [youtube] dQw4w9WgXcQ: Video unavailable. This video is no longer available due to a copyright claim by Someone',
        ErrorCode::VideoRemoved,
    ],
    'limite d’âge' => [
        'ERROR: [youtube] dQw4w9WgXcQ: Sign in to confirm your age. This video may be inappropriate for some users.',
        ErrorCode::VideoRestricted,
    ],
    'région' => [
        'ERROR: [youtube] dQw4w9WgXcQ: Video unavailable. The uploader has not made this video available in your country',
        ErrorCode::VideoRestricted,
    ],
    'membres' => [
        'ERROR: [youtube] dQw4w9WgXcQ: Join this channel to get access to members-only content like this video, and other exclusive perks.',
        ErrorCode::VideoRestricted,
    ],
    'direct à venir' => [
        'ERROR: [youtube] dQw4w9WgXcQ: This live event will begin in 3 hours.',
        ErrorCode::LiveNotSupported,
    ],
    'première' => [
        'ERROR: [youtube] dQw4w9WgXcQ: Premieres in 2 days',
        ErrorCode::LiveNotSupported,
    ],
    'anti-robot' => [
        "ERROR: [youtube] dQw4w9WgXcQ: Sign in to confirm you're not a bot. Use --cookies-from-browser or --cookies for the authentication.",
        ErrorCode::AccessBlocked,
    ],
    'anti-robot, apostrophe typographique' => [
        'ERROR: [youtube] dQw4w9WgXcQ: Sign in to confirm you’re not a bot.',
        ErrorCode::AccessBlocked,
    ],
    'trop de requêtes' => [
        'ERROR: [youtube] dQw4w9WgXcQ: Unable to download webpage: HTTP Error 429: Too Many Requests',
        ErrorCode::AccessBlocked,
    ],
    'DNS' => [
        'ERROR: [youtube] dQw4w9WgXcQ: Unable to download webpage: <urlopen error [Errno 11001] getaddrinfo failed> (caused by TransportError(\'<urlopen error [Errno 11001] getaddrinfo failed>\'))',
        ErrorCode::NetworkError,
    ],
    'délai réseau' => [
        'ERROR: [youtube] dQw4w9WgXcQ: Unable to download API page: The read operation timed out (caused by TransportError(\'The read operation timed out\'))',
        ErrorCode::NetworkError,
    ],
    'extraction cassée' => [
        'ERROR: [youtube] dQw4w9WgXcQ: Unable to extract yt initial data; please report this issue on  https://github.com/yt-dlp/yt-dlp/issues?q= , filling out the appropriate issue template. Confirm you are on the latest version using  yt-dlp -U',
        ErrorCode::YtDlpOutdated,
    ],
    'signature' => [
        'ERROR: [youtube] dQw4w9WgXcQ: nsig extraction failed: Some formats may be missing',
        ErrorCode::YtDlpOutdated,
    ],
    'format indisponible' => [
        'ERROR: [youtube] dQw4w9WgXcQ: Requested format is not available. Use --list-formats for a list of available formats',
        ErrorCode::FormatUnavailable,
    ],
    'disque plein (Windows)' => [
        'ERROR: unable to write data: [Errno 28] No space left on device',
        ErrorCode::DiskFull,
    ],
    'disque plein (WinError)' => [
        'ERROR: [WinError 112] There is not enough space on the disk',
        ErrorCode::DiskFull,
    ],
    'ffmpeg absent' => [
        'ERROR: Postprocessing: ffprobe and ffmpeg not found. Please install or provide the path using --ffmpeg-location',
        ErrorCode::FfmpegMissing,
    ],
    'taille maximale' => [
        '[download] File is larger than max-filesize (5000000 bytes > 1000000 bytes). Aborting.',
        ErrorCode::FileTooLarge,
    ],
    'indisponible sans précision' => [
        'ERROR: [youtube] dQw4w9WgXcQ: Video unavailable',
        ErrorCode::VideoUnavailable,
    ],
]);

it('privilégie la ligne ERROR aux avertissements', function () {
    $stderr = implode("\n", [
        'WARNING: [youtube] dQw4w9WgXcQ: Some formats may be missing; please report this issue. Confirm you are on the latest version using yt-dlp -U',
        "ERROR: [youtube] dQw4w9WgXcQ: Private video. Sign in if you've been granted access to this video",
    ]);

    expect((new YtDlpErrorClassifier)->classify($stderr, ErrorCode::AnalysisFailed))->toBe(ErrorCode::VideoPrivate);
});

it('ignore les codes de couleur ANSI', function () {
    $stderr = "\e[0;31mERROR:\e[0m [youtube] dQw4w9WgXcQ: Private video";

    expect((new YtDlpErrorClassifier)->classify($stderr, ErrorCode::AnalysisFailed))->toBe(ErrorCode::VideoPrivate);
});

it('renvoie le code de repli pour une erreur inconnue', function (string $stderr) {
    expect((new YtDlpErrorClassifier)->classify($stderr, ErrorCode::DownloadFailed))->toBe(ErrorCode::DownloadFailed);
})->with([
    'vide' => '',
    'inconnue' => 'ERROR: quelque chose d’inattendu',
    'avertissement seul ignoré si erreur présente' => "WARNING: Confirm you are on the latest version\nERROR: boom",
]);

it('reconnaît une mémoire épuisée, même hors des lignes ERROR (sortie réelle de FFmpeg/x264)', function (string $output) {
    expect((new YtDlpErrorClassifier)->classify($output, ErrorCode::DownloadFailed))->toBe(ErrorCode::OutOfMemory);
})->with([
    'x264' => ["x264 [error]: malloc of size 26453440 failed\nERROR: ffmpeg exited with code 3752568763\n"],
    'ffmpeg' => ["[vost#0:0/libx264] Cannot allocate memory\nERROR: Postprocessing: Conversion failed!"],
    'python' => ["Traceback (most recent call last):\nMemoryError\n"],
]);

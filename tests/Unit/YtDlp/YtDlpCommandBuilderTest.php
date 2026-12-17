<?php

use App\Downloads\DownloadSpec;
use App\Downloads\Progress\ProgressParser;
use App\Enums\OutputFormat;
use App\Enums\VideoQuality;
use App\Youtube\YoutubeUrl;
use App\YtDlp\YtDlpCommandBuilder;

it('construit la commande d’analyse sous forme de tableau d’arguments', function () {
    $command = (new YtDlpCommandBuilder)->metadata(
        'C:\\Outils\\yt dlp\\yt-dlp.exe',
        YoutubeUrl::parse('https://youtu.be/dQw4w9WgXcQ?list=PLx&t=3'),
    );

    expect($command)->toBe([
        'C:\\Outils\\yt dlp\\yt-dlp.exe',
        '--ignore-config',
        '--no-playlist',
        '--encoding', 'utf-8',
        '--socket-timeout', '20',
        '--no-js-runtimes',
        '--js-runtimes', 'deno',
        '--skip-download',
        '--dump-single-json',
        '--',
        'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
    ]);
});

it('place l’URL canonique en dernier, juste après « -- »', function () {
    // Un identifiant valide peut commencer par « - » : « -- » empêche de le lire comme une option.
    $command = (new YtDlpCommandBuilder)->metadata('yt-dlp', YoutubeUrl::fromVideoId('-abcdefghij'));

    expect(array_slice($command, -2))->toBe(['--', 'https://www.youtube.com/watch?v=-abcdefghij'])
        ->and(array_count_values($command)['--'])->toBe(1);
});

it('transmet le runtime JavaScript et son chemin configurés', function () {
    config([
        'clipbox.binaries.js_runtime' => ' Node ',
        'clipbox.binaries.js_runtime_path' => '"C:\\Program Files\\nodejs\\node.exe"',
    ]);

    $command = YtDlpCommandBuilder::fromConfig()->metadata('yt-dlp', YoutubeUrl::fromVideoId('dQw4w9WgXcQ'));
    $index = array_search('--js-runtimes', $command, true);

    expect($command[$index + 1])->toBe('node:C:\\Program Files\\nodejs\\node.exe')
        ->and($command[$index - 1])->toBe('--no-js-runtimes');
});

it('ignore un chemin de runtime vide', function () {
    config(['clipbox.binaries.js_runtime' => 'deno', 'clipbox.binaries.js_runtime_path' => '  ']);

    expect(YtDlpCommandBuilder::fromConfig()->metadata('yt-dlp', YoutubeUrl::fromVideoId('dQw4w9WgXcQ')))
        ->toContain('deno');
});

it('refuse un runtime JavaScript inconnu', function () {
    new YtDlpCommandBuilder('powershell');
})->throws(InvalidArgumentException::class);

function downloadCommand(DownloadSpec $spec, ?string $ffmpeg = 'C:\\ffmpeg\\ffmpeg.exe'): array
{
    return (new YtDlpCommandBuilder)->download('yt-dlp', $ffmpeg, $spec, 'C:\\clip box\\tmp\\01abc', 4096);
}

function optionValue(array $command, string $option): ?string
{
    $index = array_search($option, $command, true);

    return $index === false ? null : $command[$index + 1];
}

it('construit la commande de téléchargement avec progression JSON et chemin final', function () {
    $command = downloadCommand(new DownloadSpec(YoutubeUrl::fromVideoId('dQw4w9WgXcQ'), OutputFormat::Mp4, VideoQuality::P720));

    expect($command)->toContain('--ignore-config', '--no-playlist', '--newline', '--progress', '--no-part', '--windows-filenames')
        ->and(optionValue($command, '--ffmpeg-location'))->toBe('C:\\ffmpeg\\ffmpeg.exe')
        ->and(optionValue($command, '--max-filesize'))->toBe('4096M')
        ->and(optionValue($command, '--paths'))->toBe('C:\\clip box\\tmp\\01abc')
        ->and(optionValue($command, '--output'))->toBe('media.%(ext)s')
        ->and($command)->toContain(ProgressParser::DOWNLOAD_TEMPLATE, ProgressParser::POSTPROCESS_TEMPLATE)
        ->and($command)->toContain(ProgressParser::FORMAT_TEMPLATE, ProgressParser::FILE_TEMPLATE)
        ->and(array_slice($command, -2))->toBe(['--', 'https://www.youtube.com/watch?v=dQw4w9WgXcQ'])
        ->and(array_count_values($command)['--'])->toBe(1);
});

it('privilégie la résolution demandée puis H.264 + AAC en MP4', function (?VideoQuality $quality, string $sort) {
    $command = downloadCommand(new DownloadSpec(YoutubeUrl::fromVideoId('dQw4w9WgXcQ'), OutputFormat::Mp4, $quality));

    expect(optionValue($command, '--format'))->toBe('bv*+ba/b')
        ->and(optionValue($command, '--format-sort'))->toBe($sort)
        ->and(optionValue($command, '--merge-output-format'))->toBe('mp4')
        ->and(optionValue($command, '--remux-video'))->toBe('mp4')
        ->and($command)->not->toContain('--extract-audio');
})->with([
    'meilleure' => [VideoQuality::Best, 'res,vcodec:h264,acodec:aac'],
    'non précisée' => [null, 'res,vcodec:h264,acodec:aac'],
    '1080p' => [VideoQuality::P1080, 'res:1080,vcodec:h264,acodec:aac'],
    '720p' => [VideoQuality::P720, 'res:720,vcodec:h264,acodec:aac'],
    '480p' => [VideoQuality::P480, 'res:480,vcodec:h264,acodec:aac'],
]);

it('extrait l’audio en MP3 ou M4A', function (OutputFormat $format, string $selector) {
    $command = downloadCommand(new DownloadSpec(YoutubeUrl::fromVideoId('dQw4w9WgXcQ'), $format));

    expect(optionValue($command, '--format'))->toBe($selector)
        ->and($command)->toContain('--extract-audio')
        ->and(optionValue($command, '--audio-format'))->toBe($format->value)
        ->and($command)->not->toContain('--merge-output-format');
})->with([
    [OutputFormat::Mp3, 'ba/b'],
    [OutputFormat::M4a, 'ba[acodec^=mp4a]/ba/b'],
]);

it('découpe un extrait avec des coupes précises en vidéo', function (?int $start, ?int $end, string $section) {
    $command = downloadCommand(new DownloadSpec(YoutubeUrl::fromVideoId('dQw4w9WgXcQ'), OutputFormat::Mp4, VideoQuality::Best, $start, $end));

    expect(optionValue($command, '--download-sections'))->toBe($section)
        ->and($command)->toContain('--force-keyframes-at-cuts');
})->with([
    'début et fin' => [10, 95, '*10-95'],
    'début seul' => [3600, null, '*3600-inf'],
    'fin seule' => [null, 30, '*0-30'],
]);

it('n’ajoute rien pour une vidéo entière et pas de recadrage des images en audio', function () {
    $full = downloadCommand(new DownloadSpec(YoutubeUrl::fromVideoId('dQw4w9WgXcQ'), OutputFormat::Mp4));
    $audioClip = downloadCommand(new DownloadSpec(YoutubeUrl::fromVideoId('dQw4w9WgXcQ'), OutputFormat::Mp3, null, 5, 10));

    expect($full)->not->toContain('--download-sections')
        ->and($audioClip)->toContain('--download-sections')
        ->and($audioClip)->not->toContain('--force-keyframes-at-cuts');
});

it('omet --ffmpeg-location si aucun chemin n’est donné', function () {
    expect(downloadCommand(new DownloadSpec(YoutubeUrl::fromVideoId('dQw4w9WgXcQ'), OutputFormat::Mp3), null))
        ->not->toContain('--ffmpeg-location');
});

it('plafonne un extrait vidéo à 1080p (réencodage), y compris pour une relance', function (VideoQuality $quality, string $sort) {
    $command = downloadCommand(new DownloadSpec(YoutubeUrl::fromVideoId('dQw4w9WgXcQ'), OutputFormat::Mp4, $quality, 10, 95));

    expect(optionValue($command, '--format-sort'))->toBe($sort);
})->with([
    'meilleure' => [VideoQuality::Best, 'res:1080,vcodec:h264,acodec:aac'],
    '1080p' => [VideoQuality::P1080, 'res:1080,vcodec:h264,acodec:aac'],
    '720p' => [VideoQuality::P720, 'res:720,vcodec:h264,acodec:aac'],
]);

it('part de l’analyse gardée au lieu de l’URL quand elle est fournie', function () {
    $command = (new YtDlpCommandBuilder)->download(
        'yt-dlp',
        null,
        new DownloadSpec(YoutubeUrl::fromVideoId('dQw4w9WgXcQ'), OutputFormat::Mp3),
        'C:\\tmp\\01jf',
        4096,
        'C:\\tmp\\01jf\\info.json',
    );

    expect(array_slice($command, -2))->toBe(['--load-info-json', 'C:\\tmp\\01jf\\info.json'])
        ->and($command)->not->toContain('--')
        ->and($command)->not->toContain('https://www.youtube.com/watch?v=dQw4w9WgXcQ');
});

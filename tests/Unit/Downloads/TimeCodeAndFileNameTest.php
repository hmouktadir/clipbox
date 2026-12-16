<?php

use App\Downloads\DownloadFileName;
use App\Downloads\TimeCode;
use App\Enums\OutputFormat;
use App\Models\Download;

it('lit les horodatages mm:ss et hh:mm:ss', function (string $value, int $seconds) {
    expect(TimeCode::parse($value))->toBe($seconds);
})->with([
    ['0:00', 0],
    ['0:05', 5],
    ['01:30', 90],
    ['59:59', 3599],
    ['1:00:00', 3600],
    ['01:02:03', 3723],
    [' 2:10 ', 130],
]);

it('refuse les horodatages invalides', function (string $value) {
    expect(TimeCode::parse($value))->toBeNull();
})->with(['', '90', '1:5', '60:00', '1:60', '1:00:60', '1:60:00', 'a:bc', '-1:00', '1:00:00:00', '1:00.5']);

it('formate une durée en m:ss ou h:mm:ss', function () {
    expect(TimeCode::format(5))->toBe('0:05')
        ->and(TimeCode::format(212))->toBe('3:32')
        ->and(TimeCode::format(3723))->toBe('1:02:03')
        ->and(TimeCode::format(90, '-'))->toBe('1-30');
});

function fileNameFor(array $attributes): string
{
    return DownloadFileName::for(new Download(array_merge([
        'video_id' => 'dQw4w9WgXcQ',
        'title' => 'Titre',
        'format' => OutputFormat::Mp4,
    ], $attributes)));
}

it('propose un nom de fichier lisible et compatible Windows', function () {
    expect(fileNameFor(['title' => 'Été : <live> "best" of/2024 | part?*']))->toBe('Été live best of 2024 part.mp4')
        ->and(fileNameFor(['title' => 'Mon clip...  ', 'format' => OutputFormat::Mp3]))->toBe('Mon clip.mp3')
        ->and(fileNameFor(['title' => 'CON']))->toBe('_CON.mp4')
        ->and(fileNameFor(['title' => '???']))->toBe('video-dQw4w9WgXcQ.mp4')
        ->and(fileNameFor(['title' => "a\u{202E}b"]))->toBe('a b.mp4');
});

it('indique l’extrait dans le nom de fichier', function () {
    expect(fileNameFor(['clip_start' => 10, 'clip_end' => 95]))->toBe('Titre (extrait 0-10 à 1-35).mp4')
        ->and(fileNameFor(['clip_start' => 3600]))->toBe('Titre (extrait 1-00-00 à fin).mp4')
        ->and(fileNameFor(['clip_end' => 30, 'format' => OutputFormat::M4a]))->toBe('Titre (extrait 0-00 à 0-30).m4a');
});

it('limite la longueur du nom', function () {
    expect(mb_strlen(fileNameFor(['title' => str_repeat('é', 400)])))->toBe(154);
});

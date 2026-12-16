<?php

use App\Enums\OutputFormat;
use App\Enums\VideoQuality;
use App\Youtube\VideoMetadata;

function ytDlpFixture(array $overrides = []): array
{
    $data = json_decode((string) file_get_contents(base_path('tests/Fixtures/ytdlp/metadata.json')), true, flags: JSON_THROW_ON_ERROR);

    return array_replace($data, $overrides);
}

it('extrait les informations utiles du JSON de yt-dlp', function () {
    $metadata = VideoMetadata::fromYtDlp(ytDlpFixture());

    expect($metadata->videoId)->toBe('dQw4w9WgXcQ')
        ->and($metadata->title)->toBe('Mon clip été — 🎵 version longue')
        ->and($metadata->channel)->toBe('Chaîne d\'essai')
        ->and($metadata->durationSeconds)->toBe(212)
        ->and($metadata->thumbnailUrl)->toBe('https://i.ytimg.com/vi_webp/dQw4w9WgXcQ/maxresdefault.webp')
        ->and($metadata->maxHeight)->toBe(1080)
        ->and($metadata->hasAudio)->toBeTrue()
        ->and($metadata->isLive)->toBeFalse()
        ->and($metadata->sourceUrl())->toBe('https://www.youtube.com/watch?v=dQw4w9WgXcQ');
});

it('propose les qualités réellement disponibles', function (int $height, array $expected) {
    $formats = [
        ['format_id' => 'v', 'ext' => 'mp4', 'vcodec' => 'avc1', 'acodec' => 'none', 'height' => $height],
        ['format_id' => 'a', 'ext' => 'm4a', 'vcodec' => 'none', 'acodec' => 'mp4a.40.2'],
    ];

    $qualities = VideoMetadata::fromYtDlp(ytDlpFixture(['formats' => $formats]))->qualities();

    expect(array_map(fn (VideoQuality $q) => $q->value, $qualities))->toBe($expected);
})->with([
    '2160p' => [2160, ['best', '1080p', '720p', '480p']],
    '1080p' => [1080, ['best', '1080p', '720p', '480p']],
    '720p' => [720, ['best', '720p', '480p']],
    '480p' => [480, ['best', '480p']],
    '360p' => [360, ['best']],
]);

it('ignore les storyboards, qui ne sont pas de la vidéo', function () {
    $formats = [
        ['format_id' => 'sb0', 'ext' => 'mhtml', 'vcodec' => 'none', 'acodec' => 'none', 'height' => 1080],
        ['format_id' => 'a', 'ext' => 'm4a', 'vcodec' => 'none', 'acodec' => 'mp4a.40.2'],
    ];

    $metadata = VideoMetadata::fromYtDlp(ytDlpFixture(['formats' => $formats]));

    expect($metadata->maxHeight)->toBeNull()
        ->and($metadata->qualities())->toBe([])
        ->and($metadata->formats())->toBe([OutputFormat::Mp3, OutputFormat::M4a]);
});

it('ne propose pas l’audio quand il n’y a pas de piste audio', function () {
    $formats = [['format_id' => 'v', 'ext' => 'mp4', 'vcodec' => 'avc1', 'acodec' => 'none', 'height' => 720]];

    expect(VideoMetadata::fromYtDlp(ytDlpFixture(['formats' => $formats]))->formats())->toBe([OutputFormat::Mp4]);
});

it('ne propose aucun format sans liste de formats', function () {
    $data = ytDlpFixture();
    unset($data['formats']);

    expect(VideoMetadata::fromYtDlp($data)->formats())->toBe([]);
});

it('détecte les directs en cours, à venir ou pas encore traités', function (array $overrides, bool $live) {
    expect(VideoMetadata::fromYtDlp(ytDlpFixture($overrides))->isLive)->toBe($live);
})->with([
    'direct' => [['is_live' => true, 'live_status' => 'is_live'], true],
    'à venir' => [['is_live' => false, 'live_status' => 'is_upcoming'], true],
    'en traitement' => [['is_live' => false, 'live_status' => 'post_live'], true],
    'ancien direct' => [['is_live' => false, 'live_status' => 'was_live'], false],
    'vidéo' => [['is_live' => false, 'live_status' => 'not_live'], false],
]);

it('remplace une miniature non fiable par celle de YouTube', function (mixed $thumbnail) {
    expect(VideoMetadata::fromYtDlp(ytDlpFixture(['thumbnail' => $thumbnail]))->thumbnailUrl)
        ->toBe('https://i.ytimg.com/vi/dQw4w9WgXcQ/hqdefault.jpg');
})->with([
    'absente' => null,
    'http' => 'http://i.ytimg.com/vi/dQw4w9WgXcQ/hqdefault.jpg',
    'autre domaine' => 'https://evil.example/x.jpg',
    'suffixe trompeur' => 'https://i.ytimg.com.evil.example/x.jpg',
    'faux domaine' => 'https://evilytimg.com/x.jpg',
    'identifiants' => 'https://i.ytimg.com@evil.example/x.jpg',
    'javascript' => 'javascript:alert(1)',
    'trop longue' => 'https://i.ytimg.com/'.str_repeat('a', 300),
]);

it('se rabat sur l’auteur quand la chaîne est absente', function () {
    $data = ytDlpFixture();
    unset($data['channel']);

    expect(VideoMetadata::fromYtDlp($data)->channel)->toBe('Chaîne d\'essai (uploader)');
});

it('nettoie et tronque les textes', function () {
    $metadata = VideoMetadata::fromYtDlp(ytDlpFixture([
        'title' => "  Titre\u{202E}inversé\n".str_repeat('é', 400),
        'channel' => '   ',
        'uploader' => null,
    ]));

    expect($metadata->title)->toStartWith('Titre inversé ')
        ->and(mb_strlen($metadata->title))->toBe(255)
        ->and($metadata->channel)->toBeNull();
});

it('arrondit une durée décimale et ignore une durée invalide', function () {
    expect(VideoMetadata::fromYtDlp(ytDlpFixture(['duration' => 61.6]))->durationSeconds)->toBe(62)
        ->and(VideoMetadata::fromYtDlp(ytDlpFixture(['duration' => 'long']))->durationSeconds)->toBeNull()
        ->and(VideoMetadata::fromYtDlp(ytDlpFixture(['duration' => -5]))->durationSeconds)->toBeNull();
});

it('refuse un JSON qui ne décrit pas une vidéo exploitable', function (array $overrides) {
    VideoMetadata::fromYtDlp(ytDlpFixture($overrides));
})->with([
    'sans identifiant' => [['id' => null]],
    'identifiant invalide' => [['id' => '../../etc']],
    'playlist' => [['_type' => 'playlist']],
    'sans titre' => [['title' => null]],
    'titre vide' => [['title' => '  ']],
])->throws(UnexpectedValueException::class);

it('se reconstruit à l’identique depuis le cache', function () {
    $metadata = VideoMetadata::fromYtDlp(ytDlpFixture());

    expect(VideoMetadata::fromArray($metadata->toArray()))->toEqual($metadata);
});

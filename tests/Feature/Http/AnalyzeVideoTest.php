<?php

use App\Enums\ErrorCode;
use App\YtDlp\YtDlpClient;
use App\YtDlp\YtDlpException;
use Tests\Support\FakeYtDlpClient;

beforeEach(function () {
    $this->ytDlp = new FakeYtDlpClient;
    $this->app->instance(YtDlpClient::class, $this->ytDlp);
});

function postAnalyze(mixed $url = 'https://youtu.be/dQw4w9WgXcQ', array $headers = [])
{
    return test()->postJson('/api/v1/videos/analyze', ['url' => $url], $headers + ['X-Requested-With' => 'XMLHttpRequest']);
}

it('renvoie les métadonnées, formats et qualités de la vidéo', function () {
    postAnalyze('https://www.youtube.com/watch?v=dQw4w9WgXcQ&list=PLx')
        ->assertOk()
        ->assertExactJson(['data' => [
            'video_id' => 'dQw4w9WgXcQ',
            'source_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
            'title' => 'Ma vidéo de test',
            'channel' => 'Ma chaîne',
            'duration_seconds' => 212,
            'thumbnail_url' => 'https://i.ytimg.com/vi/dQw4w9WgXcQ/hqdefault.jpg',
            'max_height' => 1080,
            'formats' => [
                ['value' => 'mp4', 'label' => 'Vidéo MP4'],
                ['value' => 'mp3', 'label' => 'Audio MP3'],
                ['value' => 'm4a', 'label' => 'Audio M4A'],
            ],
            'qualities' => [
                ['value' => 'best', 'label' => 'Meilleure'],
                ['value' => '1080p', 'label' => '1080p'],
                ['value' => '720p', 'label' => '720p'],
                ['value' => '480p', 'label' => '480p'],
            ],
        ]]);

    expect($this->ytDlp->requested)->toBe(['dQw4w9WgXcQ']);
});

it('refuse un lien qui n’est pas une vidéo YouTube sans appeler yt-dlp', function (string $url) {
    postAnalyze($url)
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'INVALID_URL')
        ->assertJsonPath('error.details.fields.url.0', ErrorCode::InvalidUrl->message());

    expect($this->ytDlp->requested)->toBe([]);
})->with([
    'autre site' => 'https://evil.example/watch?v=dQw4w9WgXcQ',
    'http' => 'http://youtu.be/dQw4w9WgXcQ',
    'injection' => 'https://www.youtube.com/watch?v=--exec=calc',
]);

it('valide la présence et le type du lien', function (mixed $url, string $message) {
    postAnalyze($url)
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'VALIDATION_FAILED')
        ->assertJsonPath('error.message', $message)
        ->assertJsonPath('error.details.fields.url.0', $message);

    expect($this->ytDlp->requested)->toBe([]);
})->with([
    'absent' => [null, 'Collez le lien d\'une vidéo YouTube.'],
    'tableau' => [['https://youtu.be/dQw4w9WgXcQ'], 'Le lien doit être un texte.'],
    'trop long' => [str_repeat('a', 2049), 'Ce lien est trop long.'],
]);

it('met les métadonnées en cache pour la durée configurée', function () {
    config(['clipbox.limits.metadata_cache_seconds' => 600]);

    postAnalyze('https://youtu.be/dQw4w9WgXcQ')->assertOk();
    postAnalyze('https://www.youtube.com/shorts/dQw4w9WgXcQ')->assertOk();

    expect($this->ytDlp->requested)->toBe(['dQw4w9WgXcQ']);

    $this->travel(601)->seconds();
    postAnalyze()->assertOk();

    expect($this->ytDlp->requested)->toHaveCount(2);
});

it('ne met pas en cache les erreurs de yt-dlp', function () {
    $this->ytDlp->failingWith(new YtDlpException(ErrorCode::NetworkError));
    postAnalyze()->assertStatus(502)->assertJsonPath('error.code', 'NETWORK_ERROR');

    $this->ytDlp->returning([]);
    postAnalyze()->assertOk();

    expect($this->ytDlp->requested)->toHaveCount(2);
});

it('transmet les erreurs de yt-dlp avec leur message français', function (ErrorCode $code, int $status) {
    $this->ytDlp->failingWith(new YtDlpException($code));

    postAnalyze()
        ->assertStatus($status)
        ->assertJsonPath('error.code', $code->value)
        ->assertJsonPath('error.message', $code->message());
})->with([
    [ErrorCode::VideoPrivate, 422],
    [ErrorCode::VideoRemoved, 422],
    [ErrorCode::VideoRestricted, 422],
    [ErrorCode::AccessBlocked, 502],
    [ErrorCode::YtDlpOutdated, 502],
    [ErrorCode::Timeout, 502],
    [ErrorCode::YtDlpMissing, 503],
]);

it('refuse les diffusions en direct, sans les garder en cache', function () {
    $this->ytDlp->returning(['is_live' => true]);

    postAnalyze()->assertStatus(422)->assertJsonPath('error.code', 'LIVE_NOT_SUPPORTED');
    postAnalyze()->assertStatus(422);

    expect($this->ytDlp->requested)->toHaveCount(2);
});

it('refuse une vidéo plus longue que la durée maximale', function () {
    config(['clipbox.limits.max_duration_seconds' => 200]);

    postAnalyze()
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'DURATION_EXCEEDED')
        ->assertJsonPath('error.details', ['duration_seconds' => 212, 'max_duration_seconds' => 200]);
});

it('applique la durée maximale aussi aux données en cache', function () {
    postAnalyze()->assertOk();

    config(['clipbox.limits.max_duration_seconds' => 100]);

    postAnalyze()->assertStatus(422)->assertJsonPath('error.code', 'DURATION_EXCEEDED');
    expect($this->ytDlp->requested)->toHaveCount(1);
});

it('refuse une vidéo sans aucun format téléchargeable', function () {
    $this->ytDlp->returning(['max_height' => null, 'has_audio' => false]);

    postAnalyze()->assertStatus(422)->assertJsonPath('error.code', 'FORMAT_UNAVAILABLE');
});

it('propose seulement l’audio quand il n’y a pas de vidéo', function () {
    $this->ytDlp->returning(['max_height' => null]);

    postAnalyze()
        ->assertOk()
        ->assertJsonPath('data.formats.*.value', ['mp3', 'm4a'])
        ->assertJsonPath('data.qualities', []);
});

it('exige l’en-tête X-Requested-With', function () {
    $this->postJson('/api/v1/videos/analyze', ['url' => 'https://youtu.be/dQw4w9WgXcQ'])
        ->assertForbidden();

    expect($this->ytDlp->requested)->toBe([]);
});

it('limite le nombre d’analyses par minute', function () {
    config(['clipbox.rate_limits.analyze' => 2]);

    postAnalyze()->assertOk();
    postAnalyze()->assertOk();
    postAnalyze()
        ->assertStatus(429)
        ->assertJsonPath('error.code', 'RATE_LIMITED');
});

it('n’accepte que POST', function () {
    $this->getJson('/api/v1/videos/analyze')
        ->assertStatus(405)
        ->assertJsonPath('error.code', 'METHOD_NOT_ALLOWED');
});

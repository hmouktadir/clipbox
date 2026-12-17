<?php

use App\Enums\ErrorCode;
use App\Youtube\YoutubeUrl;
use App\YtDlp\InfoJsonCache;
use App\YtDlp\ProcessYtDlpClient;
use App\YtDlp\YtDlpException;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Process\FakeProcessResult;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Symfony\Component\Process\Exception\ProcessTimedOutException as SymfonyTimeout;
use Symfony\Component\Process\Process as SymfonyProcess;

beforeEach(function () {
    // Exécutable factice : il doit seulement exister, Process est simulé.
    $this->binary = storage_path('framework/testing/yt dlp é/yt-dlp.exe');
    @mkdir(dirname($this->binary), 0777, true);
    touch($this->binary);
    config(['clipbox.binaries.yt_dlp' => $this->binary]);

    $this->url = YoutubeUrl::parse('https://youtu.be/dQw4w9WgXcQ');
});

afterEach(function () {
    @unlink($this->binary);
    @rmdir(dirname($this->binary));
});

function processClient(): ProcessYtDlpClient
{
    return app(ProcessYtDlpClient::class);
}

function fixtureJson(): string
{
    return (string) file_get_contents(base_path('tests/Fixtures/ytdlp/metadata.json'));
}

function expectYtDlpError(Closure $call, ErrorCode $expected): void
{
    try {
        $call();
        test()->fail('Une YtDlpException était attendue.');
    } catch (YtDlpException $e) {
        expect($e->errorCode)->toBe($expected)
            ->and($e->getMessage())->toBe($expected->message());
    }
}

it('lance yt-dlp avec la commande d’analyse et le timeout configuré', function () {
    config(['clipbox.limits.analyze_timeout_seconds' => 45]);
    Process::fake(['*' => Process::result(output: fixtureJson())]);

    $metadata = processClient()->fetchMetadata($this->url);

    expect($metadata->title)->toBe('Mon clip été — 🎵 version longue');

    Process::assertRanTimes(function (PendingProcess $process) {
        return is_array($process->command)
            && $process->command[0] === $this->binary
            && in_array('--dump-single-json', $process->command, true)
            && array_slice($process->command, -2) === ['--', 'https://www.youtube.com/watch?v=dQw4w9WgXcQ']
            && $process->timeout === 45
            && ($process->environment['TEMP'] ?? null) === getenv('TEMP');
    }, 1);
});

it('classe l’erreur de yt-dlp et la journalise côté serveur', function () {
    Log::spy();
    Process::fake(['*' => Process::result(
        errorOutput: "ERROR: [youtube] dQw4w9WgXcQ: Private video. Sign in if you've been granted access to this video",
        exitCode: 1,
    )]);

    expectYtDlpError(fn () => processClient()->fetchMetadata($this->url), ErrorCode::VideoPrivate);

    Log::shouldHaveReceived('warning')->withArgs(
        fn (string $message, array $context) => $context['error_code'] === 'VIDEO_PRIVATE'
            && str_contains($context['stderr'], 'Private video'),
    )->once();
});

it('renvoie ANALYSIS_FAILED pour une erreur inconnue', function () {
    Process::fake(['*' => Process::result(errorOutput: 'ERROR: inattendu', exitCode: 1)]);

    expectYtDlpError(fn () => processClient()->fetchMetadata($this->url), ErrorCode::AnalysisFailed);
});

it('renvoie TIMEOUT quand l’analyse dépasse le délai', function () {
    Process::fake(['*' => function () {
        throw new ProcessTimedOutException(
            new SymfonyTimeout(new SymfonyProcess(['yt-dlp']), SymfonyTimeout::TYPE_GENERAL),
            new FakeProcessResult(exitCode: 1),
        );
    }]);

    expectYtDlpError(fn () => processClient()->fetchMetadata($this->url), ErrorCode::Timeout);
});

it('renvoie ANALYSIS_FAILED si la sortie est inexploitable', function (string $output) {
    Process::fake(['*' => Process::result(output: $output)]);

    expectYtDlpError(fn () => processClient()->fetchMetadata($this->url), ErrorCode::AnalysisFailed);
})->with([
    'vide' => '',
    'pas du JSON' => 'Traceback (most recent call last):',
    'pas un objet' => '"texte"',
    'vidéo sans titre' => '{"id": "dQw4w9WgXcQ", "_type": "video"}',
]);

it('refuse une réponse qui concerne une autre vidéo', function () {
    $json = str_replace('"id": "dQw4w9WgXcQ"', '"id": "AAAAAAAAAAA"', fixtureJson());
    Process::fake(['*' => Process::result(output: $json)]);

    expectYtDlpError(fn () => processClient()->fetchMetadata($this->url), ErrorCode::AnalysisFailed);
});

it('renvoie YTDLP_MISSING sans lancer de processus si l’exécutable est introuvable', function (string $configured) {
    config(['clipbox.binaries.yt_dlp' => $configured]);
    Process::fake();

    expectYtDlpError(fn () => processClient()->fetchMetadata($this->url), ErrorCode::YtDlpMissing);

    Process::assertNothingRan();
})->with([
    'chemin absent' => 'C:\\nexiste\\pas\\yt-dlp.exe',
    'nom absent du PATH' => 'yt-dlp-introuvable-clipbox',
    'vide' => '',
]);

it('garde la réponse brute pour le téléchargement, sauf pour un direct', function (bool $live, bool $kept) {
    $json = json_encode(array_merge(json_decode(fixtureJson(), true), ['is_live' => $live]));
    Process::fake(['*' => Process::result(output: $json)]);

    processClient()->fetchMetadata($this->url);

    $stored = app(InfoJsonCache::class)->get('dQw4w9WgXcQ');

    expect($stored === null ? null : rtrim($stored))->toBe($kept ? $json : null);
})->with([
    'vidéo' => [false, true],
    'direct' => [true, false],
]);

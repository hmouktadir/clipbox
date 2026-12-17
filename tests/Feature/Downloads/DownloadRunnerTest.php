<?php

use App\Downloads\DiskSpace;
use App\Downloads\DownloadRunner;
use App\Downloads\DownloadWorkspace;
use App\Enums\DownloadStatus;
use App\Enums\ErrorCode;
use App\Enums\OutputFormat;
use App\Jobs\ProcessDownload;
use App\Models\Download;
use App\Process\ProcessLauncher;
use App\System\Heartbeats;
use App\YtDlp\InfoJsonCache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FakeProcessLauncher;
use Tests\Support\ScriptedProcess;

beforeEach(function () {
    Storage::fake('downloads');

    $root = storage_path('framework/testing/clipbox');
    File::deleteDirectory($root);
    File::ensureDirectoryExists($root.'/bin');
    touch($root.'/bin/yt-dlp.exe');
    touch($root.'/bin/ffmpeg.exe');

    config([
        'clipbox.binaries.yt_dlp' => $root.'/bin/yt-dlp.exe',
        'clipbox.binaries.ffmpeg' => $root.'/bin/ffmpeg.exe',
        'clipbox.storage.temp_path' => $root.'/tmp',
        'clipbox.worker.poll_interval' => 0,
        'clipbox.worker.cancel_check_interval' => 0,
        'clipbox.progress_write_interval' => 0,
        'clipbox.retention.days' => 7,
    ]);

    $this->download = Download::factory()->create(['title' => 'Mon clip', 'format' => OutputFormat::Mp4]);
});

afterEach(function () {
    File::deleteDirectory(storage_path('framework/testing/clipbox'));
});

/**
 * @param  Closure(string): list<array{out?: string, err?: string, do?: Closure}>  $steps  reçoit le dossier de travail
 */
function fakeYtDlp(Closure $steps, int $exitCode = 0): FakeProcessLauncher
{
    $launcher = new FakeProcessLauncher(fn (array $command, string $cwd) => new ScriptedProcess($steps($cwd), $exitCode));
    app()->instance(ProcessLauncher::class, $launcher);

    return $launcher;
}

function progressLine(string $status, int $downloaded, int $total, string $format): string
{
    return 'CLIPBOX_PROGRESS '.json_encode([
        'progress' => ['status' => $status, 'downloaded_bytes' => $downloaded, 'total_bytes' => $total, 'speed' => 1000.0, 'eta' => 3],
        'format_id' => $format,
    ])."\n";
}

function producedFile(string $cwd, string $name = 'media.mp4', string $content = 'video'): array
{
    return [
        'do' => fn () => file_put_contents($cwd.DIRECTORY_SEPARATOR.$name, $content),
        'out' => 'CLIPBOX_FILE '.json_encode($cwd.DIRECTORY_SEPARATOR.$name)."\n",
    ];
}

function runDownload(Download $download): Download
{
    app(DownloadRunner::class)->run($download);

    return $download->fresh();
}

it('télécharge, suit la progression et range le fichier final', function () {
    $download = $this->download;
    $seen = [];

    $launcher = fakeYtDlp(function (string $cwd) use ($download, &$seen) {
        return [
            ['out' => 'CLIPBOX_FORMAT "135+140"'."\n".progressLine('downloading', 500, 1000, '135')],
            ['do' => function () use ($download, &$seen) {
                $seen['progress'] = $download->fresh()->progress;
                $seen['status_while_downloading'] = $download->fresh()->status;
            }, 'out' => progressLine('finished', 1000, 1000, '135').progressLine('finished', 400, 400, '140')],
            ['err' => 'CLIPBOX_POSTPROCESS {"status": "started", "postprocessor": "Merger"}'."\n"],
            ['do' => function () use ($download, &$seen) {
                $seen['status_while_merging'] = $download->fresh()->status;
            }],
            producedFile($cwd),
        ];
    });

    $fresh = runDownload($download);

    expect($seen)->toBe([
        'progress' => 25.0,
        'status_while_downloading' => DownloadStatus::Downloading,
        'status_while_merging' => DownloadStatus::Processing,
    ]);

    expect($fresh->status)->toBe(DownloadStatus::Completed)
        ->and($fresh->progress)->toBe(100.0)
        ->and($fresh->speed)->toBeNull()
        ->and($fresh->file_path)->toBe(strtolower($download->id).'/media.mp4')
        ->and($fresh->file_name)->toBe('Mon clip.mp4')
        ->and($fresh->file_size)->toBe(5)
        ->and($fresh->started_at)->not->toBeNull()
        ->and($fresh->completed_at)->not->toBeNull()
        ->and($fresh->expires_at->diffInDays(now()->addDays(7)))->toBeLessThan(1);

    Storage::disk('downloads')->assertExists($fresh->file_path);
    expect(Storage::disk('downloads')->get($fresh->file_path))->toBe('video');

    $workDir = app(DownloadWorkspace::class)->path($download->id);
    expect($launcher->started[0]['cwd'])->toBe($workDir)
        ->and($launcher->started[0]['command'][0])->toBe(config('clipbox.binaries.yt_dlp'))
        ->and(array_slice($launcher->started[0]['command'], -2))->toBe(['--', $download->source_url])
        ->and(is_dir($workDir))->toBeFalse();
});

it('ne fixe pas d’expiration si le nettoyage est désactivé', function () {
    config(['clipbox.retention.days' => 0]);
    fakeYtDlp(fn (string $cwd) => [producedFile($cwd)]);

    expect(runDownload($this->download)->expires_at)->toBeNull();
});

it('lit une ligne coupée entre deux lectures', function () {
    fakeYtDlp(function (string $cwd) {
        $line = 'CLIPBOX_FILE '.json_encode($cwd.DIRECTORY_SEPARATOR.'media.mp4');

        return [
            ['do' => fn () => file_put_contents($cwd.DIRECTORY_SEPARATOR.'media.mp4', 'v'), 'out' => substr($line, 0, 20)],
            ['out' => substr($line, 20)],
        ];
    });

    expect(runDownload($this->download)->status)->toBe(DownloadStatus::Completed);
});

it('classe l’erreur de yt-dlp quand il échoue', function () {
    fakeYtDlp(fn () => [
        ['err' => "ERROR: [youtube] dQw4w9WgXcQ: Private video. Sign in if you've been granted access to this video\n"],
    ], exitCode: 1);

    $fresh = runDownload($this->download);

    expect($fresh->status)->toBe(DownloadStatus::Failed)
        ->and($fresh->error_code)->toBe(ErrorCode::VideoPrivate)
        ->and($fresh->error_message)->toBe(ErrorCode::VideoPrivate->message());
});

it('signale un fichier trop gros quand yt-dlp abandonne sans fichier', function () {
    fakeYtDlp(fn () => [
        ['out' => "[download] File is larger than max-filesize (5000 bytes > 1000 bytes). Aborting.\n"],
    ]);

    expect(runDownload($this->download)->error_code)->toBe(ErrorCode::FileTooLarge);
});

it('échoue proprement si aucun fichier n’est produit', function () {
    fakeYtDlp(fn () => [['out' => "rien\n"]]);

    expect(runDownload($this->download)->error_code)->toBe(ErrorCode::DownloadFailed);
});

it('refuse un fichier final situé hors du dossier de travail', function () {
    $outside = storage_path('framework/testing/clipbox/ailleurs.mp4');
    file_put_contents($outside, 'x');

    fakeYtDlp(fn () => [['out' => 'CLIPBOX_FILE '.json_encode($outside)."\n"]]);

    expect(runDownload($this->download)->error_code)->toBe(ErrorCode::DownloadFailed)
        ->and(file_exists($outside))->toBeTrue();
});

it('refuse un fichier dont l’extension ne correspond pas au format', function () {
    fakeYtDlp(fn (string $cwd) => [producedFile($cwd, 'media.webm')]);

    expect(runDownload($this->download)->error_code)->toBe(ErrorCode::DownloadFailed);
});

it('arrête yt-dlp quand le délai maximal est dépassé', function () {
    config(['clipbox.limits.download_timeout_seconds' => 0]);
    $launcher = fakeYtDlp(fn () => array_fill(0, 5, ['out' => "…\n"]));

    $fresh = runDownload($this->download);

    expect($fresh->error_code)->toBe(ErrorCode::Timeout)
        ->and($launcher->last->stopped)->toBeTrue();
});

it('annule pendant le téléchargement : processus arrêté, dossier supprimé', function () {
    $download = $this->download;
    $workDir = null;

    $launcher = fakeYtDlp(function (string $cwd) use ($download, &$workDir) {
        $workDir = $cwd;

        return [
            ['do' => fn () => file_put_contents($cwd.DIRECTORY_SEPARATOR.'media.mp4.part', 'partiel'), 'out' => progressLine('downloading', 10, 100, '18')],
            ['do' => fn () => Download::query()->whereKey($download->id)->update(['cancel_requested_at' => now()])],
            ['out' => progressLine('downloading', 50, 100, '18')],
            producedFile($cwd),
        ];
    });

    $fresh = runDownload($download);

    expect($fresh->status)->toBe(DownloadStatus::Cancelled)
        ->and($fresh->file_path)->toBeNull()
        ->and($launcher->last->stopped)->toBeTrue()
        ->and(is_dir($workDir))->toBeFalse();

    expect(Storage::disk('downloads')->allFiles())->toBe([]);
});

it('s’arrête sans rien écrire si le téléchargement a été marqué interrompu entre-temps', function () {
    $download = $this->download;

    $launcher = fakeYtDlp(fn () => [
        ['do' => fn () => Download::find($download->id)->markFailed(ErrorCode::Interrupted)],
        ['out' => "…\n"],
    ]);

    $fresh = runDownload($download);

    expect($fresh->status)->toBe(DownloadStatus::Failed)
        ->and($fresh->error_code)->toBe(ErrorCode::Interrupted)
        ->and($launcher->last->stopped)->toBeTrue();
});

it('ne lance rien pour un téléchargement déjà annulé', function () {
    $this->download->transitionTo(DownloadStatus::Cancelled);
    $launcher = fakeYtDlp(fn () => []);

    expect(runDownload($this->download)->status)->toBe(DownloadStatus::Cancelled)
        ->and($launcher->started)->toBe([]);
});

it('échoue sans lancer de processus si un exécutable manque', function (string $binary, ErrorCode $code) {
    config(["clipbox.binaries.$binary" => 'C:\\nexiste\\pas.exe']);
    $launcher = fakeYtDlp(fn () => []);

    expect(runDownload($this->download)->error_code)->toBe($code)
        ->and($launcher->started)->toBe([]);
})->with([
    ['yt_dlp', ErrorCode::YtDlpMissing],
    ['ffmpeg', ErrorCode::FfmpegMissing],
]);

it('échoue si le disque est presque plein', function () {
    $this->app->instance(DiskSpace::class, new class extends DiskSpace
    {
        public function freeBytes(): ?int
        {
            return 1024;
        }
    });
    $launcher = fakeYtDlp(fn () => []);

    expect(runDownload($this->download)->error_code)->toBe(ErrorCode::DiskFull)
        ->and($launcher->started)->toBe([]);
});

it('marque en échec INTERNAL_ERROR et nettoie sur une erreur inattendue', function () {
    $launcher = new FakeProcessLauncher(fn () => throw new RuntimeException('boom'));
    app()->instance(ProcessLauncher::class, $launcher);

    expect(fn () => app(DownloadRunner::class)->run($this->download))->toThrow(RuntimeException::class);

    expect($this->download->fresh()->error_code)->toBe(ErrorCode::InternalError)
        ->and(is_dir(app(DownloadWorkspace::class)->path($this->download->id)))->toBeFalse();
});

it('exécute le téléchargement via le job de la file « downloads »', function () {
    fakeYtDlp(fn (string $cwd) => [producedFile($cwd)]);

    $job = new ProcessDownload($this->download);
    expect($job->queue)->toBe('downloads')
        ->and($job->tries)->toBe(1);

    $job->handle(app(DownloadRunner::class));

    expect($this->download->fresh()->status)->toBe(DownloadStatus::Completed);
});

it('marque le téléchargement interrompu si le job échoue hors du runner', function () {
    $this->download->transitionTo(DownloadStatus::Downloading);

    (new ProcessDownload($this->download))->failed(new RuntimeException('worker arrêté'));

    expect($this->download->fresh()->error_code)->toBe(ErrorCode::Interrupted);
});

it('signale que le worker est vivant pendant un téléchargement', function () {
    fakeYtDlp(fn (string $cwd) => [producedFile($cwd)]);

    runDownload($this->download);

    expect(app(Heartbeats::class)->isAlive(Heartbeats::WORKER))->toBeTrue();
});

function analysisJson(string $videoId): string
{
    return json_encode(['id' => $videoId, 'title' => 'Mon clip', 'formats' => []], JSON_THROW_ON_ERROR);
}

describe('réutilisation de l’analyse', function () {
    it('donne à yt-dlp l’analyse gardée en cache au lieu de l’URL', function () {
        $json = analysisJson($this->download->video_id);
        app(InfoJsonCache::class)->put($this->download->video_id, $json);
        $written = null;

        $launcher = fakeYtDlp(function (string $cwd) use (&$written) {
            return [
                ['do' => function () use ($cwd, &$written) {
                    $written = file_get_contents($cwd.DIRECTORY_SEPARATOR.'info.json');
                }],
                producedFile($cwd),
            ];
        });

        $fresh = runDownload($this->download);
        $command = $launcher->started[0]['command'];

        expect($fresh->status)->toBe(DownloadStatus::Completed)
            ->and(array_slice($command, -2))->toBe(['--load-info-json', $launcher->started[0]['cwd'].DIRECTORY_SEPARATOR.'info.json'])
            ->and($command)->not->toContain('--')
            ->and($written)->toBe($json);
    });

    it('repart de l’URL sans analyse gardée, ou si elle concerne une autre vidéo', function (?string $cached) {
        if ($cached !== null) {
            app(InfoJsonCache::class)->put($this->download->video_id, $cached);
        }
        $launcher = fakeYtDlp(fn (string $cwd) => [producedFile($cwd)]);

        runDownload($this->download);

        expect(array_slice($launcher->started[0]['command'], -2))
            ->toBe(['--', 'https://www.youtube.com/watch?v='.$this->download->video_id]);
    })->with([
        'rien en cache' => [null],
        'autre vidéo' => [json_encode(['id' => 'autreVideo1', 'formats' => []])],
        'pas du JSON' => ['{ coupé'],
    ]);

    it('oublie l’analyse gardée après un échec, pour que la relance réinterroge YouTube', function () {
        $cache = app(InfoJsonCache::class);
        $cache->put($this->download->video_id, analysisJson($this->download->video_id));
        fakeYtDlp(fn () => [['err' => "ERROR: unable to download video data: HTTP Error 403: Forbidden\n"]], exitCode: 1);

        $fresh = runDownload($this->download);

        expect($fresh->status)->toBe(DownloadStatus::Failed)
            ->and($cache->get($this->download->video_id))->toBeNull();
    });
});

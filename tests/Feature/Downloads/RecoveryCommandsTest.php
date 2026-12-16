<?php

use App\Enums\DownloadStatus;
use App\Enums\ErrorCode;
use App\Jobs\ProcessDownload;
use App\Models\Download;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    config(['clipbox.storage.temp_path' => storage_path('framework/testing/clipbox-recover')]);
    File::deleteDirectory(config('clipbox.storage.temp_path'));
});

afterEach(function () {
    File::deleteDirectory(config('clipbox.storage.temp_path'));
});

function insertJob(string $queue, string $payload, ?int $reservedAt = null): void
{
    DB::table('jobs')->insert([
        'queue' => $queue,
        'payload' => $payload,
        'attempts' => $reservedAt === null ? 0 : 1,
        'reserved_at' => $reservedAt,
        'available_at' => now()->timestamp,
        'created_at' => now()->timestamp,
    ]);
}

it('remet la file en état au démarrage', function () {
    Queue::fake();

    $downloading = Download::factory()->status(DownloadStatus::Downloading)->create();
    $processing = Download::factory()->status(DownloadStatus::Processing)->create();
    $queuedWithJob = Download::factory()->create();
    $queuedOrphan = Download::factory()->create();
    $completed = Download::factory()->completed()->create();

    insertJob('downloads', '{"data":"'.$downloading->id.'"}', reservedAt: now()->timestamp);
    insertJob('downloads', '{"data":"'.$queuedWithJob->id.'"}');
    insertJob('default', '{"autre":true}', reservedAt: now()->timestamp);

    File::ensureDirectoryExists(config('clipbox.storage.temp_path').'/'.strtolower($downloading->id));
    file_put_contents(config('clipbox.storage.temp_path').'/'.strtolower($downloading->id).'/media.mp4.part', 'x');

    $this->artisan('clipbox:recover')
        ->expectsOutputToContain('2 interrompu(s) marqué(s) en échec, 1 job(s) réservé(s) supprimé(s), 1 remis en file, 1 dossier(s) temporaire(s) supprimé(s)')
        ->assertSuccessful();

    foreach ([$downloading, $processing] as $download) {
        expect($download->fresh()->status)->toBe(DownloadStatus::Failed)
            ->and($download->fresh()->error_code)->toBe(ErrorCode::Interrupted)
            ->and($download->fresh()->status->isRetryable())->toBeTrue();
    }

    expect($completed->fresh()->status)->toBe(DownloadStatus::Completed)
        ->and(DB::table('jobs')->where('queue', 'downloads')->count())->toBe(1)
        ->and(DB::table('jobs')->where('queue', 'default')->count())->toBe(1)
        ->and(File::directories(config('clipbox.storage.temp_path')))->toBe([]);

    Queue::assertPushed(ProcessDownload::class, 1);
    Queue::assertPushed(ProcessDownload::class, fn (ProcessDownload $job) => $job->download->is($queuedOrphan));
});

it('fonctionne sans dossier temporaire ni téléchargement', function () {
    $this->artisan('clipbox:recover')->assertSuccessful();
});

it('marque interrompus les téléchargements en cours sans signe de vie', function () {
    config(['clipbox.worker.stale_after_seconds' => 120]);

    $stale = Download::factory()->status(DownloadStatus::Downloading)->create();
    $alive = Download::factory()->status(DownloadStatus::Processing)->create();
    $queued = Download::factory()->create();
    Download::query()->whereKey([$stale->id, $queued->id])->update(['updated_at' => now()->subMinutes(5)]);

    $this->artisan('clipbox:fail-stale')->expectsOutputToContain('1 téléchargement(s) interrompu(s)')->assertSuccessful();

    expect($stale->fresh()->error_code)->toBe(ErrorCode::Interrupted)
        ->and($alive->fresh()->status)->toBe(DownloadStatus::Processing)
        ->and($queued->fresh()->status)->toBe(DownloadStatus::Queued);
});

it('planifie la détection chaque minute', function () {
    $this->artisan('schedule:list')->expectsOutputToContain('clipbox:fail-stale')->assertSuccessful();
});

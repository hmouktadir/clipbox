<?php

use App\Enums\DownloadStatus;
use App\Enums\OutputFormat;
use App\Exceptions\InvalidStatusTransition;
use App\Models\Download;
use Illuminate\Support\Str;

it('utilise un ULID comme identifiant et caste les enums', function () {
    $download = Download::factory()->create();

    expect(Str::isUlid($download->id))->toBeTrue()
        ->and($download->status)->toBe(DownloadStatus::Queued)
        ->and($download->format)->toBe(OutputFormat::Mp4);
});

it('effectue une transition valide et enregistre les attributs associés', function () {
    $download = Download::factory()->create();

    $download->transitionTo(DownloadStatus::Downloading, ['started_at' => now(), 'progress' => 0.0]);

    $fresh = $download->fresh();
    expect($fresh->status)->toBe(DownloadStatus::Downloading)
        ->and($fresh->started_at)->not->toBeNull()
        ->and($download->isDirty())->toBeFalse();
});

it('refuse une transition invalide sans rien écrire', function () {
    $download = Download::factory()->create();

    expect(fn () => $download->transitionTo(DownloadStatus::Completed))
        ->toThrow(InvalidStatusTransition::class);

    expect($download->fresh()->status)->toBe(DownloadStatus::Queued);
});

it('refuse une transition si le statut a changé entre-temps en base', function () {
    $download = Download::factory()->create();
    $stale = Download::find($download->id);

    // Une autre requête annule le téléchargement…
    $download->transitionTo(DownloadStatus::Cancelled);

    // …le worker, qui a une copie périmée, ne doit pas l'écraser.
    expect(fn () => $stale->transitionTo(DownloadStatus::Downloading))
        ->toThrow(InvalidStatusTransition::class);

    expect($download->fresh()->status)->toBe(DownloadStatus::Cancelled)
        ->and($stale->status)->toBe(DownloadStatus::Cancelled);
});

it('bloque aussi une transition invalide faite par save()', function () {
    $download = Download::factory()->completed()->create();
    $download->status = DownloadStatus::Downloading;

    expect(fn () => $download->save())->toThrow(InvalidStatusTransition::class);
});

it('ne sérialise jamais le chemin interne du fichier', function () {
    $download = Download::factory()->completed()->create();

    expect($download->toArray())->not->toHaveKey('file_path');
});

it('filtre les téléchargements actifs', function () {
    Download::factory()->create();
    Download::factory()->status(DownloadStatus::Downloading)->create();
    Download::factory()->completed()->create();
    Download::factory()->status(DownloadStatus::Failed)->create();

    expect(Download::query()->active()->count())->toBe(2);
});

it('détecte un extrait et une demande d’annulation', function () {
    $download = Download::factory()->make(['clip_start' => 10, 'clip_end' => null]);

    expect($download->isClip())->toBeTrue()
        ->and($download->isCancelRequested())->toBeFalse();
});

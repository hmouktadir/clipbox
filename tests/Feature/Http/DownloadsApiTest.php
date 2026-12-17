<?php

use App\Downloads\DiskSpace;
use App\Enums\DownloadStatus;
use App\Enums\ErrorCode;
use App\Enums\OutputFormat;
use App\Enums\VideoQuality;
use App\Jobs\ProcessDownload;
use App\Models\Download;
use App\YtDlp\YtDlpClient;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FakeYtDlpClient;

beforeEach(function () {
    Queue::fake();
    Storage::fake('downloads');

    $this->ytDlp = new FakeYtDlpClient;
    $this->app->instance(YtDlpClient::class, $this->ytDlp);
});

function apiHeaders(): array
{
    return ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'];
}

function createDownload(array $body = [])
{
    return test()->postJson('/api/v1/downloads', array_merge([
        'url' => 'https://youtu.be/dQw4w9WgXcQ',
        'format' => 'mp4',
        'quality' => '720p',
    ], $body), apiHeaders());
}

// --- Création -------------------------------------------------------------------

it('crée un téléchargement en file (202) et le confie au worker', function () {
    $response = createDownload()
        ->assertStatus(202)
        ->assertJsonPath('data.status', 'queued')
        ->assertJsonPath('data.status_label', 'En attente')
        ->assertJsonPath('data.video_id', 'dQw4w9WgXcQ')
        ->assertJsonPath('data.title', 'Ma vidéo de test')
        ->assertJsonPath('data.format', 'mp4')
        ->assertJsonPath('data.quality', '720p')
        ->assertJsonPath('data.can_cancel', true)
        ->assertJsonPath('data.download_url', null);

    expect($response->json('data'))->not->toHaveKey('file_path');

    $download = Download::findOrFail($response->json('data.id'));
    expect($download->source_url)->toBe('https://www.youtube.com/watch?v=dQw4w9WgXcQ');

    Queue::assertPushedOn('downloads', ProcessDownload::class, fn (ProcessDownload $job) => $job->download->is($download));
});

it('prend « meilleure » par défaut en MP4 et ignore la qualité en audio', function () {
    createDownload(['quality' => null])->assertStatus(202)->assertJsonPath('data.quality', 'best');
    createDownload(['format' => 'mp3', 'quality' => '1080p'])->assertStatus(202)->assertJsonPath('data.quality', null);
});

it('enregistre un extrait valide', function () {
    createDownload(['clip_start' => '0:10', 'clip_end' => '1:30'])
        ->assertStatus(202)
        ->assertJsonPath('data.clip_start', 10)
        ->assertJsonPath('data.clip_end', 90);
});

it('enregistre 1080p pour un extrait vidéo en « meilleure » qualité d’une vidéo 4K', function () {
    $this->ytDlp->returning(['max_height' => 2160]);

    createDownload(['quality' => 'best', 'clip_start' => '0:10', 'clip_end' => '1:30'])
        ->assertStatus(202)
        ->assertJsonPath('data.quality', '1080p');

    // Sans extrait, « meilleure » reste la meilleure (pas de réencodage).
    createDownload(['quality' => 'best'])->assertStatus(202)->assertJsonPath('data.quality', 'best');
});

it('garde la qualité choisie pour un extrait en 1080p ou moins', function () {
    $this->ytDlp->returning(['max_height' => 2160]);

    createDownload(['quality' => '720p', 'clip_start' => '0:10'])->assertStatus(202)->assertJsonPath('data.quality', '720p');
});

it('ne garde pas un extrait qui couvre toute la vidéo', function () {
    createDownload(['clip_start' => '0:00', 'clip_end' => '3:32'])
        ->assertStatus(202)
        ->assertJsonPath('data.clip_start', null)
        ->assertJsonPath('data.clip_end', null);
});

it('valide les champs de la demande', function (array $body, string $field, string $message) {
    createDownload($body)
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'VALIDATION_FAILED')
        ->assertJsonPath("error.details.fields.$field.0", $message);

    Queue::assertNothingPushed();
})->with([
    'format absent' => [['format' => null], 'format', 'Choisissez un format.'],
    'format inconnu' => [['format' => 'webm'], 'format', 'Format inconnu : choisissez MP4, MP3 ou M4A.'],
    'qualité inconnue' => [['quality' => '4320p'], 'quality', 'Qualité inconnue.'],
    'horodatage invalide' => [['clip_start' => '90'], 'clip_start', 'Format attendu : mm:ss ou hh:mm:ss.'],
    'secondes invalides' => [['clip_end' => '1:75'], 'clip_end', 'Format attendu : mm:ss ou hh:mm:ss.'],
    'fin avant début' => [['clip_start' => '1:00', 'clip_end' => '0:30'], 'clip_end', 'La fin de l\'extrait doit être après son début.'],
    'fin égale au début' => [['clip_start' => '1:00', 'clip_end' => '1:00'], 'clip_end', 'La fin de l\'extrait doit être après son début.'],
    'fin après la vidéo' => [['clip_end' => '4:00'], 'clip_end', 'La fin de l\'extrait dépasse la durée de la vidéo (3:32).'],
    'début après la vidéo' => [['clip_start' => '3:32'], 'clip_start', 'Le début de l\'extrait doit être avant la fin de la vidéo (3:32).'],
]);

it('refuse un lien invalide', function () {
    createDownload(['url' => 'https://evil.example/watch?v=dQw4w9WgXcQ'])
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'INVALID_URL');

    expect($this->ytDlp->requested)->toBe([]);
});

it('refuse un format ou une qualité indisponible pour cette vidéo', function (array $metadata, array $body) {
    $this->ytDlp->returning($metadata);

    createDownload($body)->assertStatus(422)->assertJsonPath('error.code', 'FORMAT_UNAVAILABLE');
    Queue::assertNothingPushed();
})->with([
    'pas de vidéo' => [['max_height' => null], ['format' => 'mp4']],
    'pas d’audio' => [['has_audio' => false], ['format' => 'mp3']],
    '1080p absent' => [['max_height' => 720], ['quality' => '1080p']],
]);

it('applique les contrôles de l’analyse (durée maximale)', function () {
    config(['clipbox.limits.max_duration_seconds' => 60]);

    createDownload()->assertStatus(422)->assertJsonPath('error.code', 'DURATION_EXCEEDED');
});

it('limite le nombre de téléchargements en attente', function () {
    config(['clipbox.limits.max_pending_downloads' => 2]);
    Download::factory()->count(2)->create();
    Download::factory()->completed()->create();

    createDownload()
        ->assertStatus(429)
        ->assertJsonPath('error.code', 'TOO_MANY_PENDING')
        ->assertJsonPath('error.details.max_pending', 2);
});

it('refuse si l’espace disque est insuffisant', function () {
    $this->app->instance(DiskSpace::class, new class extends DiskSpace
    {
        public function freeBytes(): ?int
        {
            return 10 * 1024 * 1024;
        }
    });

    createDownload()->assertStatus(507)->assertJsonPath('error.code', 'DISK_FULL');
});

it('limite le débit des créations', function () {
    config(['clipbox.rate_limits.downloads' => 1]);

    createDownload()->assertStatus(202);
    createDownload()->assertStatus(429)->assertJsonPath('error.code', 'RATE_LIMITED');
});

it('exige l’en-tête X-Requested-With', function () {
    $this->postJson('/api/v1/downloads', ['url' => 'https://youtu.be/dQw4w9WgXcQ', 'format' => 'mp4'])->assertForbidden();
});

// --- Liste ------------------------------------------------------------------------

it('liste les téléchargements du plus récent au plus ancien, paginés, sans chemin interne', function () {
    $old = Download::factory()->completed()->create(['created_at' => now()->subHours(2)]);
    $recent = Download::factory()->create(['created_at' => now()->subHour()]);

    $response = $this->getJson('/api/v1/downloads', apiHeaders())
        ->assertOk()
        ->assertJsonPath('data.0.id', $recent->id)
        ->assertJsonPath('data.1.id', $old->id)
        ->assertJsonPath('meta.total', 2)
        ->assertJsonPath('meta.per_page', 20);

    expect($response->json('data.0'))->not->toHaveKey('file_path');
});

it('filtre les téléchargements actifs, dans l’ordre d’arrivée', function () {
    $first = Download::factory()->status(DownloadStatus::Downloading)->create(['created_at' => now()->subMinutes(5)]);
    $second = Download::factory()->create(['created_at' => now()->subMinute()]);
    Download::factory()->completed()->create();
    Download::factory()->status(DownloadStatus::Failed)->create();

    $this->getJson('/api/v1/downloads?status=active', apiHeaders())
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.id', $first->id)
        ->assertJsonPath('data.1.id', $second->id);
});

it('filtre les téléchargements finis ou un statut précis', function () {
    Download::factory()->create();
    Download::factory()->status(DownloadStatus::Processing)->create();
    $completed = Download::factory()->completed()->create();
    $failed = Download::factory()->status(DownloadStatus::Failed)->create();
    $cancelled = Download::factory()->status(DownloadStatus::Cancelled)->create();

    $finished = $this->getJson('/api/v1/downloads?status=finished', apiHeaders())->assertOk()->json('data.*.id');
    expect($finished)->toEqualCanonicalizing([$completed->id, $failed->id, $cancelled->id]);

    $this->getJson('/api/v1/downloads?status=failed', apiHeaders())
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $failed->id);
});

it('limite le nombre par page et conserve les filtres dans les liens', function () {
    Download::factory()->count(3)->completed()->create();

    $this->getJson('/api/v1/downloads?status=finished&per_page=2&page=2', apiHeaders())
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('meta.current_page', 2)
        ->assertJsonPath('meta.last_page', 2)
        ->assertJsonPath('links.prev', fn (string $url) => str_contains($url, 'status=finished') && str_contains($url, 'per_page=2'));
});

it('recherche dans le titre, la chaîne et l’identifiant de la vidéo', function () {
    $concert = Download::factory()->completed()->create(['title' => 'Concert en plein air', 'channel' => 'Radio Alger', 'video_id' => 'aaaaaaaaaaa']);
    $zoo = Download::factory()->completed()->create(['title' => 'Me at the zoo', 'channel' => 'jawed', 'video_id' => 'jNQXAC9IVRw']);
    $other = Download::factory()->status(DownloadStatus::Failed)->create(['title' => 'Autre concert', 'channel' => 'X', 'video_id' => 'bbbbbbbbbbb']);

    $ids = fn (string $query) => $this->getJson('/api/v1/downloads?'.$query, apiHeaders())->assertOk()->json('data.*.id');

    expect($ids('q=CONCERT'))->toEqualCanonicalizing([$concert->id, $other->id])
        ->and($ids('q=radio'))->toBe([$concert->id])
        ->and($ids('q=jNQXAC9IVRw'))->toBe([$zoo->id])
        ->and($ids('q=concert&status=failed'))->toBe([$other->id])
        ->and($ids('q=%20%20'))->toHaveCount(3)
        ->and($ids('q=introuvable'))->toBe([]);
});

it('cherche les caractères spéciaux de LIKE tels quels', function () {
    $percent = Download::factory()->completed()->create(['title' => 'Remise 100% garantie']);
    $underscore = Download::factory()->completed()->create(['title' => 'fichier_final']);
    Download::factory()->completed()->create(['title' => 'Remise 100 euros']);
    Download::factory()->completed()->create(['title' => 'fichierXfinal']);

    $ids = fn (string $q) => $this->getJson('/api/v1/downloads?q='.rawurlencode($q), apiHeaders())->assertOk()->json('data.*.id');

    expect($ids('100%'))->toBe([$percent->id])
        ->and($ids('r_f'))->toBe([$underscore->id]);
});

it('valide les filtres de la liste', function (string $query, string $field, string $message) {
    $this->getJson('/api/v1/downloads?'.$query, apiHeaders())
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'VALIDATION_FAILED')
        ->assertJsonPath("error.details.fields.$field.0", $message);
})->with([
    'statut inconnu' => ['status=perdu', 'status', 'Filtre de statut inconnu.'],
    'trop par page' => ['per_page=51', 'per_page', 'Le nombre par page ne peut pas dépasser 50.'],
    'page nulle' => ['page=0', 'page', 'Le numéro de page doit être au moins 1.'],
    'recherche trop longue' => ['q='.str_repeat('a', 101), 'q', 'La recherche ne peut pas dépasser 100 caractères.'],
]);

// --- Consultation -----------------------------------------------------------------

it('renvoie le détail et la progression d’un téléchargement', function () {
    $download = Download::factory()->status(DownloadStatus::Downloading)->create([
        'progress' => 42.5, 'speed' => 2048, 'eta_seconds' => 12, 'file_path' => 'secret/chemin.mp4',
    ]);

    $response = $this->getJson("/api/v1/downloads/{$download->id}")
        ->assertOk()
        ->assertJsonPath('data.status', 'downloading')
        ->assertJsonPath('data.progress', 42.5)
        ->assertJsonPath('data.speed', 2048)
        ->assertJsonPath('data.eta_seconds', 12)
        ->assertJsonPath('data.can_delete', false);

    expect($response->getContent())->not->toContain('secret');
});

it('expose l’erreur d’un téléchargement en échec', function () {
    $download = Download::factory()->create();
    $download->markFailed(ErrorCode::VideoPrivate);

    $this->getJson("/api/v1/downloads/{$download->id}")
        ->assertJsonPath('data.error', ['code' => 'VIDEO_PRIVATE', 'message' => 'Cette vidéo est privée.'])
        ->assertJsonPath('data.can_retry', true);
});

it('renvoie NOT_FOUND pour un identifiant inconnu ou mal formé', function (string $id) {
    $this->getJson("/api/v1/downloads/{$id}")->assertNotFound()->assertJsonPath('error.code', 'NOT_FOUND');
})->with([
    'inconnu' => '01jfz0000000000000000000000',
    'mal formé' => '..%2F..%2Fetc',
    'trop court' => 'abc',
]);

// --- Annulation -------------------------------------------------------------------

it('annule tout de suite un téléchargement en file', function () {
    $download = Download::factory()->create();

    $this->postJson("/api/v1/downloads/{$download->id}/cancel", [], apiHeaders())
        ->assertOk()
        ->assertJsonPath('data.status', 'cancelled')
        ->assertJsonPath('data.can_retry', true);
});

it('demande l’annulation d’un téléchargement en cours (202), appliquée par le worker', function (DownloadStatus $status) {
    $download = Download::factory()->status($status)->create();

    $this->postJson("/api/v1/downloads/{$download->id}/cancel", [], apiHeaders())
        ->assertStatus(202)
        ->assertJsonPath('data.status', $status->value)
        ->assertJsonPath('data.cancel_requested', true);

    expect($download->fresh()->cancel_requested_at)->not->toBeNull();
})->with([DownloadStatus::Downloading, DownloadStatus::Processing]);

it('refuse d’annuler un téléchargement terminé', function () {
    $download = Download::factory()->completed()->create();

    $this->postJson("/api/v1/downloads/{$download->id}/cancel", [], apiHeaders())
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'INVALID_TRANSITION');
});

// --- Relance ----------------------------------------------------------------------

it('relance un téléchargement en échec ou annulé', function (DownloadStatus $status) {
    $download = Download::factory()->create();
    $status === DownloadStatus::Failed
        ? $download->markFailed(ErrorCode::NetworkError)
        : $download->transitionTo(DownloadStatus::Cancelled, ['cancel_requested_at' => now()]);

    $this->postJson("/api/v1/downloads/{$download->id}/retry", [], apiHeaders())
        ->assertStatus(202)
        ->assertJsonPath('data.status', 'queued')
        ->assertJsonPath('data.error', null)
        ->assertJsonPath('data.cancel_requested', false);

    expect($download->fresh()->cancel_requested_at)->toBeNull();
    Queue::assertPushed(ProcessDownload::class, 1);
})->with([DownloadStatus::Failed, DownloadStatus::Cancelled]);

it('refuse de relancer un téléchargement terminé ou en cours', function (DownloadStatus $status) {
    $download = Download::factory()->status($status)->create();

    $this->postJson("/api/v1/downloads/{$download->id}/retry", [], apiHeaders())
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'INVALID_TRANSITION');

    Queue::assertNothingPushed();
})->with([DownloadStatus::Completed, DownloadStatus::Downloading, DownloadStatus::Queued]);

// --- Suppression ------------------------------------------------------------------

it('supprime l’entrée et son fichier', function () {
    $download = Download::factory()->completed()->create(['file_path' => null]);
    $path = strtolower($download->id).'/media.mp4';
    Storage::disk('downloads')->put($path, 'video');
    $download->forceFill(['file_path' => $path])->saveQuietly();

    $this->deleteJson("/api/v1/downloads/{$download->id}", [], apiHeaders())->assertNoContent();

    expect(Download::find($download->id))->toBeNull();
    Storage::disk('downloads')->assertMissing($path);
    Storage::disk('downloads')->assertDirectoryEmpty('/');
});

it('supprime un téléchargement en file (le job sera abandonné)', function () {
    $download = Download::factory()->create();

    $this->deleteJson("/api/v1/downloads/{$download->id}", [], apiHeaders())->assertNoContent();

    expect(Download::find($download->id))->toBeNull()
        ->and((new ProcessDownload($download))->deleteWhenMissingModels)->toBeTrue();
});

it('refuse de supprimer un téléchargement en cours', function () {
    $download = Download::factory()->status(DownloadStatus::Downloading)->create();

    $this->deleteJson("/api/v1/downloads/{$download->id}", [], apiHeaders())
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'INVALID_TRANSITION')
        ->assertJsonPath('error.message', 'Ce téléchargement est en cours : annulez-le avant de le supprimer.');

    expect(Download::find($download->id))->not->toBeNull();
});

// --- Fichier ----------------------------------------------------------------------

function completedWithFile(OutputFormat $format = OutputFormat::Mp4, string $name = 'Été à Paris.mp4'): Download
{
    $download = Download::factory()->completed()->create(['format' => $format, 'quality' => $format === OutputFormat::Mp4 ? VideoQuality::Best : null]);
    $path = strtolower($download->id).'/media.'.$format->extension();
    Storage::disk('downloads')->put($path, 'contenu');
    $download->forceFill(['file_path' => $path, 'file_name' => $name])->saveQuietly();

    return $download;
}

it('sert le fichier terminé avec son nom et son type', function () {
    $download = completedWithFile();

    $this->getJson("/api/v1/downloads/{$download->id}")
        ->assertJsonPath('data.download_url', "/api/v1/downloads/{$download->id}/file");

    $response = $this->get("/api/v1/downloads/{$download->id}/file")
        ->assertOk()
        ->assertHeader('Content-Type', 'video/mp4')
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    expect($response->headers->get('Content-Disposition'))
        ->toContain('attachment')
        ->toContain("filename*=utf-8''%C3%89t%C3%A9%20%C3%A0%20Paris.mp4")
        ->and($response->streamedContent())->toBe('contenu');
});

it('sert un MP3 avec le bon type', function () {
    $download = completedWithFile(OutputFormat::Mp3, 'Son.mp3');

    $this->get("/api/v1/downloads/{$download->id}/file")->assertOk()->assertHeader('Content-Type', 'audio/mpeg');
});

it('refuse de servir un fichier absent, non terminé ou au chemin anormal', function (Closure $prepare) {
    $download = $prepare();

    $this->getJson("/api/v1/downloads/{$download->id}/file")
        ->assertNotFound()
        ->assertJsonPath('error.code', 'FILE_NOT_AVAILABLE');
})->with([
    'non terminé' => fn () => Download::factory()->status(DownloadStatus::Downloading)->create(),
    'fichier effacé' => function () {
        $download = completedWithFile();
        Storage::disk('downloads')->delete($download->file_path);

        return $download;
    },
    'traversée de chemin' => function () {
        Storage::disk('downloads')->put('autre/secret.mp4', 'x');
        $download = Download::factory()->completed()->create();
        $download->forceFill(['file_path' => '../downloads/autre/secret.mp4'])->saveQuietly();

        return $download;
    },
    'fichier d’un autre téléchargement' => function () {
        $other = completedWithFile();
        $download = Download::factory()->completed()->create();
        $download->forceFill(['file_path' => $other->file_path])->saveQuietly();

        return $download;
    },
]);

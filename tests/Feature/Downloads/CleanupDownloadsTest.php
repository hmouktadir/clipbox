<?php

use App\Enums\DownloadStatus;
use App\Models\Download;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('downloads');
    config(['clipbox.retention.days' => 7]);
});

function storedFile(Download $download): string
{
    $path = strtolower($download->id).'/media.mp4';
    Storage::disk('downloads')->put($path, 'video');
    $download->forceFill(['file_path' => $path])->save();

    return $path;
}

it('supprime les fichiers expirés et garde l’entrée dans l’historique', function () {
    $expired = Download::factory()->completed()->create(['expires_at' => now()->subMinute()]);
    $kept = Download::factory()->completed()->create(['expires_at' => now()->addDay()]);
    $forever = Download::factory()->completed()->create(['expires_at' => null]);
    $expiredPath = storedFile($expired);
    $keptPath = storedFile($kept);
    $foreverPath = storedFile($forever);

    $this->artisan('clipbox:cleanup')
        ->expectsOutputToContain('1 fichier(s) expiré(s) supprimé(s).')
        ->assertSuccessful();

    Storage::disk('downloads')->assertMissing($expiredPath);
    Storage::disk('downloads')->assertExists($keptPath);
    Storage::disk('downloads')->assertExists($foreverPath);

    $expired->refresh();
    expect($expired->status)->toBe(DownloadStatus::Completed)
        ->and($expired->file_path)->toBeNull()
        ->and($kept->fresh()->file_path)->toBe($keptPath);
});

it('n’efface rien quand le nettoyage est désactivé', function () {
    config(['clipbox.retention.days' => 0]);
    $expired = Download::factory()->completed()->create(['expires_at' => now()->subDay()]);
    $path = storedFile($expired);

    $this->artisan('clipbox:cleanup')
        ->expectsOutputToContain('Nettoyage désactivé')
        ->assertSuccessful();

    Storage::disk('downloads')->assertExists($path);
});

it('ne touche qu’aux téléchargements terminés', function () {
    $failed = Download::factory()->status(DownloadStatus::Failed)->create(['expires_at' => now()->subDay(), 'file_path' => 'x/media.mp4']);

    $this->artisan('clipbox:cleanup')->assertSuccessful();

    expect($failed->fresh()->file_path)->toBe('x/media.mp4');
});

it('signale dans l’API un fichier supprimé par le nettoyage', function () {
    $download = Download::factory()->completed()->create(['expires_at' => now()->subMinute()]);
    storedFile($download);
    $this->artisan('clipbox:cleanup')->assertSuccessful();

    $headers = ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'];
    $this->getJson("/api/v1/downloads/{$download->id}", $headers)
        ->assertOk()
        ->assertJsonPath('data.status', 'completed')
        ->assertJsonPath('data.file_available', false)
        ->assertJsonPath('data.download_url', null);

    $this->get("/api/v1/downloads/{$download->id}/file", $headers)->assertNotFound()->assertJsonPath('error.code', 'FILE_NOT_AVAILABLE');
});

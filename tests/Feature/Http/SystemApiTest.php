<?php

use App\Enums\DownloadStatus;
use App\Models\Download;
use App\System\Heartbeats;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;

function systemHeaders(): array
{
    return ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'];
}

beforeEach(function () {
    // Exécutables « présents » : des fichiers vides suffisent à BinaryLocator.
    $dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'clipbox-bin-'.uniqid();
    mkdir($dir);
    foreach (['yt-dlp.exe', 'ffmpeg.exe', 'deno.exe'] as $name) {
        touch($dir.DIRECTORY_SEPARATOR.$name);
    }
    $this->binDir = $dir;

    config([
        'clipbox.binaries.yt_dlp' => $dir.DIRECTORY_SEPARATOR.'yt-dlp.exe',
        'clipbox.binaries.ffmpeg' => $dir.DIRECTORY_SEPARATOR.'ffmpeg.exe',
        'clipbox.binaries.js_runtime' => 'deno',
        'clipbox.binaries.js_runtime_path' => $dir.DIRECTORY_SEPARATOR.'deno.exe',
        'clipbox.retention.days' => 7,
    ]);
});

afterEach(function () {
    array_map('unlink', glob($this->binDir.DIRECTORY_SEPARATOR.'*'));
    rmdir($this->binDir);
});

it('renvoie l’état du worker et du planificateur sans lancer de processus', function () {
    app(Heartbeats::class)->beat(Heartbeats::WORKER);

    $this->getJson('/api/v1/system/status', systemHeaders())
        ->assertOk()
        ->assertJsonPath('data.worker.alive', true)
        ->assertJsonPath('data.scheduler.alive', false)
        ->assertJsonPath('data.scheduler.last_seen_at', null);

    Process::assertNothingRan();
});

it('donne les versions des outils, le disque, le nettoyage et la file', function () {
    Process::fake([
        '*yt-dlp.exe*' => Process::result(output: "2026.12.12\n"),
        '*ffmpeg.exe*' => Process::result(output: "ffmpeg version 9.1-essentials_build-www.gyan.dev Copyright (c) 2000-2026\nbuilt with gcc\n"),
        '*deno.exe*' => Process::result(output: "deno 2.9.9 (stable, release, x86_64-pc-windows-msvc)\nv8 14.0\n"),
    ]);
    Download::factory()->create();
    Download::factory()->status(DownloadStatus::Downloading)->create();

    $response = $this->getJson('/api/v1/system/health', systemHeaders())
        ->assertOk()
        ->assertJsonPath('data.yt_dlp', ['found' => true, 'version' => '2026.12.12'])
        ->assertJsonPath('data.ffmpeg', ['found' => true, 'version' => '9.1-essentials_build-www.gyan.dev'])
        ->assertJsonPath('data.js_runtime', ['name' => 'deno', 'found' => true, 'version' => '2.9.9'])
        ->assertJsonPath('data.cleanup', ['enabled' => true, 'retention_days' => 7])
        ->assertJsonPath('data.downloads', ['queued' => 1, 'running' => 1])
        ->assertJsonPath('data.disk.min_free_bytes', 2048 * 1024 * 1024)
        ->assertJsonPath('data.php_version', PHP_VERSION);

    expect($response->json('data.disk.free_bytes'))->toBeInt();

    // Aucun chemin interne dans la réponse.
    expect($response->getContent())->not->toContain($this->binDir)->not->toContain('clipbox-bin-');

    // Les outils reçoivent l'environnement Windows nécessaire (TEMP…).
    Process::assertRan(fn (PendingProcess $process) => ($process->environment['TEMP'] ?? null) === getenv('TEMP'));
});

it('signale un outil absent ou dont la version est illisible', function () {
    config(['clipbox.binaries.ffmpeg' => $this->binDir.DIRECTORY_SEPARATOR.'absent.exe']);
    Process::fake([
        '*yt-dlp.exe*' => Process::result(errorOutput: 'boom', exitCode: 1),
        '*deno.exe*' => Process::result(output: "deno 2.9.9\n"),
    ]);

    $this->getJson('/api/v1/system/health', systemHeaders())
        ->assertOk()
        ->assertJsonPath('data.yt_dlp', ['found' => true, 'version' => null])
        ->assertJsonPath('data.ffmpeg', ['found' => false, 'version' => null]);
});

it('indique un nettoyage désactivé', function () {
    config(['clipbox.retention.days' => 0]);
    Process::fake(['*' => Process::result(output: "1.0\n")]);

    $this->getJson('/api/v1/system/health', systemHeaders())
        ->assertOk()
        ->assertJsonPath('data.cleanup', ['enabled' => false, 'retention_days' => 0]);
});

it('limite le débit du diagnostic complet', function () {
    config(['clipbox.rate_limits.health' => 2]);
    Process::fake(['*' => Process::result(output: "1.0\n")]);

    $this->getJson('/api/v1/system/health', systemHeaders())->assertOk();
    $this->getJson('/api/v1/system/health', systemHeaders())->assertOk();
    $this->getJson('/api/v1/system/health', systemHeaders())->assertStatus(429)->assertJsonPath('error.code', 'RATE_LIMITED');
});

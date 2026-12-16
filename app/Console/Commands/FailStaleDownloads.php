<?php

namespace App\Console\Commands;

use App\Enums\DownloadStatus;
use App\Enums\ErrorCode;
use App\Models\Download;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Tâche planifiée : un téléchargement en cours qui ne donne plus signe de vie
 * (worker arrêté ou bloqué) passe en échec relançable. Si le worker est en
 * réalité vivant, il voit le changement de statut et arrête yt-dlp.
 */
class FailStaleDownloads extends Command
{
    protected $signature = 'clipbox:fail-stale';

    protected $description = 'Marque en échec les téléchargements en cours sans signe de vie';

    public function handle(): int
    {
        $limit = now()->subSeconds((int) config('clipbox.worker.stale_after_seconds'));
        $count = 0;

        Download::query()
            ->whereIn('status', DownloadStatus::values(DownloadStatus::running()))
            ->where('updated_at', '<', $limit)
            ->get()
            ->each(function (Download $download) use (&$count): void {
                if ($download->markFailed(ErrorCode::Interrupted)) {
                    $count++;
                    Log::warning('Téléchargement sans signe de vie marqué interrompu.', ['download_id' => $download->id]);
                }
            });

        $this->components->info(sprintf('%d téléchargement(s) interrompu(s).', $count));

        return self::SUCCESS;
    }
}

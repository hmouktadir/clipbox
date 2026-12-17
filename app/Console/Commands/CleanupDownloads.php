<?php

namespace App\Console\Commands;

use App\Enums\DownloadStatus;
use App\Models\Download;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Tâche planifiée : supprime les fichiers dont la durée de conservation est
 * dépassée (CLIPBOX_RETENTION_DAYS ; 0 = nettoyage désactivé). L'entrée reste
 * dans l'historique, sans fichier.
 */
class CleanupDownloads extends Command
{
    protected $signature = 'clipbox:cleanup';

    protected $description = 'Supprime les fichiers téléchargés dont la durée de conservation est dépassée';

    public function handle(): int
    {
        if ((int) config('clipbox.retention.days') <= 0) {
            $this->components->info('Nettoyage désactivé (CLIPBOX_RETENTION_DAYS=0).');

            return self::SUCCESS;
        }

        $disk = Storage::disk((string) config('clipbox.storage.disk'));
        $count = 0;

        Download::query()
            ->where('status', DownloadStatus::Completed->value)
            ->whereNotNull('file_path')
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->get()
            ->each(function (Download $download) use ($disk, &$count): void {
                $disk->deleteDirectory(strtolower($download->id));
                $download->forceFill(['file_path' => null])->save();
                $count++;
                Log::info('Fichier expiré supprimé.', ['download_id' => $download->id]);
            });

        $this->components->info(sprintf('%d fichier(s) expiré(s) supprimé(s).', $count));

        return self::SUCCESS;
    }
}

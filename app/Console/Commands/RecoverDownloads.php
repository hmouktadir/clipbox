<?php

namespace App\Console\Commands;

use App\Downloads\DownloadWorkspace;
use App\Enums\DownloadStatus;
use App\Enums\ErrorCode;
use App\Jobs\ProcessDownload;
use App\Models\Download;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * À lancer au démarrage, AVANT le worker (voir « composer dev ») : remet la
 * file dans un état cohérent après un arrêt brutal.
 */
class RecoverDownloads extends Command
{
    protected $signature = 'clipbox:recover';

    protected $description = 'Marque en échec relançable les téléchargements interrompus et nettoie la file';

    public function handle(DownloadWorkspace $workspace): int
    {
        // 1. Aucun worker ne tourne encore : tout téléchargement « en cours » a été interrompu.
        $interrupted = 0;
        Download::query()
            ->whereIn('status', DownloadStatus::values(DownloadStatus::running()))
            ->get()
            ->each(function (Download $download) use (&$interrupted): void {
                $interrupted += (int) $download->markFailed(ErrorCode::Interrupted);
            });

        // 2. Jobs réservés par un worker disparu : sans cela, ils seraient relancés après retry_after.
        $queue = (string) config('clipbox.queue.name');
        $table = (string) config('queue.connections.database.table', 'jobs');
        $reserved = DB::table($table)->where('queue', $queue)->whereNotNull('reserved_at')->delete();

        // 3. Téléchargements en file dont le job a disparu : on les remet en file d'attente.
        $requeued = 0;
        $payloads = DB::table($table)->where('queue', $queue)->pluck('payload')->implode("\n");
        Download::query()
            ->where('status', DownloadStatus::Queued->value)
            ->get()
            ->each(function (Download $download) use ($payloads, &$requeued): void {
                if (! str_contains($payloads, $download->id)) {
                    ProcessDownload::dispatch($download);
                    $requeued++;
                }
            });

        // 4. Dossiers temporaires laissés par un traitement interrompu.
        $purged = $workspace->purge();

        $this->components->info(sprintf(
            'Reprise : %d interrompu(s) marqué(s) en échec, %d job(s) réservé(s) supprimé(s), %d remis en file, %d dossier(s) temporaire(s) supprimé(s).',
            $interrupted,
            $reserved,
            $requeued,
            $purged,
        ));

        return self::SUCCESS;
    }
}

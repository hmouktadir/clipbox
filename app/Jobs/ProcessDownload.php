<?php

namespace App\Jobs;

use App\Downloads\DownloadRunner;
use App\Downloads\DownloadWorkspace;
use App\Enums\ErrorCode;
use App\Models\Download;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Exécute un téléchargement dans le worker (file « downloads »).
 *
 * Une seule tentative : relancer se fait à la demande de l'utilisateur. Le
 * délai maximal est géré par DownloadRunner sur le processus (pas de pcntl
 * sous Windows), pas par le worker.
 */
class ProcessDownload implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    /** Téléchargement supprimé avant son exécution : le job est simplement abandonné. */
    public bool $deleteWhenMissingModels = true;

    public function __construct(public Download $download)
    {
        $this->onQueue((string) config('clipbox.queue.name'));
    }

    public function handle(DownloadRunner $runner): void
    {
        $runner->run($this->download);
    }

    /**
     * Appelé si le job échoue hors de DownloadRunner, par exemple quand le
     * worker s'est arrêté pendant le téléchargement et que la file le
     * déclare ensuite en échec.
     */
    public function failed(?Throwable $exception): void
    {
        $this->download->markFailed(ErrorCode::Interrupted);
        app(DownloadWorkspace::class)->delete($this->download->id);
    }
}

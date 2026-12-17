<?php

namespace App\Downloads;

use App\Downloads\Progress\ProgressEvent;
use App\Downloads\Progress\ProgressParser;
use App\Downloads\Progress\ProgressTracker;
use App\Enums\DownloadStatus;
use App\Enums\ErrorCode;
use App\Exceptions\ApiException;
use App\Exceptions\InvalidStatusTransition;
use App\Models\Download;
use App\Process\ProcessLauncher;
use App\Process\RunningProcess;
use App\System\Heartbeats;
use App\YtDlp\BinaryLocator;
use App\YtDlp\InfoJsonCache;
use App\YtDlp\YtDlpCommandBuilder;
use App\YtDlp\YtDlpErrorClassifier;
use App\YtDlp\YtDlpException;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * Exécute un téléchargement : lance yt-dlp, suit la progression, gère
 * l'annulation et le délai maximal, puis range le fichier final.
 *
 * Le dossier de travail est supprimé à la fin, quelle que soit l'issue.
 */
final class DownloadRunner
{
    /** Taille de la fin de sortie gardée pour classer une erreur et la journaliser. */
    private const OUTPUT_TAIL_LENGTH = 16000;

    private ?RunningProcess $process = null;

    private ProgressTracker $tracker;

    private bool $progressChanged = false;

    private ?string $finalFile = null;

    private string $outputTail = '';

    /** @var array{out: string, err: string} lignes incomplètes en attente */
    private array $pending = ['out' => '', 'err' => ''];

    public function __construct(
        private readonly ProcessLauncher $launcher,
        private readonly BinaryLocator $binaries,
        private readonly YtDlpCommandBuilder $builder,
        private readonly YtDlpErrorClassifier $classifier,
        private readonly ProgressParser $parser,
        private readonly DownloadWorkspace $workspace,
        private readonly DiskSpace $disk,
        private readonly Heartbeats $heartbeats,
        private readonly InfoJsonCache $infoJson,
    ) {
        $this->tracker = new ProgressTracker;
    }

    public function run(Download $download): void
    {
        $this->reset();
        $download = $download->fresh();

        // Annulé ou supprimé avant d'être pris en charge, ou déjà traité.
        if ($download === null || $download->status !== DownloadStatus::Queued) {
            return;
        }

        $context = ['download_id' => $download->id, 'video_id' => $download->video_id];
        $infoJsonPath = null;

        try {
            $this->disk->ensureAvailable();
            $binary = $this->binaries->ytDlp();
            $ffmpeg = $this->binaries->ffmpeg();

            $download->transitionTo(DownloadStatus::Downloading, [
                'started_at' => now(),
                'completed_at' => null,
                'progress' => null,
                'speed' => null,
                'eta_seconds' => null,
            ]);
            Log::info('Téléchargement démarré.', $context);

            $workDir = $this->workspace->create($download->id);
            $infoJsonPath = $this->reusableAnalysis($download, $workDir);
            Log::info($infoJsonPath === null ? 'Analyse refaite par yt-dlp.' : 'Analyse réutilisée.', $context);

            $command = $this->builder->download(
                $binary,
                $ffmpeg,
                DownloadSpec::fromModel($download),
                $workDir,
                (int) config('clipbox.limits.max_filesize_mb'),
                $infoJsonPath,
            );

            $outcome = $this->supervise($download, $command, $workDir);
            $this->finish($download, $outcome, $context);
        } catch (InvalidStatusTransition) {
            // Statut changé ailleurs (annulation, marquage « interrompu ») : rien à écrire.
            Log::info('Téléchargement arrêté : son statut a changé entre-temps.', $context);
        } catch (ApiException $e) {
            Log::warning('Téléchargement en échec.', $context + ['error_code' => $e->errorCode->value]);
            $download->markFailed($e->errorCode, $e->getMessage());
        } catch (Throwable $e) {
            $download->markFailed(ErrorCode::InternalError);

            throw $e;
        } finally {
            $this->process?->stop();
            $this->workspace->delete($download->id);

            // Informations peut-être périmées : une relance réinterrogera YouTube.
            if ($infoJsonPath !== null && $download->fresh()?->status === DownloadStatus::Failed) {
                $this->infoJson->forget($download->video_id);
            }
        }
    }

    /**
     * Réponse de l'analyse encore en cache : écrite dans le dossier de travail
     * pour que yt-dlp n'ait pas à réinterroger YouTube. Null s'il n'y en a pas.
     */
    private function reusableAnalysis(Download $download, string $workDir): ?string
    {
        $json = $this->infoJson->get($download->video_id);
        if ($json === null) {
            return null;
        }

        $path = $workDir.DIRECTORY_SEPARATOR.'info.json';
        File::put($path, $json);

        return $path;
    }

    /**
     * @param  list<string>  $command
     * @return 'exited'|'cancelled'|'aborted'
     */
    private function supervise(Download $download, array $command, string $workDir): string
    {
        $this->process = $this->launcher->start($command, $workDir);

        $poll = (float) config('clipbox.worker.poll_interval');
        $cancelInterval = (float) config('clipbox.worker.cancel_check_interval');
        $heartbeatInterval = (float) config('clipbox.worker.heartbeat_interval');
        $writeInterval = (float) config('clipbox.progress_write_interval');
        $timeout = (float) config('clipbox.limits.download_timeout_seconds');

        $startedAt = $lastWrite = $lastHeartbeat = self::now();
        $lastCancelCheck = -INF;

        while (true) {
            $running = $this->process->isRunning();
            $this->consume($download, 'out', $this->process->readOutput());
            $this->consume($download, 'err', $this->process->readErrorOutput());

            if (! $running) {
                break;
            }

            $now = self::now();

            if ($now - $startedAt >= $timeout) {
                $this->process->stop();
                Log::warning('Téléchargement interrompu : délai maximal dépassé.', ['download_id' => $download->id]);

                throw new YtDlpException(ErrorCode::Timeout);
            }

            if ($now - $lastCancelCheck >= $cancelInterval) {
                $lastCancelCheck = $now;
                $signal = $this->externalSignal($download);

                if ($signal !== null) {
                    $this->process->stop();

                    return $signal;
                }
            }

            if ($this->progressChanged && $now - $lastWrite >= $writeInterval) {
                $this->writeProgress($download);
                $lastWrite = $lastHeartbeat = $now;
            } elseif ($now - $lastHeartbeat >= $heartbeatInterval) {
                Download::query()->whereKey($download->id)->touch();
                $lastHeartbeat = $now;
            }

            // Pendant un téléchargement, la boucle de la file ne tourne pas : le signal vient d'ici.
            $this->heartbeats->beat(Heartbeats::WORKER);

            if ($poll > 0) {
                usleep((int) ($poll * 1_000_000));
            }
        }

        // Dernières lignes sans saut de ligne final.
        foreach (['out', 'err'] as $stream) {
            $this->handleLine($download, $this->pending[$stream]);
            $this->pending[$stream] = '';
        }

        if ($this->progressChanged) {
            $this->writeProgress($download);
        }

        return 'exited';
    }

    /**
     * @param  'exited'|'cancelled'|'aborted'  $outcome
     * @param  array<string, string>  $context
     */
    private function finish(Download $download, string $outcome, array $context): void
    {
        if ($outcome === 'aborted') {
            Log::info('Téléchargement arrêté : supprimé ou marqué interrompu pendant son exécution.', $context);

            return;
        }

        if ($outcome === 'cancelled' || $this->externalSignal($download) === 'cancelled') {
            $download->refresh();
            $download->transitionTo(DownloadStatus::Cancelled, ['speed' => null, 'eta_seconds' => null]);
            Log::info('Téléchargement annulé.', $context);

            return;
        }

        $exitCode = $this->process?->exitCode();

        if ($exitCode !== 0 || $this->finalFile === null || ! $this->workspace->contains($download->id, $this->finalFile)) {
            $code = $this->classifier->classify($this->outputTail, ErrorCode::DownloadFailed);
            Log::warning('yt-dlp n\'a pas produit de fichier.', $context + [
                'exit_code' => $exitCode,
                'error_code' => $code->value,
                'output' => $this->outputTail,
            ]);

            throw new YtDlpException($code);
        }

        $extension = strtolower(pathinfo($this->finalFile, PATHINFO_EXTENSION));
        if ($extension !== $download->format->extension()) {
            Log::warning('Extension inattendue du fichier produit.', $context + ['extension' => $extension]);

            throw new YtDlpException(ErrorCode::DownloadFailed);
        }

        $size = (int) filesize($this->finalFile);
        if ($size > (int) config('clipbox.limits.max_filesize_mb') * 1024 * 1024) {
            throw new YtDlpException(ErrorCode::FileTooLarge);
        }

        $relative = strtolower($download->id).'/media.'.$extension;
        $this->store($this->finalFile, $relative);

        try {
            $download->refresh();

            if ($download->status === DownloadStatus::Downloading) {
                $download->transitionTo(DownloadStatus::Processing);
            }

            $retention = (int) config('clipbox.retention.days');

            $download->transitionTo(DownloadStatus::Completed, [
                'progress' => 100.0,
                'speed' => null,
                'eta_seconds' => null,
                'file_path' => $relative,
                'file_name' => DownloadFileName::for($download),
                'file_size' => $size,
                'completed_at' => now(),
                'expires_at' => $retention > 0 ? now()->addDays($retention) : null,
            ]);
        } catch (Throwable $e) {
            Storage::disk((string) config('clipbox.storage.disk'))->deleteDirectory(strtolower($download->id));

            throw $e;
        }

        Log::info('Téléchargement terminé.', $context + ['file_size' => $size]);
    }

    /**
     * Déplace le fichier vers le disque des téléchargements (même volume :
     * simple renommage ; sinon copie puis suppression).
     */
    private function store(string $source, string $relative): void
    {
        $target = Storage::disk((string) config('clipbox.storage.disk'))->path($relative);
        File::ensureDirectoryExists(dirname($target));

        if (! @rename($source, $target) && ! (@copy($source, $target) && @unlink($source))) {
            throw new RuntimeException('Impossible de déplacer le fichier téléchargé vers son dossier final.');
        }
    }

    /**
     * Demande d'annulation, ou téléchargement supprimé / sorti de l'état
     * « en cours » par quelqu'un d'autre (tâche de détection des interruptions).
     *
     * @return 'cancelled'|'aborted'|null
     */
    private function externalSignal(Download $download): ?string
    {
        $row = Download::query()->toBase()->where('id', $download->id)->first(['status', 'cancel_requested_at']);

        if ($row === null || ! DownloadStatus::from($row->status)->isRunning()) {
            return 'aborted';
        }

        return $row->cancel_requested_at !== null ? 'cancelled' : null;
    }

    /**
     * @param  'out'|'err'  $stream
     */
    private function consume(Download $download, string $stream, string $chunk): void
    {
        if ($chunk === '') {
            return;
        }

        $lines = preg_split('/\r\n|\n|\r/', $this->pending[$stream].$chunk) ?: [];
        $this->pending[$stream] = (string) array_pop($lines);

        foreach ($lines as $line) {
            $this->handleLine($download, $line);
        }
    }

    private function handleLine(Download $download, string $line): void
    {
        if (trim($line) === '') {
            return;
        }

        $event = $this->parser->parse($line);

        if ($event === null) {
            $this->outputTail = substr($this->outputTail.$line."\n", -self::OUTPUT_TAIL_LENGTH);

            return;
        }

        match ($event->type) {
            ProgressEvent::FILE => $this->finalFile = $event->path,
            ProgressEvent::POSTPROCESS => $this->startProcessing($download, $event),
            default => $this->trackProgress($event),
        };
    }

    private function trackProgress(ProgressEvent $event): void
    {
        $before = $this->tracker->snapshot();
        $this->tracker->apply($event);
        $this->progressChanged = $this->progressChanged || $before !== $this->tracker->snapshot();
    }

    private function startProcessing(Download $download, ProgressEvent $event): void
    {
        if ($event->status === 'started' && $download->status === DownloadStatus::Downloading) {
            $download->transitionTo(DownloadStatus::Processing);
        }
    }

    private function writeProgress(Download $download): void
    {
        Download::query()->whereKey($download->id)->update($this->tracker->snapshot());
        $this->progressChanged = false;
    }

    private function reset(): void
    {
        $this->process = null;
        $this->tracker = new ProgressTracker;
        $this->progressChanged = false;
        $this->finalFile = null;
        $this->outputTail = '';
        $this->pending = ['out' => '', 'err' => ''];
    }

    private static function now(): float
    {
        return hrtime(true) / 1e9;
    }
}

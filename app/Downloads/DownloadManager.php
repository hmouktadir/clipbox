<?php

namespace App\Downloads;

use App\Enums\DownloadStatus;
use App\Enums\ErrorCode;
use App\Enums\OutputFormat;
use App\Enums\VideoQuality;
use App\Exceptions\ApiException;
use App\Exceptions\InvalidStatusTransition;
use App\Jobs\ProcessDownload;
use App\Models\Download;
use App\Youtube\VideoAnalyzer;
use App\Youtube\VideoMetadata;
use App\Youtube\YoutubeUrl;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Actions sur les téléchargements demandées depuis l'API.
 */
final class DownloadManager
{
    /** Nouvelles tentatives quand le worker change le statut au même moment. */
    private const RACE_ATTEMPTS = 3;

    public function __construct(
        private readonly VideoAnalyzer $analyzer,
        private readonly DiskSpace $disk,
        private readonly DownloadWorkspace $workspace,
    ) {}

    /**
     * @throws ApiException|ValidationException
     */
    public function create(
        YoutubeUrl $url,
        OutputFormat $format,
        ?VideoQuality $quality,
        ?int $clipStart,
        ?int $clipEnd,
    ): Download {
        $this->ensureCapacity();

        $metadata = $this->analyzer->analyze($url);

        if (! in_array($format, $metadata->formats(), true)) {
            throw new ApiException(ErrorCode::FormatUnavailable, details: ['format' => $format->value]);
        }

        $quality = $format->supportsQuality() ? ($quality ?? VideoQuality::Best) : null;
        if ($quality !== null && ! in_array($quality, $metadata->qualities(), true)) {
            throw new ApiException(ErrorCode::FormatUnavailable, details: ['quality' => $quality->value]);
        }

        [$clipStart, $clipEnd] = $this->normalizeClip($clipStart, $clipEnd, $metadata);

        // Un extrait vidéo est réencodé : on enregistre la qualité réellement obtenue
        // (au plus 1080p, voir DownloadSpec) pour que la file l'affiche.
        if ($quality !== null && ($clipStart !== null || $clipEnd !== null)) {
            $quality = VideoQuality::forClip($quality);
        }

        $download = Download::create([
            'video_id' => $metadata->videoId,
            'source_url' => $metadata->sourceUrl(),
            'title' => $metadata->title,
            'channel' => $metadata->channel,
            'thumbnail_url' => $metadata->thumbnailUrl,
            'duration_seconds' => $metadata->durationSeconds,
            'format' => $format,
            'quality' => $quality,
            'clip_start' => $clipStart,
            'clip_end' => $clipEnd,
            'status' => DownloadStatus::Queued,
        ]);

        ProcessDownload::dispatch($download);

        return $download->refresh();
    }

    /**
     * Un téléchargement en file est annulé tout de suite ; un téléchargement
     * en cours reçoit une demande d'annulation que le worker applique.
     *
     * @return bool vrai si l'annulation est déjà effective
     *
     * @throws InvalidStatusTransition si le téléchargement est déjà terminé
     */
    public function cancel(Download $download): bool
    {
        for ($attempt = 1; $attempt <= self::RACE_ATTEMPTS; $attempt++) {
            $download->refresh();

            if ($download->status === DownloadStatus::Queued) {
                try {
                    $download->transitionTo(DownloadStatus::Cancelled, ['cancel_requested_at' => now()]);

                    return true;
                } catch (InvalidStatusTransition) {
                    continue; // Le worker vient de le démarrer.
                }
            }

            if ($download->status->isRunning()) {
                Download::query()
                    ->whereKey($download->id)
                    ->whereIn('status', DownloadStatus::values(DownloadStatus::running()))
                    ->whereNull('cancel_requested_at')
                    ->update(['cancel_requested_at' => now()]);

                $download->refresh();

                if ($download->status->isRunning() || $download->status === DownloadStatus::Cancelled) {
                    return $download->status === DownloadStatus::Cancelled;
                }

                continue; // Terminé ou en échec au même instant.
            }

            break;
        }

        throw InvalidStatusTransition::between($download->status, DownloadStatus::Cancelled);
    }

    /**
     * @throws ApiException|InvalidStatusTransition
     */
    public function retry(Download $download): Download
    {
        $download->refresh();

        if (! $download->status->isRetryable()) {
            throw InvalidStatusTransition::between($download->status, DownloadStatus::Queued);
        }

        $this->ensureCapacity();

        $download->transitionTo(DownloadStatus::Queued, [
            'progress' => null,
            'speed' => null,
            'eta_seconds' => null,
            'file_path' => null,
            'file_name' => null,
            'file_size' => null,
            'error_code' => null,
            'error_message' => null,
            'cancel_requested_at' => null,
            'started_at' => null,
            'completed_at' => null,
            'expires_at' => null,
        ]);

        ProcessDownload::dispatch($download);

        return $download;
    }

    /**
     * Supprime l'entrée et son fichier. Refusé pendant l'exécution : il faut
     * d'abord annuler (le worker doit arrêter yt-dlp et nettoyer).
     *
     * @throws ApiException INVALID_TRANSITION
     */
    public function delete(Download $download): void
    {
        $deleted = Download::query()
            ->whereKey($download->id)
            ->whereNotIn('status', DownloadStatus::values(DownloadStatus::running()))
            ->delete();

        if ($deleted === 0) {
            throw new ApiException(
                ErrorCode::InvalidTransition,
                'Ce téléchargement est en cours : annulez-le avant de le supprimer.',
            );
        }

        try {
            Storage::disk((string) config('clipbox.storage.disk'))->deleteDirectory(strtolower($download->id));
            $this->workspace->delete($download->id);
        } catch (Throwable $e) {
            // L'entrée est supprimée ; un fichier orphelin sera repris par le nettoyage.
            Log::warning('Fichier d\'un téléchargement supprimé non effacé.', [
                'download_id' => $download->id,
                'reason' => $e->getMessage(),
            ]);
        }
    }

    /**
     * @throws ApiException TOO_MANY_PENDING ou DISK_FULL
     */
    private function ensureCapacity(): void
    {
        $max = (int) config('clipbox.limits.max_pending_downloads');

        if (Download::query()->active()->count() >= $max) {
            throw new ApiException(ErrorCode::TooManyPending, details: ['max_pending' => $max]);
        }

        $this->disk->ensureAvailable();
    }

    /**
     * Vérifie l'extrait par rapport à la durée. Un extrait qui couvre toute
     * la vidéo n'en est pas un.
     *
     * @return array{0: int|null, 1: int|null}
     *
     * @throws ValidationException
     */
    private function normalizeClip(?int $start, ?int $end, VideoMetadata $metadata): array
    {
        if ($start === null && $end === null) {
            return [null, null];
        }

        $duration = $metadata->durationSeconds;
        $errors = [];

        if ($duration !== null && $start !== null && $start >= $duration) {
            $errors['clip_start'] = ['Le début de l\'extrait doit être avant la fin de la vidéo ('.TimeCode::format($duration).').'];
        }

        if ($duration !== null && $end !== null && $end > $duration) {
            $errors['clip_end'] = ['La fin de l\'extrait dépasse la durée de la vidéo ('.TimeCode::format($duration).').'];
        }

        if ($end !== null && $end <= ($start ?? 0)) {
            $errors['clip_end'] = ['La fin de l\'extrait doit être après son début.'];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $start = ($start ?? 0) === 0 ? null : $start;
        $end = $duration !== null && $end === $duration ? null : $end;

        return [$start, $end];
    }
}

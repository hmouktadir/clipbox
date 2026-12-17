<?php

namespace App\Http\Resources;

use App\Enums\DownloadStatus;
use App\Models\Download;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Jamais de chemin interne : seul file_name (nom proposé) est exposé.
 *
 * @property Download $resource
 */
class DownloadResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $download = $this->resource;
        $status = $download->status;
        $fileAvailable = $status === DownloadStatus::Completed && $download->file_path !== null;

        return [
            'id' => $download->id,
            'video_id' => $download->video_id,
            'source_url' => $download->source_url,
            'title' => $download->title,
            'channel' => $download->channel,
            'thumbnail_url' => $download->thumbnail_url,
            'duration_seconds' => $download->duration_seconds,
            'format' => $download->format->value,
            'format_label' => $download->format->label(),
            'quality' => $download->quality?->value,
            'clip_start' => $download->clip_start,
            'clip_end' => $download->clip_end,
            'status' => $status->value,
            'status_label' => $status->label(),
            'progress' => $download->progress,
            'speed' => $download->speed,
            'eta_seconds' => $download->eta_seconds,
            'file_name' => $download->file_name,
            'file_size' => $download->file_size,
            'error' => $download->error_code === null ? null : [
                'code' => $download->error_code->value,
                'message' => $download->error_message ?? $download->error_code->message(),
            ],
            'cancel_requested' => $download->isCancelRequested() && $status->isRunning(),
            'can_cancel' => $status->isActive(),
            'can_retry' => $status->isRetryable(),
            'can_delete' => ! $status->isRunning(),
            // Terminé mais sans fichier : supprimé par le nettoyage automatique.
            'file_available' => $fileAvailable,
            'download_url' => $fileAvailable ? route('downloads.file', $download, absolute: false) : null,
            'created_at' => $download->created_at->toIso8601String(),
            'started_at' => $download->started_at?->toIso8601String(),
            'completed_at' => $download->completed_at?->toIso8601String(),
            'expires_at' => $download->expires_at?->toIso8601String(),
        ];
    }
}

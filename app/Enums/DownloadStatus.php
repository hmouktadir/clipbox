<?php

namespace App\Enums;

enum DownloadStatus: string
{
    case Queued = 'queued';
    case Downloading = 'downloading';
    case Processing = 'processing';
    case Completed = 'completed';
    case Failed = 'failed';
    case Cancelled = 'cancelled';

    /**
     * Transitions autorisées. « Relancer » ramène un échec ou une annulation en file.
     *
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Queued => [self::Downloading, self::Failed, self::Cancelled],
            self::Downloading => [self::Processing, self::Failed, self::Cancelled],
            self::Processing => [self::Completed, self::Failed, self::Cancelled],
            self::Failed, self::Cancelled => [self::Queued],
            self::Completed => [],
        };
    }

    public function canTransitionTo(self $target): bool
    {
        return in_array($target, $this->allowedTransitions(), true);
    }

    /**
     * En file ou en cours de traitement par le worker.
     */
    public function isActive(): bool
    {
        return in_array($this, [self::Queued, self::Downloading, self::Processing], true);
    }

    /**
     * Un processus yt-dlp/FFmpeg peut être en train de tourner.
     */
    public function isRunning(): bool
    {
        return $this === self::Downloading || $this === self::Processing;
    }

    public function isTerminal(): bool
    {
        return ! $this->isActive();
    }

    public function isRetryable(): bool
    {
        return $this->canTransitionTo(self::Queued);
    }

    public function label(): string
    {
        return match ($this) {
            self::Queued => 'En attente',
            self::Downloading => 'Téléchargement',
            self::Processing => 'Traitement',
            self::Completed => 'Terminé',
            self::Failed => 'Échec',
            self::Cancelled => 'Annulé',
        };
    }

    /**
     * @return list<self>
     */
    public static function active(): array
    {
        return array_values(array_filter(self::cases(), fn (self $s) => $s->isActive()));
    }

    /**
     * @return list<self>
     */
    public static function running(): array
    {
        return array_values(array_filter(self::cases(), fn (self $s) => $s->isRunning()));
    }

    /**
     * @param  list<self>  $statuses
     * @return list<string>
     */
    public static function values(array $statuses): array
    {
        return array_map(fn (self $s) => $s->value, $statuses);
    }
}

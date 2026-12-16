<?php

namespace App\Downloads\Progress;

/**
 * Calcule la progression globale d'un téléchargement.
 *
 * Une vidéo MP4 est souvent faite de deux flux (vidéo puis audio), chacun
 * rapporté de 0 à 100 % : chaque flux compte pour une part égale. Le
 * pourcentage ne recule jamais et reste null tant qu'il est inconnu (cas
 * des extraits), ce qui donne une barre indéterminée.
 */
final class ProgressTracker
{
    private int $streams = 1;

    /** @var array<string, true> flux terminés */
    private array $finished = [];

    private ?float $percent = null;

    private ?int $speed = null;

    private ?int $eta = null;

    public function apply(ProgressEvent $event): void
    {
        if ($event->type === ProgressEvent::FORMAT && $event->formatId !== null) {
            $this->streams = max(1, count(explode('+', $event->formatId)));

            return;
        }

        if ($event->type !== ProgressEvent::DOWNLOAD) {
            return;
        }

        $stream = $event->formatId ?? '';

        if ($event->status === 'finished') {
            $this->finished[$stream] = true;
            $this->speed = null;
            $this->eta = null;
        } else {
            $this->speed = $event->speed === null ? null : (int) round($event->speed);
            $this->eta = $event->eta;
        }

        $done = min(count($this->finished), $this->streams);
        $fraction = isset($this->finished[$stream]) ? 0.0 : $event->fraction();

        if ($fraction === null && $done === 0) {
            return;
        }

        $percent = min(100.0, ($done + ($fraction ?? 0.0)) / $this->streams * 100);
        $this->percent = round(max($this->percent ?? 0.0, $percent), 1);
    }

    public function percent(): ?float
    {
        return $this->percent;
    }

    public function speed(): ?int
    {
        return $this->speed;
    }

    public function eta(): ?int
    {
        return $this->eta;
    }

    /**
     * @return array{progress: float|null, speed: int|null, eta_seconds: int|null}
     */
    public function snapshot(): array
    {
        return ['progress' => $this->percent, 'speed' => $this->speed, 'eta_seconds' => $this->eta];
    }
}

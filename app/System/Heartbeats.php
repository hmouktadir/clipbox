<?php

namespace App\System;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\Repository;

/**
 * Signaux de vie du worker et du planificateur, gardés dans le cache.
 *
 * Le worker signale sa présence à chaque tour de boucle de la file
 * (Queue::looping) et pendant un téléchargement (DownloadRunner) ; le
 * planificateur, à chaque minute. Les écritures sont espacées d'au moins
 * MIN_WRITE_INTERVAL secondes dans un même processus.
 */
class Heartbeats
{
    public const WORKER = 'worker';

    public const SCHEDULER = 'scheduler';

    /** Âge maximal d'un signal pour considérer le service actif, en secondes. */
    public const MAX_AGE = [
        // Boucle de la file : environ chaque seconde ; pendant un téléchargement : toutes les 5 s.
        self::WORKER => 45,
        // Le planificateur tourne chaque minute.
        self::SCHEDULER => 150,
    ];

    private const MIN_WRITE_INTERVAL = 5;

    /** @var array<string, int> dernière écriture par service, dans ce processus */
    private array $lastWrite = [];

    public function __construct(private readonly Repository $cache) {}

    public function beat(string $service): void
    {
        $now = CarbonImmutable::now()->getTimestamp();

        if (isset($this->lastWrite[$service]) && $now - $this->lastWrite[$service] < self::MIN_WRITE_INTERVAL) {
            return;
        }

        $this->cache->forever($this->key($service), $now);
        $this->lastWrite[$service] = $now;
    }

    public function lastSeen(string $service): ?CarbonImmutable
    {
        $timestamp = $this->cache->get($this->key($service));

        return is_int($timestamp) ? CarbonImmutable::createFromTimestamp($timestamp) : null;
    }

    public function isAlive(string $service): bool
    {
        $lastSeen = $this->lastSeen($service);

        return $lastSeen !== null && $lastSeen->getTimestamp() >= CarbonImmutable::now()->getTimestamp() - self::MAX_AGE[$service];
    }

    /**
     * @return array{alive: bool, last_seen_at: string|null}
     */
    public function state(string $service): array
    {
        return [
            'alive' => $this->isAlive($service),
            'last_seen_at' => $this->lastSeen($service)?->toIso8601String(),
        ];
    }

    private function key(string $service): string
    {
        return 'clipbox:heartbeat:'.$service;
    }
}

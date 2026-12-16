<?php

namespace App\Youtube;

use App\Enums\ErrorCode;
use App\Exceptions\ApiException;
use App\YtDlp\YtDlpClient;
use App\YtDlp\YtDlpException;
use Illuminate\Contracts\Cache\Repository as Cache;

/**
 * Analyse d'un lien : métadonnées mises en cache, puis contrôles métier
 * (direct, durée maximale, formats disponibles).
 *
 * Les contrôles s'appliquent aussi aux données en cache, pour suivre un
 * changement de configuration sans attendre l'expiration.
 */
final class VideoAnalyzer
{
    public function __construct(
        private readonly YtDlpClient $client,
        private readonly Cache $cache,
    ) {}

    /**
     * @throws ApiException|YtDlpException
     */
    public function analyze(YoutubeUrl $url): VideoMetadata
    {
        $metadata = $this->metadata($url);

        if ($metadata->isLive) {
            throw new ApiException(ErrorCode::LiveNotSupported);
        }

        $maxDuration = (int) config('clipbox.limits.max_duration_seconds');
        if ($metadata->durationSeconds !== null && $metadata->durationSeconds > $maxDuration) {
            throw new ApiException(ErrorCode::DurationExceeded, details: [
                'duration_seconds' => $metadata->durationSeconds,
                'max_duration_seconds' => $maxDuration,
            ]);
        }

        if ($metadata->formats() === []) {
            throw new ApiException(ErrorCode::FormatUnavailable);
        }

        return $metadata;
    }

    private function metadata(YoutubeUrl $url): VideoMetadata
    {
        $key = 'clipbox:video-metadata:'.$url->videoId;

        $cached = $this->cache->get($key);
        if (is_array($cached)) {
            return VideoMetadata::fromArray($cached);
        }

        $metadata = $this->client->fetchMetadata($url);

        // Un direct change d'état rapidement : on ne le garde pas en cache.
        if (! $metadata->isLive) {
            $this->cache->put($key, $metadata->toArray(), (int) config('clipbox.limits.metadata_cache_seconds'));
        }

        return $metadata;
    }
}

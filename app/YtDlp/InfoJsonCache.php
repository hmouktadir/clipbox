<?php

namespace App\YtDlp;

use Illuminate\Contracts\Cache\Repository as Cache;
use JsonException;

/**
 * Réponse brute de l'analyse yt-dlp (« --dump-single-json »), gardée aussi
 * longtemps que les métadonnées.
 *
 * Le worker la redonne à yt-dlp (« --load-info-json ») : le téléchargement
 * démarre sans réinterroger YouTube, ce qui fait gagner plusieurs secondes.
 * Passé ce délai, ou si la réponse ne correspond pas à la vidéo, le
 * téléchargement repart du lien comme avant.
 */
final class InfoJsonCache
{
    /** Au-delà, la réponse n'est pas gardée (vidéo très longue aux formats innombrables). */
    public const MAX_BYTES = 8 * 1024 * 1024;

    public function __construct(private readonly Cache $cache) {}

    public function put(string $videoId, string $json): void
    {
        if (strlen($json) > self::MAX_BYTES) {
            return;
        }

        $this->cache->put($this->key($videoId), $json, (int) config('clipbox.limits.metadata_cache_seconds'));
    }

    /**
     * Réponse gardée pour cette vidéo, seulement si c'est un objet JSON dont
     * l'identifiant est bien celui demandé.
     */
    public function get(string $videoId): ?string
    {
        $json = $this->cache->get($this->key($videoId));
        if (! is_string($json)) {
            return null;
        }

        try {
            $data = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        return is_array($data) && ($data['id'] ?? null) === $videoId ? $json : null;
    }

    public function forget(string $videoId): void
    {
        $this->cache->forget($this->key($videoId));
    }

    private function key(string $videoId): string
    {
        return 'clipbox:video-info:'.$videoId;
    }
}

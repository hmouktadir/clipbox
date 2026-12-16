<?php

namespace Tests\Support;

use App\Youtube\VideoMetadata;
use App\Youtube\YoutubeUrl;
use App\YtDlp\YtDlpClient;
use App\YtDlp\YtDlpException;

/**
 * Simulation de yt-dlp : renvoie des métadonnées prévues ou lève une erreur.
 */
final class FakeYtDlpClient implements YtDlpClient
{
    /** @var list<string> identifiants demandés, dans l'ordre */
    public array $requested = [];

    private ?YtDlpException $failure = null;

    /** @param array<string, mixed> $overrides */
    public function __construct(private array $overrides = []) {}

    /**
     * @param  array<string, mixed>  $overrides  champs de VideoMetadata::toArray()
     */
    public function returning(array $overrides): self
    {
        $this->overrides = $overrides;
        $this->failure = null;

        return $this;
    }

    public function failingWith(YtDlpException $failure): self
    {
        $this->failure = $failure;

        return $this;
    }

    public function fetchMetadata(YoutubeUrl $url): VideoMetadata
    {
        $this->requested[] = $url->videoId;

        if ($this->failure !== null) {
            throw $this->failure;
        }

        return VideoMetadata::fromArray($this->overrides + self::metadata($url->videoId));
    }

    /**
     * @return array<string, mixed>
     */
    public static function metadata(string $videoId = 'dQw4w9WgXcQ'): array
    {
        return [
            'video_id' => $videoId,
            'title' => 'Ma vidéo de test',
            'channel' => 'Ma chaîne',
            'duration_seconds' => 212,
            'thumbnail_url' => 'https://i.ytimg.com/vi/'.$videoId.'/hqdefault.jpg',
            'max_height' => 1080,
            'has_audio' => true,
            'is_live' => false,
        ];
    }
}

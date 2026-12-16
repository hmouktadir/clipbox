<?php

namespace App\Youtube;

use App\Enums\OutputFormat;
use App\Enums\VideoQuality;
use UnexpectedValueException;

/**
 * Informations d'une vidéo utiles à ClipBox, extraites du JSON de yt-dlp.
 *
 * Seules des valeurs simples sont conservées (mise en cache sous forme de
 * tableau) ; les formats et qualités proposés en sont déduits.
 */
final class VideoMetadata
{
    /** Longueur des colonnes texte de la table downloads. */
    private const MAX_TEXT_LENGTH = 255;

    /** Statuts yt-dlp d'un direct en cours, à venir ou pas encore traité. */
    private const LIVE_STATUSES = ['is_live', 'is_upcoming', 'post_live'];

    public function __construct(
        public readonly string $videoId,
        public readonly string $title,
        public readonly ?string $channel,
        public readonly ?int $durationSeconds,
        public readonly string $thumbnailUrl,
        public readonly ?int $maxHeight,
        public readonly bool $hasAudio,
        public readonly bool $isLive,
    ) {}

    /**
     * @param  array<mixed>  $data  JSON de « yt-dlp --dump-single-json »
     *
     * @throws UnexpectedValueException si le JSON ne décrit pas une vidéo exploitable
     */
    public static function fromYtDlp(array $data): self
    {
        $id = $data['id'] ?? null;
        if (! is_string($id) || ! YoutubeUrl::isValidId($id)) {
            throw new UnexpectedValueException('Identifiant de vidéo absent ou invalide.');
        }

        if (($data['_type'] ?? 'video') !== 'video') {
            throw new UnexpectedValueException('Le résultat ne décrit pas une vidéo unique.');
        }

        $title = self::cleanText($data['title'] ?? null);
        if ($title === null) {
            throw new UnexpectedValueException('Titre absent.');
        }

        [$maxHeight, $hasAudio] = self::inspectFormats($data['formats'] ?? []);

        return new self(
            videoId: $id,
            title: $title,
            channel: self::cleanText($data['channel'] ?? null) ?? self::cleanText($data['uploader'] ?? null),
            durationSeconds: self::duration($data['duration'] ?? null),
            thumbnailUrl: self::thumbnail($data['thumbnail'] ?? null, $id),
            maxHeight: $maxHeight,
            hasAudio: $hasAudio,
            isLive: ($data['is_live'] ?? false) === true
                || in_array($data['live_status'] ?? null, self::LIVE_STATUSES, true),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'video_id' => $this->videoId,
            'title' => $this->title,
            'channel' => $this->channel,
            'duration_seconds' => $this->durationSeconds,
            'thumbnail_url' => $this->thumbnailUrl,
            'max_height' => $this->maxHeight,
            'has_audio' => $this->hasAudio,
            'is_live' => $this->isLive,
        ];
    }

    /**
     * @param  array<string, mixed>  $data  résultat de toArray()
     */
    public static function fromArray(array $data): self
    {
        return new self(
            videoId: $data['video_id'],
            title: $data['title'],
            channel: $data['channel'],
            durationSeconds: $data['duration_seconds'],
            thumbnailUrl: $data['thumbnail_url'],
            maxHeight: $data['max_height'],
            hasAudio: $data['has_audio'],
            isLive: $data['is_live'],
        );
    }

    public function sourceUrl(): string
    {
        return YoutubeUrl::fromVideoId($this->videoId)->canonical();
    }

    /**
     * Formats de sortie réalisables : MP4 s'il existe une piste vidéo,
     * MP3 et M4A s'il existe une piste audio.
     *
     * @return list<OutputFormat>
     */
    public function formats(): array
    {
        return array_values(array_filter(
            OutputFormat::cases(),
            fn (OutputFormat $format) => $format->isAudio() ? $this->hasAudio : $this->maxHeight !== null,
        ));
    }

    /**
     * Qualités vidéo proposées : « meilleure » dès qu'il y a de la vidéo, puis
     * chaque palier que la meilleure résolution disponible atteint.
     *
     * @return list<VideoQuality>
     */
    public function qualities(): array
    {
        if ($this->maxHeight === null) {
            return [];
        }

        return array_values(array_filter(
            VideoQuality::cases(),
            fn (VideoQuality $quality) => $quality->maxHeight() === null || $this->maxHeight >= $quality->maxHeight(),
        ));
    }

    /**
     * @return array{0: int|null, 1: bool} hauteur vidéo maximale, présence d'audio
     */
    private static function inspectFormats(mixed $formats): array
    {
        $maxHeight = null;
        $hasAudio = false;

        foreach (is_array($formats) ? $formats : [] as $format) {
            // Les storyboards (images) ont vcodec et acodec à « none ».
            if (! is_array($format) || ($format['ext'] ?? null) === 'mhtml') {
                continue;
            }

            $vcodec = $format['vcodec'] ?? null;
            $height = $format['height'] ?? null;
            if (is_string($vcodec) && $vcodec !== 'none' && is_int($height) && $height > 0) {
                $maxHeight = max($maxHeight ?? 0, $height);
            }

            $acodec = $format['acodec'] ?? null;
            if (is_string($acodec) && $acodec !== 'none') {
                $hasAudio = true;
            }
        }

        return [$maxHeight, $hasAudio];
    }

    private static function duration(mixed $value): ?int
    {
        return (is_int($value) || is_float($value)) && $value >= 0 ? (int) round($value) : null;
    }

    /**
     * N'accepte qu'une miniature HTTPS servie par YouTube (ytimg.com) ;
     * sinon reconstruit l'adresse standard depuis l'identifiant.
     */
    private static function thumbnail(mixed $value, string $videoId): string
    {
        $fallback = 'https://i.ytimg.com/vi/'.$videoId.'/hqdefault.jpg';

        if (! is_string($value) || strlen($value) > self::MAX_TEXT_LENGTH || preg_match('/[^\x21-\x7E]/', $value) === 1) {
            return $fallback;
        }

        $parts = parse_url($value);
        $host = strtolower(is_array($parts) ? ($parts['host'] ?? '') : '');

        $trusted = is_array($parts)
            && strtolower($parts['scheme'] ?? '') === 'https'
            && ! isset($parts['user'])
            && ! isset($parts['port'])
            && ($host === 'ytimg.com' || str_ends_with($host, '.ytimg.com'));

        return $trusted ? $value : $fallback;
    }

    private static function cleanText(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        // Caractères de contrôle et de forçage de direction (usurpation d'affichage).
        $text = trim((string) preg_replace('/[\p{Cc}\x{202A}-\x{202E}\x{2066}-\x{2069}]+/u', ' ', $value));

        return $text === '' ? null : mb_substr($text, 0, self::MAX_TEXT_LENGTH);
    }
}

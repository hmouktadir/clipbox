<?php

namespace App\Youtube;

use App\Enums\ErrorCode;
use App\Exceptions\ApiException;
use InvalidArgumentException;

/**
 * Lien de vidéo YouTube validé, réduit à son identifiant.
 *
 * Seuls les hôtes de la liste blanche et le schéma HTTPS sont acceptés.
 * L'URL saisie n'est jamais conservée : yt-dlp reçoit uniquement l'URL
 * canonique reconstruite depuis l'identifiant (voir canonical()).
 */
final class YoutubeUrl
{
    public const MAX_LENGTH = 2048;

    private const HOSTS = [
        'youtube.com',
        'www.youtube.com',
        'm.youtube.com',
        'music.youtube.com',
        'youtu.be',
    ];

    private const ID_PATTERN = '/^[A-Za-z0-9_-]{11}$/';

    /** Chemins du type /<préfixe>/<id> acceptés sur youtube.com. */
    private const PATH_PATTERN = '#^/(?:shorts|embed|live|v)/([^/]+)/?$#';

    private function __construct(public readonly string $videoId) {}

    /**
     * @throws ApiException INVALID_URL si le lien n'est pas un lien de vidéo YouTube valide
     */
    public static function parse(string $input): self
    {
        return self::tryParse($input) ?? throw new ApiException(
            ErrorCode::InvalidUrl,
            details: ['fields' => ['url' => [ErrorCode::InvalidUrl->message()]]],
        );
    }

    public static function tryParse(string $input): ?self
    {
        // Espaces et sauts de ligne autour d'un copier-coller ; pas l'octet nul.
        $url = trim($input, " \t\r\n");

        // ASCII imprimable uniquement : ni espace, ni caractère de contrôle, ni
        // caractère Unicode (homographes), et pas de barre oblique inverse que
        // certains analyseurs traitent comme « / ».
        if ($url === '' || strlen($url) > self::MAX_LENGTH || preg_match('/[^\x21-\x7E]|\\\\/', $url) === 1) {
            return null;
        }

        $parts = parse_url($url);
        if ($parts === false) {
            return null;
        }

        $scheme = strtolower($parts['scheme'] ?? '');
        $host = strtolower($parts['host'] ?? '');

        if ($scheme !== 'https'
            || ! in_array($host, self::HOSTS, true)
            || isset($parts['user'])
            || isset($parts['pass'])
            || (isset($parts['port']) && $parts['port'] !== 443)) {
            return null;
        }

        $id = self::extractId($host, $parts['path'] ?? '/', $parts['query'] ?? '');

        return $id !== null && self::isValidId($id) ? new self($id) : null;
    }

    public static function fromVideoId(string $videoId): self
    {
        if (! self::isValidId($videoId)) {
            throw new InvalidArgumentException('Identifiant de vidéo YouTube invalide.');
        }

        return new self($videoId);
    }

    public static function isValidId(string $videoId): bool
    {
        return preg_match(self::ID_PATTERN, $videoId) === 1;
    }

    /**
     * URL reconstruite depuis l'identifiant : la seule transmise à yt-dlp.
     */
    public function canonical(): string
    {
        return 'https://www.youtube.com/watch?v='.$this->videoId;
    }

    private static function extractId(string $host, string $path, string $query): ?string
    {
        if ($host === 'youtu.be') {
            return preg_match('#^/([^/]+)/?$#', $path, $m) === 1 ? $m[1] : null;
        }

        if ($path === '/watch' || $path === '/watch/') {
            parse_str($query, $params);

            return isset($params['v']) && is_string($params['v']) ? $params['v'] : null;
        }

        return preg_match(self::PATH_PATTERN, $path, $m) === 1 ? $m[1] : null;
    }
}

<?php

namespace App\Downloads\Progress;

/**
 * Évènement lu dans la sortie de yt-dlp (lignes préfixées « CLIPBOX_ »).
 */
final class ProgressEvent
{
    public const DOWNLOAD = 'download';

    public const POSTPROCESS = 'postprocess';

    public const FORMAT = 'format';

    public const FILE = 'file';

    private function __construct(
        public readonly string $type,
        public readonly ?string $status = null,
        public readonly ?int $downloadedBytes = null,
        public readonly ?int $totalBytes = null,
        public readonly ?float $speed = null,
        public readonly ?int $eta = null,
        public readonly ?int $fragmentIndex = null,
        public readonly ?int $fragmentCount = null,
        public readonly ?string $formatId = null,
        public readonly ?string $postprocessor = null,
        public readonly ?string $path = null,
    ) {}

    public static function download(
        string $status,
        ?int $downloadedBytes,
        ?int $totalBytes,
        ?float $speed,
        ?int $eta,
        ?int $fragmentIndex,
        ?int $fragmentCount,
        ?string $formatId,
    ): self {
        return new self(self::DOWNLOAD, $status, $downloadedBytes, $totalBytes, $speed, $eta, $fragmentIndex, $fragmentCount, $formatId);
    }

    public static function postprocess(string $status, ?string $postprocessor): self
    {
        return new self(self::POSTPROCESS, $status, postprocessor: $postprocessor);
    }

    public static function format(string $formatId): self
    {
        return new self(self::FORMAT, formatId: $formatId);
    }

    public static function file(string $path): self
    {
        return new self(self::FILE, path: $path);
    }

    /**
     * Avancement du flux en cours, de 0 à 1 ; null si inconnu.
     */
    public function fraction(): ?float
    {
        if ($this->status === 'finished') {
            return 1.0;
        }

        if ($this->totalBytes !== null && $this->totalBytes > 0 && $this->downloadedBytes !== null) {
            return min(1.0, max(0.0, $this->downloadedBytes / $this->totalBytes));
        }

        if ($this->fragmentCount !== null && $this->fragmentCount > 0 && $this->fragmentIndex !== null) {
            return min(1.0, max(0.0, $this->fragmentIndex / $this->fragmentCount));
        }

        return null;
    }
}

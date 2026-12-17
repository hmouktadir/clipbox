<?php

namespace App\YtDlp;

use App\Enums\ErrorCode;
use App\Process\ChildEnvironment;
use App\Youtube\VideoMetadata;
use App\Youtube\YoutubeUrl;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use JsonException;
use UnexpectedValueException;

/**
 * Implémentation de YtDlpClient qui lance l'exécutable yt-dlp.
 *
 * Le timeout repose sur le processus (pas de pcntl sous Windows) ; à
 * l'expiration, Symfony Process arrête yt-dlp et ses enfants.
 */
final class ProcessYtDlpClient implements YtDlpClient
{
    /** Taille maximale de la sortie d'erreur recopiée dans les journaux. */
    private const LOGGED_OUTPUT_LENGTH = 4000;

    public function __construct(
        private readonly BinaryLocator $binaries,
        private readonly YtDlpCommandBuilder $builder,
        private readonly YtDlpErrorClassifier $classifier,
        private readonly InfoJsonCache $infoJson,
    ) {}

    public function fetchMetadata(YoutubeUrl $url): VideoMetadata
    {
        $command = $this->builder->metadata($this->binaries->ytDlp(), $url);
        $context = ['video_id' => $url->videoId];

        try {
            $result = Process::env(ChildEnvironment::variables())
                ->timeout((int) config('clipbox.limits.analyze_timeout_seconds'))
                ->run($command);
        } catch (ProcessTimedOutException $e) {
            Log::warning('Analyse yt-dlp interrompue : délai dépassé.', $context);

            throw new YtDlpException(ErrorCode::Timeout, $e);
        }

        if (! $result->successful()) {
            $code = $this->classifier->classify($result->errorOutput(), ErrorCode::AnalysisFailed);

            Log::warning('Analyse yt-dlp en échec.', $context + [
                'exit_code' => $result->exitCode(),
                'error_code' => $code->value,
                'stderr' => mb_substr($result->errorOutput(), -self::LOGGED_OUTPUT_LENGTH),
            ]);

            throw new YtDlpException($code);
        }

        try {
            $data = json_decode($result->output(), true, flags: JSON_THROW_ON_ERROR);
            if (! is_array($data)) {
                throw new UnexpectedValueException('La sortie n\'est pas un objet JSON.');
            }

            $metadata = VideoMetadata::fromYtDlp($data);
            if ($metadata->videoId !== $url->videoId) {
                throw new UnexpectedValueException('La vidéo renvoyée ne correspond pas à la vidéo demandée.');
            }
        } catch (JsonException|UnexpectedValueException $e) {
            Log::warning('Réponse yt-dlp inexploitable.', $context + ['reason' => $e->getMessage()]);

            throw new YtDlpException(ErrorCode::AnalysisFailed, $e);
        }

        // Réutilisée par le téléchargement (sauf un direct, qui change d'état rapidement).
        if (! $metadata->isLive) {
            $this->infoJson->put($url->videoId, $result->output());
        }

        return $metadata;
    }
}

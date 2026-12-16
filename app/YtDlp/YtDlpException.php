<?php

namespace App\YtDlp;

use App\Enums\ErrorCode;
use App\Exceptions\ApiException;
use Throwable;

/**
 * Échec d'un appel à yt-dlp, déjà classé en ErrorCode.
 *
 * Le message reste le message français du code : la sortie brute de yt-dlp
 * est journalisée côté serveur, jamais renvoyée au navigateur.
 */
final class YtDlpException extends ApiException
{
    public function __construct(ErrorCode $errorCode, ?Throwable $previous = null)
    {
        parent::__construct($errorCode, previous: $previous);
    }
}

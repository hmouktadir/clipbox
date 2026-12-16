<?php

namespace App\Exceptions;

use App\Enums\ErrorCode;
use RuntimeException;
use Throwable;

/**
 * Erreur métier destinée au navigateur, rendue au format
 * { "error": { "code", "message", "details" } }.
 *
 * Le message doit être en français et ne jamais contenir de chemin ni de trace.
 */
class ApiException extends RuntimeException
{
    /**
     * @param  array<string, mixed>  $details
     */
    public function __construct(
        public readonly ErrorCode $errorCode,
        ?string $message = null,
        public readonly array $details = [],
        public readonly ?int $status = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message ?? $errorCode->message(), 0, $previous);
    }

    public function httpStatus(): int
    {
        return $this->status ?? $this->errorCode->httpStatus();
    }
}

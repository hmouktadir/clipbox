<?php

namespace App\Exceptions;

use App\Enums\DownloadStatus;
use App\Enums\ErrorCode;

class InvalidStatusTransition extends ApiException
{
    public static function between(DownloadStatus $from, DownloadStatus $to): self
    {
        return new self(
            ErrorCode::InvalidTransition,
            sprintf(
                'Impossible de passer de « %s » à « %s ».',
                $from->label(),
                $to->label(),
            ),
            ['from' => $from->value, 'to' => $to->value],
        );
    }
}

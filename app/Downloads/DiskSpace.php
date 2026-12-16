<?php

namespace App\Downloads;

use App\Enums\ErrorCode;
use App\Exceptions\ApiException;

/**
 * Contrôle de l'espace libre sur le volume qui reçoit les téléchargements.
 */
class DiskSpace
{
    /**
     * @throws ApiException DISK_FULL
     */
    public function ensureAvailable(): void
    {
        $free = $this->freeBytes();
        $minimum = (int) config('clipbox.limits.min_free_disk_mb') * 1024 * 1024;

        if ($free !== null && $free < $minimum) {
            throw new ApiException(ErrorCode::DiskFull, details: [
                'free_mb' => intdiv($free, 1024 * 1024),
                'required_mb' => (int) config('clipbox.limits.min_free_disk_mb'),
            ]);
        }
    }

    /**
     * Octets libres ; null si la mesure est impossible.
     */
    public function freeBytes(): ?int
    {
        $free = @disk_free_space(storage_path('app'));

        return $free === false ? null : (int) $free;
    }
}

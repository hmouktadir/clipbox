<?php

namespace App\Http\Resources;

use App\Enums\OutputFormat;
use App\Enums\VideoQuality;
use App\Youtube\VideoMetadata;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property VideoMetadata $resource
 */
class VideoMetadataResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $metadata = $this->resource;

        return [
            'video_id' => $metadata->videoId,
            'source_url' => $metadata->sourceUrl(),
            'title' => $metadata->title,
            'channel' => $metadata->channel,
            'duration_seconds' => $metadata->durationSeconds,
            'thumbnail_url' => $metadata->thumbnailUrl,
            'max_height' => $metadata->maxHeight,
            'formats' => array_map(
                fn (OutputFormat $format) => ['value' => $format->value, 'label' => $format->label()],
                $metadata->formats(),
            ),
            'qualities' => array_map(
                fn (VideoQuality $quality) => ['value' => $quality->value, 'label' => $quality->label()],
                $metadata->qualities(),
            ),
        ];
    }
}

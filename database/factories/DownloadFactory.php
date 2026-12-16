<?php

namespace Database\Factories;

use App\Enums\DownloadStatus;
use App\Enums\OutputFormat;
use App\Enums\VideoQuality;
use App\Models\Download;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Download>
 */
class DownloadFactory extends Factory
{
    protected $model = Download::class;

    public function definition(): array
    {
        $videoId = Str::random(11);

        return [
            'video_id' => $videoId,
            'source_url' => 'https://www.youtube.com/watch?v='.$videoId,
            'title' => fake()->sentence(4),
            'channel' => fake()->company(),
            'thumbnail_url' => 'https://i.ytimg.com/vi/'.$videoId.'/hqdefault.jpg',
            'duration_seconds' => fake()->numberBetween(30, 1800),
            'format' => OutputFormat::Mp4,
            'quality' => VideoQuality::P720,
            'status' => DownloadStatus::Queued,
        ];
    }

    public function status(DownloadStatus $status): static
    {
        return $this->state(fn () => ['status' => $status]);
    }

    public function audio(OutputFormat $format = OutputFormat::Mp3): static
    {
        return $this->state(fn () => ['format' => $format, 'quality' => null]);
    }

    public function completed(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => DownloadStatus::Completed,
            'progress' => 100.0,
            'started_at' => now()->subMinute(),
            'completed_at' => now(),
            'file_path' => Str::ulid().'/video.mp4',
            'file_name' => 'video.mp4',
            'file_size' => 1024,
        ]);
    }
}

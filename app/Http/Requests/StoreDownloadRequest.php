<?php

namespace App\Http\Requests;

use App\Downloads\TimeCode;
use App\Enums\OutputFormat;
use App\Enums\VideoQuality;
use App\Exceptions\ApiException;
use App\Youtube\YoutubeUrl;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreDownloadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $timeCode = function (string $attribute, mixed $value, Closure $fail): void {
            if (is_string($value) && TimeCode::parse($value) === null) {
                $fail('Format attendu : mm:ss ou hh:mm:ss.');
            }
        };

        return [
            'url' => ['required', 'string', 'max:'.YoutubeUrl::MAX_LENGTH],
            'format' => ['required', 'string', Rule::enum(OutputFormat::class)],
            'quality' => ['nullable', 'string', Rule::enum(VideoQuality::class)],
            'clip_start' => ['nullable', 'string', 'max:8', $timeCode],
            'clip_end' => ['nullable', 'string', 'max:8', $timeCode],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'url.required' => 'Collez le lien d\'une vidéo YouTube.',
            'url.string' => 'Le lien doit être un texte.',
            'url.max' => 'Ce lien est trop long.',
            'format.required' => 'Choisissez un format.',
            'format.string' => 'Format inconnu.',
            'format.enum' => 'Format inconnu : choisissez MP4, MP3 ou M4A.',
            'quality.string' => 'Qualité inconnue.',
            'quality.enum' => 'Qualité inconnue.',
            'clip_start.string' => 'Format attendu : mm:ss ou hh:mm:ss.',
            'clip_start.max' => 'Format attendu : mm:ss ou hh:mm:ss.',
            'clip_end.string' => 'Format attendu : mm:ss ou hh:mm:ss.',
            'clip_end.max' => 'Format attendu : mm:ss ou hh:mm:ss.',
        ];
    }

    /**
     * @throws ApiException INVALID_URL
     */
    public function youtubeUrl(): YoutubeUrl
    {
        return YoutubeUrl::parse($this->validated('url'));
    }

    public function outputFormat(): OutputFormat
    {
        return OutputFormat::from($this->validated('format'));
    }

    public function quality(): ?VideoQuality
    {
        $value = $this->validated('quality');

        return is_string($value) ? VideoQuality::from($value) : null;
    }

    public function clipStart(): ?int
    {
        return $this->timeCode('clip_start');
    }

    public function clipEnd(): ?int
    {
        return $this->timeCode('clip_end');
    }

    private function timeCode(string $key): ?int
    {
        $value = $this->validated($key);

        return is_string($value) && trim($value) !== '' ? TimeCode::parse($value) : null;
    }
}

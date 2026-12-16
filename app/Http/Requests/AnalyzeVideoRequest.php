<?php

namespace App\Http\Requests;

use App\Exceptions\ApiException;
use App\Youtube\YoutubeUrl;
use Illuminate\Foundation\Http\FormRequest;

class AnalyzeVideoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'url' => ['required', 'string', 'max:'.YoutubeUrl::MAX_LENGTH],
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
        ];
    }

    /**
     * @throws ApiException INVALID_URL
     */
    public function youtubeUrl(): YoutubeUrl
    {
        return YoutubeUrl::parse($this->validated('url'));
    }
}

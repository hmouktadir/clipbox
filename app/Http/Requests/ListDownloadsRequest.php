<?php

namespace App\Http\Requests;

use App\Enums\DownloadStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Filtres de la liste des téléchargements.
 *
 * status : « active » (en file ou en cours), « finished » (terminés, en échec
 * ou annulés) ou un statut précis. q : recherche dans le titre, la chaîne ou l’identifiant.
 */
class ListDownloadsRequest extends FormRequest
{
    public const ACTIVE = 'active';

    public const FINISHED = 'finished';

    public const MAX_PER_PAGE = 50;

    public const DEFAULT_PER_PAGE = 20;

    public const MAX_SEARCH_LENGTH = 100;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'status' => ['nullable', 'string', Rule::in([self::ACTIVE, self::FINISHED, ...DownloadStatus::values(DownloadStatus::cases())])],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_PER_PAGE],
            'page' => ['nullable', 'integer', 'min:1'],
            'q' => ['nullable', 'string', 'max:'.self::MAX_SEARCH_LENGTH],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'status.string' => 'Filtre de statut inconnu.',
            'status.in' => 'Filtre de statut inconnu.',
            'per_page.integer' => 'Le nombre par page doit être un entier.',
            'per_page.min' => 'Le nombre par page doit être au moins 1.',
            'per_page.max' => 'Le nombre par page ne peut pas dépasser '.self::MAX_PER_PAGE.'.',
            'page.integer' => 'Le numéro de page doit être un entier.',
            'page.min' => 'Le numéro de page doit être au moins 1.',
            'q.string' => 'La recherche doit être un texte.',
            'q.max' => 'La recherche ne peut pas dépasser '.self::MAX_SEARCH_LENGTH.' caractères.',
        ];
    }

    /**
     * Statuts à afficher ; null = tous.
     *
     * @return list<DownloadStatus>|null
     */
    public function statuses(): ?array
    {
        $value = $this->validated('status');

        return match ($value) {
            null => null,
            self::ACTIVE => DownloadStatus::active(),
            self::FINISHED => array_values(array_filter(DownloadStatus::cases(), fn (DownloadStatus $s) => $s->isTerminal())),
            default => [DownloadStatus::from($value)],
        };
    }

    /**
     * La file active se lit dans l'ordre d'arrivée ; le reste, du plus récent au plus ancien.
     */
    public function oldestFirst(): bool
    {
        return $this->validated('status') === self::ACTIVE;
    }

    /**
     * Texte recherché (titre, chaîne ou identifiant de la vidéo) ; null = aucun.
     */
    public function search(): ?string
    {
        $value = $this->validated('q');
        $value = is_string($value) ? trim($value) : '';

        return $value === '' ? null : $value;
    }

    public function perPage(): int
    {
        $value = $this->validated('per_page');

        return $value === null ? self::DEFAULT_PER_PAGE : (int) $value;
    }
}

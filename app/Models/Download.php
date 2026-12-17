<?php

namespace App\Models;

use App\Enums\DownloadStatus;
use App\Enums\ErrorCode;
use App\Enums\OutputFormat;
use App\Enums\VideoQuality;
use App\Exceptions\InvalidStatusTransition;
use Database\Factories\DownloadFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $video_id
 * @property string $source_url
 * @property string $title
 * @property string|null $channel
 * @property string|null $thumbnail_url
 * @property int|null $duration_seconds
 * @property OutputFormat $format
 * @property VideoQuality|null $quality
 * @property int|null $clip_start
 * @property int|null $clip_end
 * @property DownloadStatus $status
 * @property float|null $progress
 * @property int|null $speed
 * @property int|null $eta_seconds
 * @property string|null $file_path
 * @property string|null $file_name
 * @property int|null $file_size
 * @property ErrorCode|null $error_code
 * @property string|null $error_message
 * @property Carbon|null $cancel_requested_at
 * @property Carbon|null $started_at
 * @property Carbon|null $completed_at
 * @property Carbon|null $expires_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class Download extends Model
{
    /** @use HasFactory<DownloadFactory> */
    use HasFactory;

    use HasUlids;

    protected $fillable = [
        'video_id',
        'source_url',
        'title',
        'channel',
        'thumbnail_url',
        'duration_seconds',
        'format',
        'quality',
        'clip_start',
        'clip_end',
        'status',
    ];

    /**
     * Le chemin interne ne doit jamais quitter le serveur.
     */
    protected $hidden = ['file_path'];

    protected $attributes = [
        'status' => 'queued',
    ];

    protected function casts(): array
    {
        return [
            'status' => DownloadStatus::class,
            'format' => OutputFormat::class,
            'quality' => VideoQuality::class,
            'error_code' => ErrorCode::class,
            'duration_seconds' => 'integer',
            'clip_start' => 'integer',
            'clip_end' => 'integer',
            'progress' => 'float',
            'speed' => 'integer',
            'eta_seconds' => 'integer',
            'file_size' => 'integer',
            'cancel_requested_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // Filet de sécurité : même un save() direct ne peut pas faire une transition invalide.
        static::updating(function (Download $download): void {
            if (! $download->isDirty('status')) {
                return;
            }

            $from = DownloadStatus::from((string) $download->getRawOriginal('status'));

            if (! $from->canTransitionTo($download->status)) {
                throw InvalidStatusTransition::between($from, $download->status);
            }
        });
    }

    /**
     * Change le statut de façon atomique : la mise à jour n'a lieu que si le statut
     * en base est toujours celui que ce modèle connaît. Une course (annulation
     * pendant que le worker démarre, par exemple) lève donc une exception au lieu
     * d'écraser l'autre écriture.
     *
     * @param  array<string, mixed>  $attributes
     *
     * @throws InvalidStatusTransition
     */
    public function transitionTo(DownloadStatus $target, array $attributes = []): static
    {
        $from = $this->status;

        if (! $from->canTransitionTo($target)) {
            throw InvalidStatusTransition::between($from, $target);
        }

        $this->forceFill($attributes);
        $this->status = $target;
        $this->updateTimestamps();

        $affected = static::query()
            ->toBase()
            ->where($this->getKeyName(), $this->getKey())
            ->where('status', $from->value)
            ->update($this->getDirty());

        if ($affected === 0) {
            $this->refresh();

            throw InvalidStatusTransition::between($this->status, $target);
        }

        $this->syncOriginal();

        return $this;
    }

    /**
     * Passe en échec si le téléchargement est encore actif ; sans effet sinon
     * (déjà terminé, annulé, supprimé ou modifié entre-temps).
     *
     * @return bool vrai si l'échec a été enregistré
     */
    public function markFailed(ErrorCode $code, ?string $message = null): bool
    {
        try {
            $this->refresh();

            if (! $this->status->isActive()) {
                return false;
            }

            $this->transitionTo(DownloadStatus::Failed, [
                'error_code' => $code,
                'error_message' => $message ?? $code->message(),
                'speed' => null,
                'eta_seconds' => null,
            ]);

            return true;
        } catch (InvalidStatusTransition|ModelNotFoundException) {
            return false;
        }
    }

    public function isClip(): bool
    {
        return $this->clip_start !== null || $this->clip_end !== null;
    }

    public function isCancelRequested(): bool
    {
        return $this->cancel_requested_at !== null;
    }

    /**
     * @param  Builder<Download>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->whereIn('status', array_map(fn (DownloadStatus $s) => $s->value, DownloadStatus::active()));
    }

    /**
     * Recherche dans le titre, la chaîne et l'identifiant de la vidéo. Les
     * caractères spéciaux de LIKE (% _ \) sont cherchés tels quels.
     *
     * @param  Builder<Download>  $query
     */
    #[Scope]
    protected function search(Builder $query, string $term): void
    {
        $pattern = '%'.addcslashes($term, '%_\\').'%';

        $query->where(function (Builder $q) use ($pattern): void {
            foreach (['title', 'channel', 'video_id'] as $column) {
                $q->orWhereRaw($column.' LIKE ? ESCAPE '."'\\'", [$pattern]);
            }
        });
    }
}

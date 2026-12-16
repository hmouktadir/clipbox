import { useState, type SubmitEvent } from 'react';
import { ApiError, type CreateDownloadInput, type OutputFormat, type VideoMetadata, type VideoQuality } from '../lib/api';
import { useCreateDownload } from '../lib/downloads';
import { formatTimeCode } from '../lib/format';
import { ClipRange } from './ClipRange';
import { OptionGroup } from './OptionGroup';
import { buttonPrimary } from './ui';

/** Hauteur maximale d'un extrait vidéo (réencodé) : voir VideoQuality::forClip. */
const CLIP_MAX_HEIGHT = 1080;

interface DownloadFormProps {
    video: VideoMetadata;
}

function firstError(error: ApiError | null, field: string): string | undefined {
    return error?.fieldErrors[field]?.[0];
}

/**
 * Aperçu de la vidéo analysée et choix du téléchargement : format, qualité
 * (vidéo seulement) et extrait facultatif.
 */
export function DownloadForm({ video }: DownloadFormProps) {
    const duration = video.duration_seconds;
    const defaultFormat = video.formats.find((f) => f.value === 'mp4')?.value ?? video.formats[0]?.value ?? 'mp4';

    const [format, setFormat] = useState<OutputFormat>(defaultFormat);
    const [quality, setQuality] = useState<VideoQuality>(video.qualities[0]?.value ?? 'best');
    const [clipEnabled, setClipEnabled] = useState(false);
    const [clip, setClip] = useState<[number, number]>([0, duration ?? 0]);
    const create = useCreateDownload();

    const apiError = create.error instanceof ApiError ? create.error : null;
    const showQuality = format === 'mp4' && video.qualities.length > 0;
    const canClip = duration !== null && duration >= 2;
    // Même règle que VideoQuality::forClip côté serveur : un extrait vidéo est plafonné à 1080p.
    const clipCapped = clipEnabled && showQuality && quality === 'best' && (video.max_height ?? 0) > CLIP_MAX_HEIGHT;

    // Le message général n'est masqué que si chaque erreur s'affiche déjà sous son champ.
    const visibleFields = ['format', ...(showQuality ? ['quality'] : []), ...(clipEnabled && canClip ? ['clip_start', 'clip_end'] : [])];
    const fieldErrorKeys = apiError ? Object.keys(apiError.fieldErrors) : [];
    const allErrorsInline = fieldErrorKeys.length > 0 && fieldErrorKeys.every((key) => visibleFields.includes(key));

    const onSubmit = (event: SubmitEvent<HTMLFormElement>) => {
        event.preventDefault();
        const input: CreateDownloadInput = { url: video.source_url, format };
        if (showQuality) {
            input.quality = quality;
        }
        if (clipEnabled && canClip) {
            input.clip_start = formatTimeCode(clip[0]);
            input.clip_end = formatTimeCode(clip[1]);
        }
        create.mutate(input);
    };

    // Toute modification efface le résultat de la demande précédente.
    const changed = () => {
        if (!create.isIdle) {
            create.reset();
        }
    };

    return (
        <form onSubmit={onSubmit} aria-labelledby="titre-video" className="rounded-lg border border-line bg-surface">
            <div className="flex flex-col gap-5 border-b border-line p-5 sm:flex-row sm:items-start">
                <img
                    src={video.thumbnail_url}
                    alt=""
                    referrerPolicy="no-referrer"
                    className="aspect-video w-full shrink-0 rounded-md bg-line object-cover sm:w-56"
                />
                <div className="min-w-0">
                    <h2 id="titre-video" className="font-display text-xl leading-snug font-semibold text-balance">
                        {video.title}
                    </h2>
                    {video.channel ? <p className="mt-1 text-muted">{video.channel}</p> : null}
                    {duration !== null ? (
                        <p className="mt-3 text-sm text-muted">
                            Durée <span className="figures ml-1 text-base text-ink">{formatTimeCode(duration)}</span>
                        </p>
                    ) : null}
                </div>
            </div>

            <div className="space-y-6 p-5">
                <div className="flex flex-wrap gap-x-8 gap-y-5">
                    <OptionGroup
                        legend="Format"
                        name="format"
                        options={video.formats}
                        value={format}
                        onChange={(value) => {
                            setFormat(value);
                            changed();
                        }}
                        error={firstError(apiError, 'format')}
                    />
                    {showQuality ? (
                        <OptionGroup
                            legend="Qualité maximale"
                            name="quality"
                            options={video.qualities}
                            value={quality}
                            onChange={(value) => {
                                setQuality(value);
                                changed();
                            }}
                            error={firstError(apiError, 'quality')}
                        />
                    ) : null}
                </div>

                <div>
                    {canClip ? (
                        <label className="inline-flex cursor-pointer items-center gap-2.5 text-sm font-medium">
                            <input
                                type="checkbox"
                                checked={clipEnabled}
                                onChange={(e) => {
                                    setClipEnabled(e.target.checked);
                                    changed();
                                }}
                                className="size-4 accent-accent"
                            />
                            Ne garder qu’un passage
                        </label>
                    ) : (
                        <p className="text-sm text-muted">Durée inconnue : impossible de choisir un passage pour cette vidéo.</p>
                    )}
                    {clipEnabled && canClip ? (
                        <div className="mt-4">
                            <ClipRange
                                duration={duration}
                                start={clip[0]}
                                end={clip[1]}
                                onChange={(start, end) => {
                                    setClip([start, end]);
                                    changed();
                                }}
                                errors={{ start: firstError(apiError, 'clip_start'), end: firstError(apiError, 'clip_end') }}
                            />
                            {clipCapped ? (
                                <p className="mt-3 text-sm text-muted">
                                    L’extrait sera en 1080p : pour couper à la seconde près, la vidéo est réencodée, ce qui
                                    demande trop de mémoire au-delà.
                                </p>
                            ) : null}
                        </div>
                    ) : null}
                </div>

                <div className="flex flex-wrap items-center gap-x-5 gap-y-3 border-t border-line pt-5">
                    <button type="submit" className={buttonPrimary} disabled={create.isPending}>
                        {create.isPending ? 'Envoi…' : 'Télécharger'}
                    </button>
                    <div aria-live="polite" className="text-sm">
                        {create.isSuccess ? (
                            <p className="text-ok">Téléchargement lancé. Suivez-le dans la file ci-dessous.</p>
                        ) : null}
                    </div>
                </div>
                {create.isError && !allErrorsInline ? (
                    <p role="alert" className="rounded-md bg-danger-soft px-3 py-2 text-sm text-danger">
                        {create.error.message}
                    </p>
                ) : null}
            </div>
        </form>
    );
}

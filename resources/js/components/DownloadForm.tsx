import { useState, type SubmitEvent } from 'react';
import { ApiError, type CreateDownloadInput, type OutputFormat, type VideoMetadata, type VideoQuality } from '../lib/api';
import { useCreateDownload } from '../lib/downloads';
import { formatTimeCode } from '../lib/format';
import { ClipRange } from './ClipRange';
import { DownloadIcon } from './Icons';
import { OptionGroup } from './OptionGroup';
import { buttonPrimary, panel } from './ui';

/** Hauteur maximale d'un extrait vidéo (réencodé) : voir VideoQuality::forClip. */
const CLIP_MAX_HEIGHT = 1080;

interface DownloadFormProps {
    video: VideoMetadata;
}

function firstError(error: ApiError | null, field: string): string | undefined {
    return error?.fieldErrors[field]?.[0];
}

/**
 * Vidéo analysée, disposée comme une table de montage : le moniteur
 * (aperçu et durée), l'inspecteur (format, qualité, envoi) et, si un
 * passage est demandé, la pellicule pour placer l'entrée et la sortie.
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
    const clipping = clipEnabled && canClip;
    // Même règle que VideoQuality::forClip côté serveur : un extrait vidéo est plafonné à 1080p.
    const clipCapped = clipEnabled && showQuality && quality === 'best' && (video.max_height ?? 0) > CLIP_MAX_HEIGHT;

    // Le message général n'est masqué que si chaque erreur s'affiche déjà sous son champ.
    const visibleFields = ['format', ...(showQuality ? ['quality'] : []), ...(clipping ? ['clip_start', 'clip_end'] : [])];
    const fieldErrorKeys = apiError ? Object.keys(apiError.fieldErrors) : [];
    const allErrorsInline = fieldErrorKeys.length > 0 && fieldErrorKeys.every((key) => visibleFields.includes(key));

    const onSubmit = (event: SubmitEvent<HTMLFormElement>) => {
        event.preventDefault();
        const input: CreateDownloadInput = { url: video.source_url, format };
        if (showQuality) {
            input.quality = quality;
        }
        if (clipping) {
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
        <form onSubmit={onSubmit} aria-labelledby="titre-video" className="grid gap-4 lg:grid-cols-[minmax(0,1fr)_23rem]">
            {/* Moniteur */}
            <div className={`${panel} overflow-hidden`}>
                <div className="bg-black">
                    <img
                        src={video.thumbnail_url}
                        alt=""
                        referrerPolicy="no-referrer"
                        className="mx-auto aspect-video w-full object-contain"
                    />
                </div>
                <div className="flex flex-wrap items-end justify-between gap-x-6 gap-y-1 px-5 py-3">
                    <p className="text-sm text-muted">
                        {clipping ? (
                            <>
                                Extrait de <span className="figures text-ink">{formatTimeCode(clip[0])}</span> à{' '}
                                <span className="figures text-ink">{formatTimeCode(clip[1])}</span>
                            </>
                        ) : duration !== null ? (
                            'Durée de la vidéo'
                        ) : (
                            'Durée inconnue'
                        )}
                    </p>
                    {duration !== null ? (
                        <p className="figures text-timecode leading-none font-light tracking-tight text-ink">
                            {formatTimeCode(clipping ? clip[1] - clip[0] : duration)}
                        </p>
                    ) : null}
                </div>
            </div>

            {/* Inspecteur */}
            <div className={`${panel} flex flex-col gap-6 p-5`}>
                <div>
                    <h2 id="titre-video" className="condensed text-xl leading-snug font-semibold text-balance">
                        {video.title}
                    </h2>
                    {video.channel ? <p className="mt-1 text-sm text-muted">{video.channel}</p> : null}
                </div>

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
                    {clipCapped ? (
                        <p className="mt-2 text-sm text-muted">
                            L’extrait sera en 1080p : pour couper à la seconde près, la vidéo est réencodée, ce qui demande
                            trop de mémoire au-delà.
                        </p>
                    ) : null}
                </div>

                <div className="mt-auto space-y-3 border-t border-line pt-5">
                    <button type="submit" className={`${buttonPrimary} w-full`} disabled={create.isPending}>
                        <DownloadIcon />
                        {create.isPending ? 'Envoi…' : 'Télécharger'}
                    </button>
                    <div aria-live="polite" className="text-sm">
                        {create.isSuccess ? (
                            <p className="text-ok">Téléchargement lancé. Suivez-le dans la file ci-dessous.</p>
                        ) : null}
                    </div>
                    {create.isError && !allErrorsInline ? (
                        <p role="alert" className="rounded-[5px] bg-danger-soft px-3 py-2 text-sm text-danger">
                            {create.error.message}
                        </p>
                    ) : null}
                </div>
            </div>

            {/* Pellicule */}
            {clipping ? (
                <section aria-label="Passage à garder" className={`${panel} p-5 lg:col-span-2`}>
                    <ClipRange
                        duration={duration}
                        start={clip[0]}
                        end={clip[1]}
                        thumbnail={video.thumbnail_url}
                        onChange={(start, end) => {
                            setClip([start, end]);
                            changed();
                        }}
                        errors={{ start: firstError(apiError, 'clip_start'), end: firstError(apiError, 'clip_end') }}
                    />
                </section>
            ) : null}
        </form>
    );
}

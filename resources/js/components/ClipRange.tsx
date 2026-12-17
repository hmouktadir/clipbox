import { useId, useState, type KeyboardEvent } from 'react';
import { formatTimeCode, parseTimeCode } from '../lib/format';
import { textInput } from './ui';

interface ClipRangeProps {
    duration: number;
    start: number;
    end: number;
    onChange: (start: number, end: number) => void;
    /** Miniature de la vidéo, répétée sur la pellicule. */
    thumbnail?: string | undefined;
    /** Erreurs renvoyées par le serveur, par champ. */
    errors?: { start?: string | undefined; end?: string | undefined };
}

/** Intervalle « rond » entre deux graduations, pour au plus 12 graduations. */
const TICK_STEPS = [1, 5, 10, 15, 30, 60, 120, 300, 600, 900, 1800, 3600, 7200];

export function tickStep(duration: number): number {
    return TICK_STEPS.find((step) => duration / step <= 12) ?? 7200;
}

/** Assez d'images pour couvrir la piste la plus large (16:9 à 56 px de haut). */
const FRAMES = 14;

/**
 * Pellicule de la vidéo : deux poignées d'entrée et de sortie (curseurs
 * natifs, utilisables au clavier avec les flèches, Page préc./suiv.,
 * Début/Fin) et deux champs de saisie synchronisés. Le début reste toujours
 * au moins une seconde avant la fin.
 */
export function ClipRange({ duration, start, end, onChange, thumbnail, errors = {} }: ClipRangeProps) {
    const id = useId();
    const step = tickStep(duration);
    const left = (start / duration) * 100;
    const right = (end / duration) * 100;
    const marks = Array.from({ length: Math.floor(duration / step) + 1 }, (_, index) => index * step);
    const labelEvery = marks.length > 7 ? 2 : 1;

    const setStart = (value: number) => {
        onChange(Math.min(Math.max(0, value), end - 1), end);
    };
    const setEnd = (value: number) => {
        onChange(start, Math.max(Math.min(duration, value), start + 1));
    };

    return (
        <div className="space-y-5">
            <div aria-hidden="true">
                {/* Règle de temps : graduations rondes, une étiquette sur une ou deux. */}
                <div className="figures relative h-5 text-xs text-muted">
                    {marks.map((mark, index) =>
                        index % labelEvery === 0 && mark / duration < 0.94 ? (
                            <span
                                key={mark}
                                className="absolute top-0 -translate-x-1/2 first:translate-x-0"
                                style={{ left: `${(mark / duration) * 100}%` }}
                            >
                                {formatTimeCode(mark)}
                            </span>
                        ) : null,
                    )}
                    <span className="absolute top-0 right-0">{formatTimeCode(duration)}</span>
                </div>
                <div
                    className="ticks h-1.5 border-x border-muted/60"
                    style={{ ['--tick-step' as string]: `${(step / duration) * 100}%` }}
                />
            </div>

            <div className="relative h-[72px] select-none">
                {/* Pellicule et passage retenu : décoratifs, les curseurs portent l'information. */}
                <div className="absolute inset-0 overflow-hidden rounded-[3px] bg-black" aria-hidden="true">
                    <div className="sprockets absolute inset-x-0 top-0 h-2 bg-[#2b2f35]" />
                    <div className="absolute inset-x-0 top-2 bottom-2 flex gap-[3px] overflow-hidden">
                        {Array.from({ length: FRAMES }, (_, index) =>
                            thumbnail ? (
                                <img
                                    key={index}
                                    src={thumbnail}
                                    alt=""
                                    referrerPolicy="no-referrer"
                                    className="aspect-video h-full shrink-0 object-cover"
                                />
                            ) : (
                                <div key={index} className="aspect-video h-full shrink-0 bg-[#3a3f47]" />
                            ),
                        )}
                    </div>
                    <div className="sprockets absolute inset-x-0 bottom-0 h-2 bg-[#2b2f35]" />
                    {/* Hors du passage : voilé. */}
                    <div className="absolute inset-y-0 left-0 bg-paper/75" style={{ width: `${left}%` }} />
                    <div className="absolute inset-y-0 right-0 bg-paper/75" style={{ width: `${100 - right}%` }} />
                    <div
                        className="absolute inset-y-0 border-y-[3px] border-accent"
                        style={{ left: `${left}%`, width: `${right - left}%` }}
                    />
                </div>
                <input
                    type="range"
                    className="clip-range"
                    min={0}
                    max={duration}
                    step={1}
                    value={start}
                    onChange={(e) => {
                        setStart(Number(e.target.value));
                    }}
                    aria-label="Début de l’extrait"
                    aria-valuetext={formatTimeCode(start)}
                />
                <input
                    type="range"
                    className="clip-range"
                    min={0}
                    max={duration}
                    step={1}
                    value={end}
                    onChange={(e) => {
                        setEnd(Number(e.target.value));
                    }}
                    aria-label="Fin de l’extrait"
                    aria-valuetext={formatTimeCode(end)}
                />
            </div>

            <div className="flex flex-wrap items-start gap-x-5 gap-y-3">
                <TimeField id={`${id}-start`} label="Début" value={start} onCommit={setStart} max={duration} error={errors.start} />
                <TimeField id={`${id}-end`} label="Fin" value={end} onCommit={setEnd} max={duration} error={errors.end} />
                <p className="basis-full sm:ml-auto sm:basis-auto sm:pt-6 sm:text-right">
                    <span className="text-sm text-muted">Durée de l’extrait</span>{' '}
                    <span className="figures text-xl text-ink">
                        {formatTimeCode(end - start)}
                    </span>
                </p>
            </div>
        </div>
    );
}

interface TimeFieldProps {
    id: string;
    label: string;
    value: number;
    max: number;
    onCommit: (value: number) => void;
    error?: string | undefined;
}

/** Champ « m:ss » : la saisie est appliquée en quittant le champ ou avec Entrée. */
function TimeField({ id, label, value, max, onCommit, error }: TimeFieldProps) {
    const [draft, setDraft] = useState<string | null>(null);
    const [localError, setLocalError] = useState<string | null>(null);
    const message = localError ?? error;

    const commit = () => {
        if (draft === null) {
            return;
        }
        const seconds = parseTimeCode(draft);
        if (seconds === null) {
            setLocalError('Format attendu : mm:ss ou hh:mm:ss.');
            return;
        }
        if (seconds > max) {
            setLocalError(`La vidéo dure ${formatTimeCode(max)}.`);
            return;
        }
        setLocalError(null);
        setDraft(null);
        onCommit(seconds);
    };

    const onKeyDown = (event: KeyboardEvent<HTMLInputElement>) => {
        if (event.key === 'Enter') {
            event.preventDefault();
            commit();
        }
    };

    return (
        <div className="w-28">
            <label htmlFor={id} className="mb-1 block text-sm font-medium">
                {label}
            </label>
            <input
                id={id}
                type="text"
                inputMode="numeric"
                autoComplete="off"
                spellCheck={false}
                className={`${textInput} figures text-lg`}
                value={draft ?? formatTimeCode(value)}
                onChange={(e) => {
                    setDraft(e.target.value);
                }}
                onBlur={commit}
                onKeyDown={onKeyDown}
                aria-invalid={message ? true : undefined}
                aria-describedby={message ? `${id}-error` : undefined}
            />
            {message ? (
                <p id={`${id}-error`} className="mt-1 w-56 text-xs text-danger">
                    {message}
                </p>
            ) : null}
        </div>
    );
}

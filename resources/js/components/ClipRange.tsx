import { useId, useState, type KeyboardEvent } from 'react';
import { formatTimeCode, parseTimeCode } from '../lib/format';
import { textInput } from './ui';

interface ClipRangeProps {
    duration: number;
    start: number;
    end: number;
    onChange: (start: number, end: number) => void;
    /** Erreurs renvoyées par le serveur, par champ. */
    errors?: { start?: string | undefined; end?: string | undefined };
}

/** Intervalle « rond » entre deux graduations, pour au plus 12 graduations. */
const TICK_STEPS = [1, 5, 10, 15, 30, 60, 120, 300, 600, 900, 1800, 3600, 7200];

export function tickStep(duration: number): number {
    return TICK_STEPS.find((step) => duration / step <= 12) ?? 7200;
}

/**
 * Frise de la vidéo : deux poignées (curseurs natifs, utilisables au clavier
 * avec les flèches, Page préc./suiv., Début/Fin) et deux champs de saisie
 * synchronisés. Le début reste toujours au moins une seconde avant la fin.
 */
export function ClipRange({ duration, start, end, onChange, errors = {} }: ClipRangeProps) {
    const id = useId();
    const step = tickStep(duration);
    const left = (start / duration) * 100;
    const right = (end / duration) * 100;

    const setStart = (value: number) => {
        onChange(Math.min(Math.max(0, value), end - 1), end);
    };
    const setEnd = (value: number) => {
        onChange(start, Math.max(Math.min(duration, value), start + 1));
    };

    return (
        <div className="space-y-4">
            <div className="figures flex items-baseline justify-between text-xs text-muted" aria-hidden="true">
                <span>0:00</span>
                <span>{formatTimeCode(duration)}</span>
            </div>

            <div className="relative h-11">
                {/* Piste graduée et passage retenu (décoratifs : les curseurs portent l'information). */}
                <div
                    className="ticks absolute inset-x-0 inset-y-2 rounded-sm bg-line/50"
                    style={{ ['--tick-step' as string]: `${(step / duration) * 100}%` }}
                    aria-hidden="true"
                />
                <div
                    className="absolute inset-y-2 rounded-sm bg-accent/25 ring-2 ring-accent ring-inset"
                    style={{ left: `${left}%`, width: `${right - left}%` }}
                    aria-hidden="true"
                />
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

            <div className="flex flex-wrap items-start gap-x-6 gap-y-3">
                <TimeField id={`${id}-start`} label="Début" value={start} onCommit={setStart} max={duration} error={errors.start} />
                <TimeField id={`${id}-end`} label="Fin" value={end} onCommit={setEnd} max={duration} error={errors.end} />
                <p className="basis-full text-sm text-muted sm:basis-auto sm:pt-7">
                    Durée de l’extrait : <span className="figures text-ink">{formatTimeCode(end - start)}</span>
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
                className={`${textInput} figures`}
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

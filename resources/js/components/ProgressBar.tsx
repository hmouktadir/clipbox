import { formatPercent } from '../lib/format';

interface ProgressBarProps {
    /** 0-100 ; null = progression inconnue (barre indéterminée). */
    value: number | null;
    label: string;
    /** Barre vide et immobile (en attente). */
    idle?: boolean;
    tone?: 'accent' | 'ok';
}

/** Barre de progression graduée, dans le même dessin que la frise de l'extrait. */
export function ProgressBar({ value, label, idle = false, tone = 'accent' }: ProgressBarProps) {
    const indeterminate = value === null && !idle;
    const width = idle || value === null ? 0 : Math.min(100, Math.max(0, value));

    return (
        <div
            role="progressbar"
            aria-label={label}
            aria-valuemin={0}
            aria-valuemax={100}
            aria-valuenow={indeterminate || idle ? undefined : Math.floor(width)}
            aria-valuetext={indeterminate ? 'En cours, durée inconnue' : idle ? 'En attente' : formatPercent(width)}
            className="ticks relative h-2 overflow-hidden rounded-sm bg-line/60"
            style={{ ['--tick-step' as string]: '10%' }}
        >
            {indeterminate ? (
                <div className="progress-indeterminate absolute inset-0" />
            ) : (
                <div
                    className={`absolute inset-y-0 left-0 transition-[width] duration-500 ease-out motion-reduce:transition-none ${
                        tone === 'ok' ? 'bg-ok' : 'bg-accent'
                    }`}
                    style={{ width: `${width}%` }}
                />
            )}
        </div>
    );
}

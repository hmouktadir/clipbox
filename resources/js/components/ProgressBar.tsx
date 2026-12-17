import { formatPercent } from '../lib/format';

interface ProgressBarProps {
    /** 0-100 ; null = progression inconnue (barre indéterminée). */
    value: number | null;
    label: string;
    /** Barre vide et immobile (en attente). */
    idle?: boolean;
    className?: string;
}

/**
 * Barre de progression à la couleur de la piste (variable CSS --track-color,
 * ambre par défaut). Indéterminée quand la durée est inconnue.
 */
export function ProgressBar({ value, label, idle = false, className = 'h-1.5 rounded-full' }: ProgressBarProps) {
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
            className={`relative overflow-hidden bg-line/60 ${className}`}
        >
            {indeterminate ? (
                <div className="progress-indeterminate absolute inset-0" />
            ) : (
                <div
                    className="absolute inset-y-0 left-0 bg-[var(--track-color,var(--c-accent))] transition-[width] duration-500 ease-out motion-reduce:transition-none"
                    style={{ width: `${width}%` }}
                />
            )}
        </div>
    );
}

/**
 * Mise en forme des durées, tailles et débits (français), et lecture des
 * horodatages saisis. parseTimeCode suit exactement les règles du serveur
 * (app/Downloads/TimeCode.php).
 */

const TIME_CODE = /^(?:(\d{1,2}):)?(\d{1,2}):(\d{2})$/;

/** « m:ss » ou « h:mm:ss ». */
export function formatTimeCode(totalSeconds: number): string {
    const seconds = Math.max(0, Math.floor(totalSeconds));
    const hours = Math.floor(seconds / 3600);
    const minutes = Math.floor((seconds % 3600) / 60);
    const rest = String(seconds % 60).padStart(2, '0');

    return hours > 0 ? `${hours}:${String(minutes).padStart(2, '0')}:${rest}` : `${minutes}:${rest}`;
}

/** Accepte « mm:ss » ou « hh:mm:ss » (minutes et secondes de 0 à 59) ; null sinon. */
export function parseTimeCode(value: string): number | null {
    const match = TIME_CODE.exec(value.trim());
    if (!match) {
        return null;
    }

    const hours = match[1] === undefined ? 0 : Number(match[1]);
    const minutes = Number(match[2]);
    const seconds = Number(match[3]);

    if (minutes > 59 || seconds > 59) {
        return null;
    }

    return hours * 3600 + minutes * 60 + seconds;
}

const decimal = new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 1 });
const UNITS = ['o', 'Ko', 'Mo', 'Go', 'To'] as const;

/** Taille en unités binaires, comme l'Explorateur Windows : « 12,4 Mo ». */
export function formatBytes(bytes: number): string {
    let value = Math.max(0, bytes);
    let unit = 0;

    while (value >= 1024 && unit < UNITS.length - 1) {
        value /= 1024;
        unit++;
    }

    return `${unit === 0 ? Math.round(value) : decimal.format(value)}\u00a0${UNITS[unit] ?? 'o'}`;
}

export function formatSpeed(bytesPerSecond: number): string {
    return `${formatBytes(bytesPerSecond)}/s`;
}

/** Temps restant lisible : « 45 s », « 3 min 05 s », « 1 h 02 min ». */
export function formatEta(totalSeconds: number): string {
    const seconds = Math.max(0, Math.round(totalSeconds));

    if (seconds < 60) {
        return `${seconds}\u00a0s`;
    }
    if (seconds < 3600) {
        return `${Math.floor(seconds / 60)}\u00a0min ${String(seconds % 60).padStart(2, '0')}\u00a0s`;
    }
    return `${Math.floor(seconds / 3600)}\u00a0h ${String(Math.floor((seconds % 3600) / 60)).padStart(2, '0')}\u00a0min`;
}

/** Pourcentage arrondi à l'entier inférieur (100 % seulement quand c'est fini). */
export function formatPercent(progress: number): string {
    return `${Math.floor(Math.min(100, Math.max(0, progress)))}\u00a0%`;
}

const dateTime = new Intl.DateTimeFormat('fr-FR', { dateStyle: 'medium', timeStyle: 'short' });
const dateOnly = new Intl.DateTimeFormat('fr-FR', { day: 'numeric', month: 'long', year: 'numeric' });
const timeOnly = new Intl.DateTimeFormat('fr-FR', { hour: '2-digit', minute: '2-digit', second: '2-digit' });

/** « 16 déc. 2026, 14:01 ». */
export function formatDateTime(iso: string): string {
    return dateTime.format(new Date(iso));
}

/** « 23 décembre 2026 ». */
export function formatDate(iso: string): string {
    return dateOnly.format(new Date(iso));
}

/** « 14:05:12 ». */
export function formatTime(date: Date): string {
    return timeOnly.format(date);
}

/** « il y a 3 s », « il y a 5 min », « il y a 2 h », sinon la date. */
export function formatRelative(iso: string, now: Date = new Date()): string {
    const seconds = Math.max(0, Math.round((now.getTime() - new Date(iso).getTime()) / 1000));

    if (seconds < 60) {
        return `il y a ${seconds}\u00a0s`;
    }
    if (seconds < 3600) {
        return `il y a ${Math.floor(seconds / 60)}\u00a0min`;
    }
    if (seconds < 86400) {
        return `il y a ${Math.floor(seconds / 3600)}\u00a0h`;
    }
    return `le ${formatDateTime(iso)}`;
}

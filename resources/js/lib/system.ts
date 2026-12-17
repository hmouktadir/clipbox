import { useQuery } from '@tanstack/react-query';
import { getSystemHealth, getSystemStatus } from './api';

/** Intervalle de vérification du worker tant que des téléchargements attendent. */
export const STATUS_POLL_INTERVAL_MS = 10_000;

export const systemKeys = {
    status: ['system', 'status'] as const,
    health: ['system', 'health'] as const,
};

/** État du worker et du planificateur (requête légère). */
export function useSystemStatus(poll: boolean) {
    return useQuery({
        queryKey: systemKeys.status,
        queryFn: getSystemStatus,
        refetchInterval: poll ? STATUS_POLL_INTERVAL_MS : false,
    });
}

/** Diagnostic complet : lance yt-dlp, FFmpeg et le runtime JS côté serveur. */
export function useSystemHealth() {
    return useQuery({
        queryKey: systemKeys.health,
        queryFn: getSystemHealth,
        staleTime: 0,
    });
}

/** Âge d'une version de yt-dlp (« 2026.12.12 ») en jours ; null si illisible. */
export function ytDlpVersionAgeDays(version: string, now: Date = new Date()): number | null {
    const match = /^(\d{4})\.(\d{1,2})\.(\d{1,2})/.exec(version);
    if (!match) {
        return null;
    }
    const released = Date.UTC(Number(match[1]), Number(match[2]) - 1, Number(match[3]));
    return Math.floor((now.getTime() - released) / 86_400_000);
}

/** Au-delà, yt-dlp risque de ne plus suivre les changements de YouTube. */
export const YTDLP_MAX_AGE_DAYS = 90;

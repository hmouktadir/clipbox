import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useEffect, useRef } from 'react';
import {
    cancelDownload,
    createDownload,
    deleteDownload,
    listDownloads,
    retryDownload,
    type CreateDownloadInput,
    type Download,
    type DownloadFilter,
} from './api';

/** Intervalle de rafraîchissement tant qu'un téléchargement est actif (cahier des charges : 1 s). */
export const POLL_INTERVAL_MS = 1000;

/** Nombre de téléchargements finis affichés sur l'accueil. */
export const RECENT_LIMIT = 5;

export const downloadKeys = {
    all: ['downloads'] as const,
    active: ['downloads', 'active'] as const,
    recent: ['downloads', 'recent'] as const,
};

/**
 * File active : rafraîchie chaque seconde s'il y a au moins un téléchargement
 * en file ou en cours, sinon plus aucune requête jusqu'à la prochaine action.
 * Quand un téléchargement quitte la file, la liste des derniers terminés est rechargée.
 */
export function useActiveDownloads() {
    const queryClient = useQueryClient();
    const query = useQuery({
        queryKey: downloadKeys.active,
        queryFn: () => listDownloads({ status: 'active', perPage: 50 }),
        select: (page) => page.data,
        refetchInterval: (q) => ((q.state.data?.data.length ?? 0) > 0 ? POLL_INTERVAL_MS : false),
    });

    const previousIds = useRef<string[]>([]);
    const ids = query.data?.map((download) => download.id).join(',');

    useEffect(() => {
        const current = ids === undefined || ids === '' ? [] : ids.split(',');
        if (previousIds.current.some((id) => !current.includes(id))) {
            void queryClient.invalidateQueries({ queryKey: downloadKeys.recent });
        }
        previousIds.current = current;
    }, [ids, queryClient]);

    return query;
}

export function useRecentDownloads() {
    return useQuery({
        queryKey: downloadKeys.recent,
        queryFn: () => listDownloads({ status: 'finished', perPage: RECENT_LIMIT }),
        select: (page) => page.data,
    });
}

function useInvalidateDownloads() {
    const queryClient = useQueryClient();
    return () => queryClient.invalidateQueries({ queryKey: downloadKeys.all });
}

export function useCreateDownload() {
    const invalidate = useInvalidateDownloads();
    return useMutation({
        mutationFn: (input: CreateDownloadInput) => createDownload(input),
        onSuccess: invalidate,
    });
}

/** Annuler, relancer ou supprimer un téléchargement. */
export function useDownloadActions() {
    const invalidate = useInvalidateDownloads();

    const cancel = useMutation({ mutationFn: (d: Download) => cancelDownload(d.id), onSettled: invalidate });
    const retry = useMutation({ mutationFn: (d: Download) => retryDownload(d.id), onSettled: invalidate });
    const remove = useMutation({ mutationFn: (d: Download) => deleteDownload(d.id), onSettled: invalidate });

    return { cancel, retry, remove };
}

export interface HistoryFilters {
    status?: DownloadFilter | undefined;
    q?: string | undefined;
    page: number;
}

export const HISTORY_PER_PAGE = 20;

/**
 * Page d'historique. Les résultats précédents restent affichés pendant le
 * chargement de la page suivante ; rafraîchie chaque seconde si un
 * téléchargement affiché est encore actif.
 */
export function useDownloadHistory(filters: HistoryFilters) {
    return useQuery({
        queryKey: [...downloadKeys.all, 'history', filters],
        queryFn: () => listDownloads({ ...filters, perPage: HISTORY_PER_PAGE }),
        placeholderData: keepPreviousData,
        refetchInterval: (q) => (q.state.data?.data.some((d) => d.can_cancel) ? POLL_INTERVAL_MS : false),
    });
}

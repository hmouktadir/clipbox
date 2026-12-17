import { useEffect, useRef, useState } from 'react';
import { Link } from 'react-router';
import type { Download } from '../lib/api';
import { useActiveDownloads, useRecentDownloads } from '../lib/downloads';
import { DownloadItem } from './DownloadItem';
import { WorkerWarning } from './WorkerWarning';
import { buttonSecondary, panel, textLink } from './ui';

/**
 * Téléchargements en cours (rafraîchis chaque seconde) et derniers terminés.
 * La fin d'un téléchargement suivi est annoncée aux lecteurs d'écran.
 */
export function DownloadQueue() {
    const active = useActiveDownloads();
    const recent = useRecentDownloads();
    const announcement = useCompletionAnnouncement(active.data, recent.data);

    return (
        <div className="space-y-4">
            <p className="sr-only" aria-live="polite">
                {announcement}
            </p>

            <WorkerWarning waiting={(active.data?.length ?? 0) > 0} />

            <section aria-labelledby="titre-en-cours" className={`${panel} p-4 sm:p-5`}>
                <h2 id="titre-en-cours" className="condensed text-lg font-semibold">
                    En cours
                    {active.data && active.data.length > 0 ? (
                        <span className="figures ml-2 rounded-full bg-accent px-2 py-0.5 text-sm font-semibold text-accent-ink">{active.data.length}</span>
                    ) : null}
                </h2>
                <QueryState
                    query={active}
                    empty="Aucun téléchargement en cours. Analysez un lien pour en lancer un."
                />
            </section>

            <section aria-labelledby="titre-derniers" className={`${panel} p-4 sm:p-5`}>
                <h2 id="titre-derniers" className="condensed text-lg font-semibold">
                    Derniers téléchargements
                </h2>
                <QueryState query={recent} empty="Les téléchargements terminés apparaîtront ici." />
                {recent.data && recent.data.length > 0 ? (
                    <Link to="/historique" className={`${textLink} mt-3 inline-block text-sm`}>
                        Voir tout l’historique
                    </Link>
                ) : null}
            </section>
        </div>
    );
}

interface ListQuery {
    data: Download[] | undefined;
    isPending: boolean;
    isError: boolean;
    error: Error | null;
    refetch: () => unknown;
}

function QueryState({ query, empty }: { query: ListQuery; empty: string }) {
    if (query.isPending) {
        return <p className="mt-3 text-sm text-muted">Chargement…</p>;
    }
    if (query.isError) {
        return (
            <div role="alert" className="mt-3 flex flex-wrap items-center gap-3 text-sm text-danger">
                <p>{query.error?.message ?? 'Impossible de charger la liste.'}</p>
                <button
                    type="button"
                    className={buttonSecondary}
                    onClick={() => {
                        void query.refetch();
                    }}
                >
                    Réessayer
                </button>
            </div>
        );
    }
    if (!query.data || query.data.length === 0) {
        return <p className="mt-3 text-sm text-muted">{empty}</p>;
    }
    return (
        <ul className="mt-3">
            {query.data.map((download) => (
                <DownloadItem key={download.id} download={download} />
            ))}
        </ul>
    );
}

/** Texte à annoncer quand un téléchargement vu en cours apparaît parmi les terminés. */
function useCompletionAnnouncement(active: Download[] | undefined, recent: Download[] | undefined): string {
    const seenActive = useRef(new Set<string>());
    const [message, setMessage] = useState('');

    useEffect(() => {
        active?.forEach((download) => seenActive.current.add(download.id));
    }, [active]);

    useEffect(() => {
        const finished = recent?.filter((download) => seenActive.current.has(download.id)) ?? [];
        if (finished.length === 0) {
            return;
        }
        finished.forEach((download) => seenActive.current.delete(download.id));
        setMessage(finished.map((download) => `« ${download.title} » : ${download.status_label.toLowerCase()}.`).join(' '));
    }, [recent]);

    return message;
}

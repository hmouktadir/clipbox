import { useEffect, useId, useState } from 'react';
import { Link, useSearchParams } from 'react-router';
import { DownloadItem } from '../components/DownloadItem';
import { SearchIcon } from '../components/Icons';
import { buttonSecondary, panel, textInput, textLink } from '../components/ui';
import type { DownloadFilter } from '../lib/api';
import { useDownloadHistory } from '../lib/downloads';

/** Délai avant d'appliquer la recherche saisie, en millisecondes. */
export const SEARCH_DEBOUNCE_MS = 300;

const STATUS_OPTIONS: { value: '' | DownloadFilter; label: string }[] = [
    { value: '', label: 'Tous' },
    { value: 'completed', label: 'Terminés' },
    { value: 'failed', label: 'En échec' },
    { value: 'cancelled', label: 'Annulés' },
    { value: 'active', label: 'En cours ou en attente' },
];

function statusFromParam(value: string | null): DownloadFilter | undefined {
    const option = STATUS_OPTIONS.find((candidate) => candidate.value === value);
    return option && option.value !== '' ? option.value : undefined;
}

function pageFromParam(value: string | null): number {
    const page = Number(value);
    return Number.isInteger(page) && page > 1 ? page : 1;
}

/**
 * Historique : recherche, filtre par statut et pagination, gardés dans
 * l'adresse (« ?q=…&statut=…&page=… ») pour pouvoir revenir en arrière.
 */
export function HistoryPage() {
    const id = useId();
    const [params, setParams] = useSearchParams();
    const q = params.get('q') ?? '';
    const status = statusFromParam(params.get('statut'));
    const page = pageFromParam(params.get('page'));
    const [draft, setDraft] = useState(q);

    const history = useDownloadHistory({ status, q: q === '' ? undefined : q, page });

    const update = (changes: Record<string, string | null>) => {
        setParams(
            (current) => {
                const next = new URLSearchParams(current);
                Object.entries(changes).forEach(([key, value]) => {
                    if (value === null || value === '') {
                        next.delete(key);
                    } else {
                        next.set(key, value);
                    }
                });
                return next;
            },
            { replace: true },
        );
    };

    // Recherche appliquée après une courte pause dans la saisie ; elle ramène à la page 1.
    useEffect(() => {
        if (draft.trim() === q) {
            return;
        }
        const timer = setTimeout(() => {
            update({ q: draft.trim(), page: null });
        }, SEARCH_DEBOUNCE_MS);
        return () => {
            clearTimeout(timer);
        };
        // eslint-disable-next-line react-hooks/exhaustive-deps -- update ne dépend que de setParams (stable)
    }, [draft, q]);

    const meta = history.data?.meta;
    const items = history.data?.data ?? [];

    // Page devenue trop grande (suppression, nouveau filtre) : retour à la dernière page.
    useEffect(() => {
        if (meta && meta.last_page < page) {
            update({ page: meta.last_page > 1 ? String(meta.last_page) : null });
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps -- update ne dépend que de setParams (stable)
    }, [meta?.last_page, page]);

    const filtered = q !== '' || status !== undefined;

    return (
        <div className="space-y-6">
            <h1 className="condensed text-3xl font-semibold tracking-tight">Historique</h1>

            <form
                role="search"
                className="flex flex-col gap-3 sm:flex-row sm:items-end"
                onSubmit={(e) => {
                    e.preventDefault();
                    update({ q: draft.trim(), page: null });
                }}
            >
                <div className="min-w-0 flex-1">
                    <label htmlFor={`${id}-q`} className="mb-1 block text-sm font-medium text-muted">
                        Rechercher
                    </label>
                    <div className="relative">
                        <SearchIcon className="pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-muted" />
                        <input
                            id={`${id}-q`}
                            type="search"
                            autoComplete="off"
                            placeholder="Titre, chaîne ou identifiant de la vidéo"
                            maxLength={100}
                            className={`${textInput} pl-10`}
                            value={draft}
                            onChange={(e) => {
                                setDraft(e.target.value);
                            }}
                        />
                    </div>
                </div>
                <div className="sm:w-60">
                    <label htmlFor={`${id}-statut`} className="mb-1 block text-sm font-medium text-muted">
                        Statut
                    </label>
                    <select
                        id={`${id}-statut`}
                        className={textInput}
                        value={status ?? ''}
                        onChange={(e) => {
                            update({ statut: e.target.value, page: null });
                        }}
                    >
                        {STATUS_OPTIONS.map((option) => (
                            <option key={option.value} value={option.value}>
                                {option.label}
                            </option>
                        ))}
                    </select>
                </div>
            </form>

            <section aria-labelledby={`${id}-resultats`} aria-busy={history.isFetching} className={`${panel} p-4 sm:p-5`}>
                <h2 id={`${id}-resultats`} className="sr-only">
                    Résultats
                </h2>
                <p className="text-sm text-muted" aria-live="polite">
                    {meta ? `${meta.total} téléchargement${meta.total > 1 ? 's' : ''}` : null}
                </p>

                {history.isPending ? (
                    <p className="mt-3 text-sm text-muted">Chargement…</p>
                ) : history.isError ? (
                    <div role="alert" className="mt-3 flex flex-wrap items-center gap-3 text-sm text-danger">
                        <p>{history.error.message}</p>
                        <button
                            type="button"
                            className={buttonSecondary}
                            onClick={() => {
                                void history.refetch();
                            }}
                        >
                            Réessayer
                        </button>
                    </div>
                ) : items.length === 0 ? (
                    <EmptyHistory
                        filtered={filtered}
                        q={q}
                        onClear={() => {
                            setDraft('');
                            update({ q: null, statut: null, page: null });
                        }}
                    />
                ) : (
                    <ul className="mt-3">
                        {items.map((download) => (
                            <DownloadItem key={download.id} download={download} showDate />
                        ))}
                    </ul>
                )}

                {meta && meta.last_page > 1 ? (
                    <nav aria-label="Pagination" className="mt-5 flex flex-wrap items-center justify-between gap-3 border-t border-line pt-4">
                        <button
                            type="button"
                            className={buttonSecondary}
                            disabled={page <= 1}
                            onClick={() => {
                                update({ page: page - 1 > 1 ? String(page - 1) : null });
                            }}
                        >
                            Page précédente
                        </button>
                        <p className="figures text-sm text-muted">
                            Page {meta.current_page} sur {meta.last_page}
                        </p>
                        <button
                            type="button"
                            className={buttonSecondary}
                            disabled={page >= meta.last_page}
                            onClick={() => {
                                update({ page: String(page + 1) });
                            }}
                        >
                            Page suivante
                        </button>
                    </nav>
                ) : null}
            </section>
        </div>
    );
}

function EmptyHistory({ filtered, q, onClear }: { filtered: boolean; q: string; onClear: () => void }) {
    if (filtered) {
        return (
            <div className="mt-3 flex flex-wrap items-center gap-3 text-sm">
                <p className="text-muted">
                    {q !== '' ? `Aucun téléchargement ne correspond à « ${q} ».` : 'Aucun téléchargement avec ce statut.'}
                </p>
                <button type="button" className={buttonSecondary} onClick={onClear}>
                    Effacer les filtres
                </button>
            </div>
        );
    }
    return (
        <p className="mt-3 text-sm text-muted">
            Aucun téléchargement pour l’instant.{' '}
            <Link to="/" className={textLink}>
                Télécharger une vidéo
            </Link>
        </p>
    );
}

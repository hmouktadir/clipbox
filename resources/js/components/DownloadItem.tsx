import { useState } from 'react';
import type { Download } from '../lib/api';
import { useDownloadActions } from '../lib/downloads';
import { formatBytes, formatDate, formatDateTime, formatEta, formatPercent, formatSpeed, formatTimeCode } from '../lib/format';
import { ProgressBar } from './ProgressBar';
import { buttonDanger, buttonQuiet, buttonSecondary } from './ui';

const QUALITY_LABELS: Record<string, string> = { best: 'Meilleure qualité' };

function clipLabel(download: Download): string | null {
    if (download.clip_start === null && download.clip_end === null) {
        return null;
    }
    const end = download.clip_end ?? download.duration_seconds;
    return `Extrait ${formatTimeCode(download.clip_start ?? 0)} à ${end === null ? 'la fin' : formatTimeCode(end)}`;
}

/** Une ligne de la file : progression, état et actions possibles. */
interface DownloadItemProps {
    download: Download;
    /** Affiche la date de création (historique). */
    showDate?: boolean;
}

export function DownloadItem({ download, showDate = false }: DownloadItemProps) {
    const { cancel, retry, remove } = useDownloadActions();
    const [confirmDelete, setConfirmDelete] = useState(false);
    const actionError = cancel.error ?? retry.error ?? remove.error;
    const clip = clipLabel(download);
    const quality = download.quality === null ? null : (QUALITY_LABELS[download.quality] ?? download.quality);

    return (
        <li className="flex gap-4 py-4">
            {download.thumbnail_url ? (
                <img
                    src={download.thumbnail_url}
                    alt=""
                    referrerPolicy="no-referrer"
                    loading="lazy"
                    className="hidden aspect-video w-28 shrink-0 self-start rounded bg-line object-cover sm:block"
                />
            ) : (
                <div className="hidden aspect-video w-28 shrink-0 self-start rounded bg-line sm:block" aria-hidden="true" />
            )}

            <div className="min-w-0 flex-1">
                <h3 className="truncate font-medium" title={download.title}>
                    {download.title}
                </h3>
                <p className="mt-0.5 flex flex-wrap gap-x-3 text-xs text-muted">
                    <span>{download.format_label}</span>
                    {quality ? <span>{quality}</span> : null}
                    {clip ? <span className="figures">{clip}</span> : null}
                    {showDate ? <time dateTime={download.created_at}>{formatDateTime(download.created_at)}</time> : null}
                </p>

                <div className="mt-2.5">
                    <Status download={download} />
                </div>

                <div className="mt-3 flex flex-wrap items-center gap-2">
                    {download.can_cancel ? (
                        <button
                            type="button"
                            className={buttonSecondary}
                            disabled={download.cancel_requested || cancel.isPending}
                            onClick={() => {
                                cancel.mutate(download);
                            }}
                        >
                            {download.cancel_requested ? 'Annulation…' : 'Annuler'}
                        </button>
                    ) : null}
                    {download.download_url ? (
                        <a href={download.download_url} download className={buttonSecondary}>
                            Enregistrer le fichier
                        </a>
                    ) : null}
                    {download.can_retry ? (
                        <button
                            type="button"
                            className={buttonSecondary}
                            disabled={retry.isPending}
                            onClick={() => {
                                retry.mutate(download);
                            }}
                        >
                            Relancer
                        </button>
                    ) : null}
                    {download.can_delete && !download.can_cancel ? (
                        confirmDelete ? (
                            <span className="inline-flex flex-wrap items-center gap-2">
                                <button
                                    type="button"
                                    className={buttonDanger}
                                    disabled={remove.isPending}
                                    onClick={() => {
                                        remove.mutate(download);
                                    }}
                                >
                                    Supprimer définitivement
                                </button>
                                <button
                                    type="button"
                                    className={buttonQuiet}
                                    onClick={() => {
                                        setConfirmDelete(false);
                                    }}
                                >
                                    Garder
                                </button>
                            </span>
                        ) : (
                            <button
                                type="button"
                                className={buttonQuiet}
                                onClick={() => {
                                    setConfirmDelete(true);
                                }}
                            >
                                Supprimer
                            </button>
                        )
                    ) : null}
                </div>
                {actionError ? (
                    <p role="alert" className="mt-2 text-sm text-danger">
                        {actionError.message}
                    </p>
                ) : null}
            </div>
        </li>
    );
}

function Status({ download }: { download: Download }) {
    const label = `Progression de « ${download.title} »`;

    switch (download.status) {
        case 'queued':
            return (
                <div className="space-y-1.5">
                    <ProgressBar value={null} idle label={label} />
                    <p className="text-sm text-muted">{download.cancel_requested ? 'Annulation demandée' : 'En attente'}</p>
                </div>
            );
        case 'downloading':
            return (
                <div className="space-y-1.5">
                    <ProgressBar value={download.progress} label={label} />
                    <p className="figures flex flex-wrap gap-x-4 text-sm text-muted">
                        <span className="text-ink">
                            {download.progress === null ? 'Téléchargement' : formatPercent(download.progress)}
                        </span>
                        {download.speed !== null ? <span>{formatSpeed(download.speed)}</span> : null}
                        {download.eta_seconds !== null ? <span>reste {formatEta(download.eta_seconds)}</span> : null}
                    </p>
                </div>
            );
        case 'processing':
            return (
                <div className="space-y-1.5">
                    <ProgressBar value={null} label={label} />
                    <p className="text-sm text-muted">Préparation du fichier final</p>
                </div>
            );
        case 'completed':
            return (
                <p className="flex flex-wrap gap-x-3 text-sm">
                    <span className="font-medium text-ok">Terminé</span>
                    {download.file_size !== null ? (
                        <span className="figures text-muted">{formatBytes(download.file_size)}</span>
                    ) : null}
                    {!download.file_available ? (
                        <span className="text-muted">Fichier supprimé par le nettoyage automatique</span>
                    ) : download.expires_at ? (
                        <span className="text-muted">Conservé jusqu’au {formatDate(download.expires_at)}</span>
                    ) : null}
                </p>
            );
        case 'failed':
            return (
                <p className="text-sm text-danger">
                    <span className="font-medium">Échec : </span>
                    {download.error?.message ?? 'erreur inconnue.'}
                </p>
            );
        case 'cancelled':
            return <p className="text-sm text-muted">Annulé</p>;
    }
}

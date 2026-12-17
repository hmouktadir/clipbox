import { AlertDialog } from 'radix-ui';
import type { CSSProperties } from 'react';
import type { Download } from '../lib/api';
import { useDownloadActions } from '../lib/downloads';
import { formatBytes, formatDate, formatDateTime, formatEta, formatPercent, formatSpeed, formatTimeCode } from '../lib/format';
import { DownloadIcon, RetryIcon, StopIcon, TrashIcon } from './Icons';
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

/** Apparence du bloc selon l'état : vide en attente, rempli en cours, plein une fois terminé. */
const BLOCK_CLASS: Record<Download['status'], string> = {
    queued: 'border-dashed border-line',
    downloading: 'border-[color-mix(in_srgb,var(--track-color)_45%,transparent)]',
    processing: 'border-[color-mix(in_srgb,var(--track-color)_45%,transparent)]',
    completed:
        'border-[color-mix(in_srgb,var(--track-color)_40%,transparent)] bg-[color-mix(in_srgb,var(--track-color)_11%,transparent)]',
    failed: 'hatched-danger border-danger/50',
    cancelled: 'border-dashed border-line opacity-80',
};

interface DownloadItemProps {
    download: Download;
    /** Affiche la date de création (historique). */
    showDate?: boolean;
}

/**
 * Une piste de la file : le téléchargement est un bloc, comme un clip sur la
 * ligne de temps d'un logiciel de montage, qui se remplit avec la progression.
 * V = vidéo, A = audio.
 */
export function DownloadItem({ download, showDate = false }: DownloadItemProps) {
    const { cancel, retry, remove } = useDownloadActions();
    const actionError = cancel.error ?? retry.error ?? remove.error;
    const clip = clipLabel(download);
    const quality = download.quality === null ? null : (QUALITY_LABELS[download.quality] ?? download.quality);
    const audio = download.format !== 'mp4';
    const running = download.status === 'downloading' || download.status === 'processing';
    const fill = download.status === 'downloading' ? (download.progress ?? 0) : download.status === 'processing' ? 100 : 0;
    const trackStyle = { ['--track-color' as string]: audio ? 'var(--c-audio)' : 'var(--c-video)' } as CSSProperties;

    return (
        <li className="py-1.5" style={trackStyle}>
            <div>
                <div className={`relative overflow-hidden rounded-[6px] border ${BLOCK_CLASS[download.status]}`}>
                    {running ? (
                        <div
                            className="absolute inset-y-0 left-0 bg-[color-mix(in_srgb,var(--track-color)_14%,transparent)] transition-[width] duration-500 ease-out motion-reduce:transition-none"
                            style={{ width: `${fill}%` }}
                            aria-hidden="true"
                        />
                    ) : null}

                    <div className="relative flex">
                        <span
                            className="condensed flex w-7 shrink-0 justify-center bg-[var(--track-color)] pt-2.5 text-sm font-bold text-paper"
                            title={audio ? 'Piste audio' : 'Piste vidéo'}
                            aria-hidden="true"
                        >
                            {audio ? 'A' : 'V'}
                        </span>
                        <div className="flex min-w-0 flex-1 gap-3 p-2.5 sm:gap-4">
                            {download.thumbnail_url ? (
                                <img
                                    src={download.thumbnail_url}
                                    alt=""
                                    referrerPolicy="no-referrer"
                                    loading="lazy"
                                    className="hidden aspect-video w-24 shrink-0 self-start rounded-[3px] bg-line object-cover sm:block"
                                />
                            ) : (
                                <div className="hidden aspect-video w-24 shrink-0 self-start rounded-[3px] bg-line sm:block" aria-hidden="true" />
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
                                <div className="mt-2">
                                    <Status download={download} />
                                </div>
                            </div>
                        </div>
                    </div>

                    <Edge download={download} />
                </div>

                <Actions download={download} actions={{ cancel, retry, remove }} />
                {actionError ? (
                    <p role="alert" className="mt-1.5 text-sm text-danger">
                        {actionError.message}
                    </p>
                ) : null}
            </div>
        </li>
    );

}

interface ActionsProps {
    download: Download;
    actions: ReturnType<typeof useDownloadActions>;
}

function Actions({ download: item, actions: { cancel, retry, remove } }: ActionsProps) {
        const buttons = [];
        if (item.can_cancel) {
            buttons.push(
                <button
                    key="cancel"
                    type="button"
                    className={buttonSecondary}
                    disabled={item.cancel_requested || cancel.isPending}
                    onClick={() => {
                        cancel.mutate(item);
                    }}
                >
                    <StopIcon />
                    {item.cancel_requested ? 'Annulation…' : 'Annuler'}
                </button>,
            );
        }
        if (item.download_url) {
            buttons.push(
                <a key="file" href={item.download_url} download className={buttonSecondary}>
                    <DownloadIcon className="text-accent-text" />
                    Enregistrer le fichier
                </a>,
            );
        }
        if (item.can_retry) {
            buttons.push(
                <button
                    key="retry"
                    type="button"
                    className={buttonSecondary}
                    disabled={retry.isPending}
                    onClick={() => {
                        retry.mutate(item);
                    }}
                >
                    <RetryIcon />
                    Relancer
                </button>,
            );
        }
        if (item.can_delete && !item.can_cancel) {
            buttons.push(
                <DeleteButton
                    key="delete"
                    title={item.title}
                    pending={remove.isPending}
                    onConfirm={() => {
                        remove.mutate(item);
                    }}
                />,
            );
        }
        return buttons.length > 0 ? <div className="mt-1.5 flex flex-wrap items-center gap-1.5">{buttons}</div> : null;
}

/** Liseré du bas du bloc : la progression précise (lue par les lecteurs d'écran). */
function Edge({ download }: { download: Download }) {
    const label = `Progression de « ${download.title} »`;
    const edge = 'absolute inset-x-0 bottom-0 h-[3px] bg-transparent';

    switch (download.status) {
        case 'queued':
            return <ProgressBar value={null} idle label={label} className={edge} />;
        case 'downloading':
            return <ProgressBar value={download.progress} label={label} className={edge} />;
        case 'processing':
            return <ProgressBar value={null} label={label} className={edge} />;
        default:
            return null;
    }
}

function Status({ download }: { download: Download }) {
    switch (download.status) {
        case 'queued':
            return <p className="text-sm text-muted">{download.cancel_requested ? 'Annulation demandée' : 'En attente'}</p>;
        case 'downloading':
            return (
                <p className="figures flex flex-wrap gap-x-4 text-sm text-muted">
                    <span className="text-base text-ink">
                        {download.progress === null ? 'Téléchargement' : formatPercent(download.progress)}
                    </span>
                    {download.speed !== null ? <span>{formatSpeed(download.speed)}</span> : null}
                    {download.eta_seconds !== null ? <span>reste {formatEta(download.eta_seconds)}</span> : null}
                </p>
            );
        case 'processing':
            return <p className="text-sm text-muted">Préparation du fichier final</p>;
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

interface DeleteButtonProps {
    title: string;
    pending: boolean;
    onConfirm: () => void;
}

/** Suppression confirmée dans une boîte de dialogue (focus gardé dedans, Échap pour fermer). */
function DeleteButton({ title, pending, onConfirm }: DeleteButtonProps) {
    return (
        <AlertDialog.Root>
            <AlertDialog.Trigger asChild>
                <button type="button" className={buttonQuiet}>
                    <TrashIcon />
                    Supprimer
                </button>
            </AlertDialog.Trigger>
            <AlertDialog.Portal>
                <AlertDialog.Overlay className="fixed inset-0 z-40 bg-black/50" />
                <AlertDialog.Content className="fixed top-1/2 left-1/2 z-50 w-[min(28rem,calc(100vw-2rem))] -translate-x-1/2 -translate-y-1/2 animate-dialog-in rounded-lg border border-line bg-surface p-6 shadow-panel motion-reduce:animate-none">
                    <AlertDialog.Title className="condensed text-xl font-semibold">Supprimer ce téléchargement ?</AlertDialog.Title>
                    <AlertDialog.Description className="mt-2 text-sm text-muted">
                        « {title} » disparaîtra de l’historique et son fichier sera effacé de ClipBox. Une copie déjà
                        enregistrée sur votre PC n’est pas touchée.
                    </AlertDialog.Description>
                    <div className="mt-6 flex flex-wrap justify-end gap-2">
                        <AlertDialog.Cancel asChild>
                            <button type="button" className={buttonSecondary}>
                                Garder
                            </button>
                        </AlertDialog.Cancel>
                        <AlertDialog.Action asChild>
                            <button type="button" className={buttonDanger} disabled={pending} onClick={onConfirm}>
                                Supprimer définitivement
                            </button>
                        </AlertDialog.Action>
                    </div>
                </AlertDialog.Content>
            </AlertDialog.Portal>
        </AlertDialog.Root>
    );
}

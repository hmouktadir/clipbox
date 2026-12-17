import { RetryIcon } from '../components/Icons';
import { buttonSecondary, panel } from '../components/ui';
import type { SystemHealth } from '../lib/api';
import { formatBytes, formatRelative, formatTime } from '../lib/format';
import { useSystemHealth, YTDLP_MAX_AGE_DAYS, ytDlpVersionAgeDays } from '../lib/system';

type Level = 'ok' | 'warning' | 'error';

export interface Check {
    key: string;
    label: string;
    level: Level;
    value: string;
    /** Ce qu'il faut faire, si quelque chose ne va pas. */
    help?: string;
}

const LEVEL_TEXT: Record<Level, string> = { ok: 'OK', warning: 'Attention', error: 'Problème' };
const LEVEL_CLASS: Record<Level, string> = {
    ok: 'text-ok',
    warning: 'text-accent-text',
    error: 'text-danger',
};
const LEVEL_MARK: Record<Level, string> = {
    ok: 'bg-ok shadow-[0_0_6px_var(--c-ok)]',
    warning: 'bg-accent shadow-[0_0_6px_var(--c-accent)]',
    error: 'bg-danger shadow-[0_0_6px_var(--c-danger)]',
};

/** Couleur du résumé : celle du pire niveau trouvé. */
const SUMMARY_CLASS: Record<Level, string> = { ok: 'text-ok', warning: 'text-accent-text', error: 'text-danger' };

function worstLevel(checks: Check[]): Level {
    return checks.some((check) => check.level === 'error') ? 'error' : checks.some((check) => check.level === 'warning') ? 'warning' : 'ok';
}

const RUNTIME_NAMES: Record<string, string> = { deno: 'Deno', node: 'Node.js', bun: 'Bun', quickjs: 'QuickJS' };

/** Transforme l'état renvoyé par le serveur en vérifications lisibles. */
export function buildChecks(health: SystemHealth, now: Date = new Date()): Check[] {
    const checks: Check[] = [];

    // yt-dlp
    if (!health.yt_dlp.found) {
        checks.push({
            key: 'yt_dlp',
            label: 'yt-dlp',
            level: 'error',
            value: 'Introuvable',
            help: 'Installez yt-dlp ou corrigez YTDLP_PATH dans le fichier .env.',
        });
    } else if (health.yt_dlp.version === null) {
        checks.push({
            key: 'yt_dlp',
            label: 'yt-dlp',
            level: 'warning',
            value: 'Version illisible',
            help: 'yt-dlp ne répond pas normalement : lancez « yt-dlp --version » dans un terminal pour voir l’erreur.',
        });
    } else {
        const age = ytDlpVersionAgeDays(health.yt_dlp.version, now);
        const old = age !== null && age > YTDLP_MAX_AGE_DAYS;
        checks.push({
            key: 'yt_dlp',
            label: 'yt-dlp',
            level: old ? 'warning' : 'ok',
            value: health.yt_dlp.version,
            ...(old
                ? { help: 'Cette version a plus de 3 mois : YouTube change souvent, mettez yt-dlp à jour (yt-dlp -U).' }
                : {}),
        });
    }

    // FFmpeg
    checks.push(
        health.ffmpeg.found
            ? { key: 'ffmpeg', label: 'FFmpeg', level: 'ok', value: health.ffmpeg.version ?? 'Version illisible' }
            : {
                  key: 'ffmpeg',
                  label: 'FFmpeg',
                  level: 'error',
                  value: 'Introuvable',
                  help: 'Sans FFmpeg, ni assemblage MP4, ni MP3, ni extrait. Corrigez FFMPEG_PATH dans le fichier .env.',
              },
    );

    // Runtime JavaScript
    const runtime = RUNTIME_NAMES[health.js_runtime.name] ?? health.js_runtime.name;
    checks.push(
        health.js_runtime.found
            ? {
                  key: 'js_runtime',
                  label: 'Runtime JavaScript',
                  level: 'ok',
                  value: `${runtime} ${health.js_runtime.version ?? ''}`.trim(),
              }
            : {
                  key: 'js_runtime',
                  label: 'Runtime JavaScript',
                  level: 'warning',
                  value: `${runtime} introuvable`,
                  help: 'yt-dlp en a besoin pour YouTube : sans lui, des vidéos ou des qualités peuvent manquer. Corrigez JS_RUNTIME_PATH dans le fichier .env.',
              },
    );

    // Worker
    const workerSeen = health.worker.last_seen_at ? `vu ${formatRelative(health.worker.last_seen_at, now)}` : 'jamais vu';
    checks.push(
        health.worker.alive
            ? { key: 'worker', label: 'Worker', level: 'ok', value: `Actif, ${workerSeen}` }
            : {
                  key: 'worker',
                  label: 'Worker',
                  level: 'error',
                  value: `Arrêté (${workerSeen})`,
                  help: 'Les téléchargements restent en attente. Lancez « composer dev ».',
              },
    );

    // Planificateur
    const schedulerSeen = health.scheduler.last_seen_at
        ? `vu ${formatRelative(health.scheduler.last_seen_at, now)}`
        : 'jamais vu';
    checks.push(
        health.scheduler.alive
            ? { key: 'scheduler', label: 'Planificateur', level: 'ok', value: `Actif, ${schedulerSeen}` }
            : {
                  key: 'scheduler',
                  label: 'Planificateur',
                  level: 'warning',
                  value: `Arrêté (${schedulerSeen})`,
                  help: 'Le nettoyage automatique et la détection des téléchargements bloqués ne tournent pas. Lancez « composer dev ».',
              },
    );

    // Espace disque
    const { free_bytes: free, min_free_bytes: minimum } = health.disk;
    checks.push(
        free === null
            ? { key: 'disk', label: 'Espace disque', level: 'warning', value: 'Mesure impossible' }
            : free < minimum
              ? {
                    key: 'disk',
                    label: 'Espace disque',
                    level: 'error',
                    value: `${formatBytes(free)} libres`,
                    help: `Moins de ${formatBytes(minimum)} libres : les nouveaux téléchargements sont refusés. Libérez de la place.`,
                }
              : { key: 'disk', label: 'Espace disque', level: 'ok', value: `${formatBytes(free)} libres` },
    );

    // Nettoyage automatique
    checks.push({
        key: 'cleanup',
        label: 'Nettoyage automatique',
        level: 'ok',
        value: health.cleanup.enabled
            ? `Fichiers supprimés après ${health.cleanup.retention_days} jour${health.cleanup.retention_days > 1 ? 's' : ''}`
            : 'Désactivé (CLIPBOX_RETENTION_DAYS=0)',
    });

    // File
    const { running, queued } = health.downloads;
    checks.push({
        key: 'queue',
        label: 'File de téléchargement',
        level: 'ok',
        value: `${running} en cours, ${queued} en attente`,
    });

    checks.push({ key: 'php', label: 'PHP', level: 'ok', value: health.php_version });

    return checks;
}

export function DiagnosticPage() {
    const health = useSystemHealth();
    const checks = health.data ? buildChecks(health.data) : [];
    const problems = checks.filter((check) => check.level !== 'ok').length;

    return (
        <div className="space-y-6">
            <div className="flex flex-wrap items-end justify-between gap-4">
                <h1 className="condensed text-3xl font-semibold tracking-tight">Diagnostic</h1>
                <button
                    type="button"
                    className={buttonSecondary}
                    disabled={health.isFetching}
                    onClick={() => {
                        void health.refetch();
                    }}
                >
                    <RetryIcon />
                    {health.isFetching ? 'Vérification…' : 'Vérifier à nouveau'}
                </button>
            </div>

            <div aria-live="polite" aria-busy={health.isFetching}>
                {health.isPending ? (
                    <p className="text-sm text-muted">Vérification de yt-dlp, FFmpeg et du worker…</p>
                ) : health.isError ? (
                    <p role="alert" className="rounded-md bg-danger-soft px-3 py-2 text-sm text-danger">
                        {health.error.message}
                    </p>
                ) : (
                    <p className={`font-medium ${SUMMARY_CLASS[worstLevel(checks)]}`}>
                        {problems === 0
                            ? 'Tout est prêt.'
                            : `${problems} point${problems > 1 ? 's' : ''} à vérifier.`}
                        <span className="figures ml-3 text-sm font-normal text-muted">
                            Vérifié à {formatTime(new Date(health.dataUpdatedAt))}
                        </span>
                    </p>
                )}
            </div>

            {checks.length > 0 ? (
                <div className={`${panel} overflow-x-auto px-4 sm:px-5`}>
                    <table className="w-full border-collapse text-left text-sm">
                        <caption className="sr-only">État de l’installation</caption>
                        <thead>
                            <tr className="border-b border-line text-muted">
                                <th scope="col" className="py-3 pr-4 font-medium">
                                    Élément
                                </th>
                                <th scope="col" className="py-3 pr-4 font-medium">
                                    État
                                </th>
                                <th scope="col" className="py-3 font-medium">
                                    Détail
                                </th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-line">
                            {checks.map((check) => (
                                <tr key={check.key} className="align-top">
                                    <th scope="row" className="py-3 pr-4 font-medium">
                                        {check.label}
                                    </th>
                                    <td className={`py-3 pr-4 whitespace-nowrap ${LEVEL_CLASS[check.level]}`}>
                                        <span
                                            className={`mr-2 inline-block size-2.5 rounded-full align-middle ${LEVEL_MARK[check.level]}`}
                                            aria-hidden="true"
                                        />
                                        {LEVEL_TEXT[check.level]}
                                    </td>
                                    <td className="py-3">
                                        <span className="figures text-base">{check.value}</span>
                                        {check.help ? <p className="mt-1 max-w-prose text-muted">{check.help}</p> : null}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            ) : null}
        </div>
    );
}

/**
 * Client HTTP de l'API ClipBox.
 *
 * Toutes les erreurs remontent sous forme d'ApiError, avec le code et le
 * message français renvoyés par le serveur ({ error: { code, message, details } }).
 */

export const API_BASE = '/api/v1';

export interface ApiErrorBody {
    error: {
        code: string;
        message: string;
        details: Record<string, unknown>;
    };
}

export class ApiError extends Error {
    readonly code: string;
    readonly status: number;
    readonly details: Record<string, unknown>;

    constructor(code: string, message: string, status: number, details: Record<string, unknown> = {}) {
        super(message);
        this.name = 'ApiError';
        this.code = code;
        this.status = status;
        this.details = details;
    }

    /** Erreurs de validation par champ, si le serveur en a renvoyé. */
    get fieldErrors(): Record<string, string[]> {
        const fields = this.details.fields;
        return isRecord(fields) ? (fields as Record<string, string[]>) : {};
    }
}

export const NETWORK_ERROR_CODE = 'CLIENT_NETWORK';

function isRecord(value: unknown): value is Record<string, unknown> {
    return typeof value === 'object' && value !== null && !Array.isArray(value);
}

function isApiErrorBody(value: unknown): value is ApiErrorBody {
    if (!isRecord(value) || !isRecord(value.error)) {
        return false;
    }
    return typeof value.error.code === 'string' && typeof value.error.message === 'string';
}

export interface RequestOptions {
    method?: 'GET' | 'POST' | 'DELETE';
    body?: unknown;
    signal?: AbortSignal;
}

export async function apiRequest<T>(path: string, options: RequestOptions = {}): Promise<T> {
    const headers: Record<string, string> = {
        Accept: 'application/json',
        // Exigé par le serveur pour toute écriture (protection contre les requêtes forgées).
        'X-Requested-With': 'XMLHttpRequest',
    };

    const init: RequestInit = { method: options.method ?? 'GET', headers, credentials: 'same-origin' };

    if (options.body !== undefined) {
        headers['Content-Type'] = 'application/json';
        init.body = JSON.stringify(options.body);
    }
    if (options.signal) {
        init.signal = options.signal;
    }

    let response: Response;
    try {
        response = await fetch(API_BASE + path, init);
    } catch (error) {
        if (error instanceof DOMException && error.name === 'AbortError') {
            throw error;
        }
        throw new ApiError(
            NETWORK_ERROR_CODE,
            'Impossible de joindre ClipBox. Vérifiez que l’application est lancée (composer dev).',
            0,
        );
    }

    if (response.status === 204) {
        return undefined as T;
    }

    const payload: unknown = await response.json().catch(() => null);

    if (!response.ok) {
        if (isApiErrorBody(payload)) {
            throw new ApiError(payload.error.code, payload.error.message, response.status, payload.error.details);
        }
        throw new ApiError('UNEXPECTED_RESPONSE', `Réponse inattendue du serveur (HTTP ${response.status}).`, response.status);
    }

    return payload as T;
}

// --- Types de l'API ------------------------------------------------------------

export type OutputFormat = 'mp4' | 'mp3' | 'm4a';
export type VideoQuality = 'best' | '1080p' | '720p' | '480p';
export type DownloadStatus = 'queued' | 'downloading' | 'processing' | 'completed' | 'failed' | 'cancelled';

export interface Option<V extends string> {
    value: V;
    label: string;
}

export interface VideoMetadata {
    video_id: string;
    source_url: string;
    title: string;
    channel: string | null;
    duration_seconds: number | null;
    thumbnail_url: string;
    max_height: number | null;
    formats: Option<OutputFormat>[];
    qualities: Option<VideoQuality>[];
}

export interface Download {
    id: string;
    video_id: string;
    source_url: string;
    title: string;
    channel: string | null;
    thumbnail_url: string | null;
    duration_seconds: number | null;
    format: OutputFormat;
    format_label: string;
    quality: VideoQuality | null;
    clip_start: number | null;
    clip_end: number | null;
    status: DownloadStatus;
    status_label: string;
    /** Pourcentage 0-100 ; null = inconnu (barre indéterminée). */
    progress: number | null;
    /** Octets par seconde. */
    speed: number | null;
    eta_seconds: number | null;
    file_name: string | null;
    file_size: number | null;
    error: { code: string; message: string } | null;
    cancel_requested: boolean;
    can_cancel: boolean;
    can_retry: boolean;
    can_delete: boolean;
    /** Terminé et fichier encore sur le disque (false après le nettoyage automatique). */
    file_available: boolean;
    download_url: string | null;
    created_at: string;
    started_at: string | null;
    completed_at: string | null;
    expires_at: string | null;
}

export interface Paginated<T> {
    data: T[];
    meta: { current_page: number; last_page: number; per_page: number; total: number };
}

export interface CreateDownloadInput {
    url: string;
    format: OutputFormat;
    quality?: VideoQuality;
    clip_start?: string;
    clip_end?: string;
}

export type DownloadFilter = 'active' | 'finished' | DownloadStatus;

// --- Appels ----------------------------------------------------------------------

export async function analyzeVideo(url: string, signal?: AbortSignal): Promise<VideoMetadata> {
    const options: RequestOptions = { method: 'POST', body: { url } };
    if (signal) {
        options.signal = signal;
    }
    return (await apiRequest<{ data: VideoMetadata }>('/videos/analyze', options)).data;
}

export interface ListDownloadsParams {
    /** Absent = tous les statuts. */
    status?: DownloadFilter | undefined;
    /** Recherche dans le titre, la chaîne ou l'identifiant. */
    q?: string | undefined;
    page?: number | undefined;
    perPage?: number | undefined;
}

export function listDownloads({ status, q, page, perPage = 20 }: ListDownloadsParams): Promise<Paginated<Download>> {
    const query = new URLSearchParams({ per_page: String(perPage) });
    if (status) {
        query.set('status', status);
    }
    if (q !== undefined && q.trim() !== '') {
        query.set('q', q.trim());
    }
    if (page !== undefined && page > 1) {
        query.set('page', String(page));
    }
    return apiRequest<Paginated<Download>>(`/downloads?${query.toString()}`);
}

export async function createDownload(input: CreateDownloadInput): Promise<Download> {
    return (await apiRequest<{ data: Download }>('/downloads', { method: 'POST', body: input })).data;
}

export async function cancelDownload(id: string): Promise<Download> {
    return (await apiRequest<{ data: Download }>(`/downloads/${id}/cancel`, { method: 'POST' })).data;
}

export async function retryDownload(id: string): Promise<Download> {
    return (await apiRequest<{ data: Download }>(`/downloads/${id}/retry`, { method: 'POST' })).data;
}

export function deleteDownload(id: string): Promise<void> {
    return apiRequest<undefined>(`/downloads/${id}`, { method: 'DELETE' });
}

// --- Système ---------------------------------------------------------------------

export interface ServiceState {
    alive: boolean;
    last_seen_at: string | null;
}

export interface SystemStatus {
    worker: ServiceState;
    scheduler: ServiceState;
}

export interface BinaryState {
    found: boolean;
    version: string | null;
}

export interface SystemHealth extends SystemStatus {
    yt_dlp: BinaryState;
    ffmpeg: BinaryState;
    js_runtime: BinaryState & { name: string };
    disk: { free_bytes: number | null; min_free_bytes: number };
    cleanup: { enabled: boolean; retention_days: number };
    downloads: { queued: number; running: number };
    php_version: string;
}

export async function getSystemStatus(): Promise<SystemStatus> {
    return (await apiRequest<{ data: SystemStatus }>('/system/status')).data;
}

export async function getSystemHealth(): Promise<SystemHealth> {
    return (await apiRequest<{ data: SystemHealth }>('/system/health')).data;
}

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

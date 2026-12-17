import { QueryClientProvider } from '@tanstack/react-query';
import { render } from '@testing-library/react';
import type { ReactElement } from 'react';
import { MemoryRouter } from 'react-router';
import { vi } from 'vitest';
import { createQueryClient } from '../App';
import type { Download, VideoMetadata } from '../lib/api';

/**
 * Faux serveur pour les tests : chaque requête est confiée au gestionnaire
 * « MÉTHODE /chemin » correspondant (sans la query string). Aucune requête réseau.
 */
export type Handler = (request: { url: URL; body: unknown }) => Response | Promise<Response>;

export function json(body: unknown, status = 200): Response {
    return new Response(JSON.stringify(body), { status, headers: { 'Content-Type': 'application/json' } });
}

export function apiError(code: string, message: string, status: number, details: Record<string, unknown> = {}): Response {
    return json({ error: { code, message, details } }, status);
}

export function page(data: Download[]): Response {
    return json({ data, meta: { current_page: 1, last_page: 1, per_page: 20, total: data.length } });
}

function toUrl(input: RequestInfo | URL): URL {
    const raw = typeof input === 'string' ? input : input instanceof URL ? input.href : input.url;
    return new URL(raw, 'http://127.0.0.1:8000');
}

/** Réponses par défaut, remplaçables par le test : worker et planificateur actifs. */
export function systemStatus(workerAlive = true): Response {
    const seen = new Date().toISOString();
    return json({
        data: {
            worker: { alive: workerAlive, last_seen_at: workerAlive ? seen : null },
            scheduler: { alive: true, last_seen_at: seen },
        },
    });
}

export function mockApi(overrides: Record<string, Handler>) {
    const handlers: Record<string, Handler> = { 'GET /system/status': () => systemStatus(), ...overrides };
    const fetchMock = vi.fn(async (input: RequestInfo | URL, init?: RequestInit) => {
        const url = toUrl(input);
        const method = init?.method ?? 'GET';
        const key = `${method} ${url.pathname.replace('/api/v1', '')}`;
        const handler = handlers[key];
        if (!handler) {
            throw new Error(`Requête non prévue par le test : ${key}`);
        }
        const body: unknown = typeof init?.body === 'string' ? JSON.parse(init.body) : undefined;
        return handler({ url, body });
    });
    vi.stubGlobal('fetch', fetchMock);
    return fetchMock;
}

/** Appels reçus pour « MÉTHODE /chemin ». */
export function callsTo(fetchMock: ReturnType<typeof mockApi>, key: string): { url: URL; body: unknown }[] {
    return fetchMock.mock.calls
        .map(([input, init]) => ({
            url: toUrl(input),
            method: init?.method ?? 'GET',
            body: typeof init?.body === 'string' ? (JSON.parse(init.body) as unknown) : undefined,
        }))
        .filter((call) => `${call.method} ${call.url.pathname.replace('/api/v1', '')}` === key)
        .map(({ url, body }) => ({ url, body }));
}

export function renderWithClient(ui: ReactElement) {
    const client = createQueryClient();
    client.setDefaultOptions({ queries: { ...client.getDefaultOptions().queries, retry: false } });
    return render(
        <QueryClientProvider client={client}>
            <MemoryRouter>{ui}</MemoryRouter>
        </QueryClientProvider>,
    );
}

export const video: VideoMetadata = {
    video_id: 'dQw4w9WgXcQ',
    source_url: 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
    title: 'Ma vidéo de test',
    channel: 'Une chaîne',
    duration_seconds: 212,
    thumbnail_url: 'https://i.ytimg.com/vi/dQw4w9WgXcQ/hqdefault.jpg',
    max_height: 1080,
    formats: [
        { value: 'mp4', label: 'Vidéo MP4' },
        { value: 'mp3', label: 'Audio MP3' },
        { value: 'm4a', label: 'Audio M4A' },
    ],
    qualities: [
        { value: 'best', label: 'Meilleure' },
        { value: '1080p', label: '1080p' },
        { value: '720p', label: '720p' },
        { value: '480p', label: '480p' },
    ],
};

export function makeDownload(overrides: Partial<Download> = {}): Download {
    return {
        id: '01JF0000000000000000000001',
        video_id: 'dQw4w9WgXcQ',
        source_url: 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
        title: 'Ma vidéo de test',
        channel: 'Une chaîne',
        thumbnail_url: 'https://i.ytimg.com/vi/dQw4w9WgXcQ/hqdefault.jpg',
        duration_seconds: 212,
        format: 'mp4',
        format_label: 'Vidéo MP4',
        quality: '720p',
        clip_start: null,
        clip_end: null,
        status: 'queued',
        status_label: 'En attente',
        progress: null,
        speed: null,
        eta_seconds: null,
        file_name: null,
        file_size: null,
        error: null,
        cancel_requested: false,
        can_cancel: true,
        can_retry: false,
        can_delete: true,
        file_available: false,
        download_url: null,
        created_at: '2026-12-16T10:00:00+00:00',
        started_at: null,
        completed_at: null,
        expires_at: null,
        ...overrides,
    };
}

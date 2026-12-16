import { describe, expect, it, vi } from 'vitest';
import { ApiError, NETWORK_ERROR_CODE, apiRequest } from './api';

function jsonResponse(body: unknown, status = 200): Response {
    return new Response(JSON.stringify(body), { status, headers: { 'Content-Type': 'application/json' } });
}

describe('apiRequest', () => {
    it('préfixe l’URL, envoie les en-têtes requis et le corps JSON', async () => {
        const fetchMock = vi.fn().mockResolvedValue(jsonResponse({ ok: true }));
        vi.stubGlobal('fetch', fetchMock);

        const result = await apiRequest<{ ok: boolean }>('/downloads', { method: 'POST', body: { format: 'mp4' } });

        expect(result).toEqual({ ok: true });
        const [url, init] = fetchMock.mock.calls[0] as [string, RequestInit];
        expect(url).toBe('/api/v1/downloads');
        expect(init.method).toBe('POST');
        expect(init.body).toBe('{"format":"mp4"}');
        expect(init.headers).toMatchObject({
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'Content-Type': 'application/json',
        });
    });

    it('transforme une erreur du serveur en ApiError avec son message français', async () => {
        vi.stubGlobal(
            'fetch',
            vi.fn().mockResolvedValue(
                jsonResponse(
                    {
                        error: {
                            code: 'VALIDATION_FAILED',
                            message: 'Le lien est obligatoire.',
                            details: { fields: { url: ['Le lien est obligatoire.'] } },
                        },
                    },
                    422,
                ),
            ),
        );

        const error = await apiRequest('/videos/analyze', { method: 'POST', body: {} }).catch((e: unknown) => e);

        expect(error).toBeInstanceOf(ApiError);
        const apiError = error as ApiError;
        expect(apiError.code).toBe('VALIDATION_FAILED');
        expect(apiError.status).toBe(422);
        expect(apiError.message).toBe('Le lien est obligatoire.');
        expect(apiError.fieldErrors).toEqual({ url: ['Le lien est obligatoire.'] });
    });

    it('signale clairement un serveur injoignable', async () => {
        vi.stubGlobal('fetch', vi.fn().mockRejectedValue(new TypeError('Failed to fetch')));

        const error = (await apiRequest('/downloads').catch((e: unknown) => e)) as ApiError;

        expect(error.code).toBe(NETWORK_ERROR_CODE);
        expect(error.status).toBe(0);
        expect(error.message).toContain('composer dev');
    });

    it('gère une réponse d’erreur qui n’est pas au format attendu', async () => {
        vi.stubGlobal('fetch', vi.fn().mockResolvedValue(new Response('<html>', { status: 502 })));

        const error = (await apiRequest('/downloads').catch((e: unknown) => e)) as ApiError;

        expect(error.code).toBe('UNEXPECTED_RESPONSE');
        expect(error.message).toContain('502');
    });

    it('renvoie undefined pour une réponse 204', async () => {
        vi.stubGlobal('fetch', vi.fn().mockResolvedValue(new Response(null, { status: 204 })));

        await expect(apiRequest('/downloads/1', { method: 'DELETE' })).resolves.toBeUndefined();
    });
});

import { QueryClientProvider } from '@tanstack/react-query';
import { act, render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MemoryRouter, Route, Routes, useLocation } from 'react-router';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { createQueryClient } from '../App';
import type { Download } from '../lib/api';
import { callsTo, json, makeDownload, mockApi } from '../test/api';
import { HistoryPage, SEARCH_DEBOUNCE_MS } from './HistoryPage';

function pageOf(data: Download[], meta: Partial<{ current_page: number; last_page: number; total: number }> = {}) {
    return json({ data, meta: { current_page: 1, last_page: 1, per_page: 20, total: data.length, ...meta } });
}

function LocationSpy() {
    const current = useLocation();
    return <output data-testid="location">{current.pathname + current.search}</output>;
}

const currentLocation = () => screen.getByTestId('location').textContent;

function renderHistory(path = '/historique') {
    const client = createQueryClient();
    client.setDefaultOptions({ queries: { ...client.getDefaultOptions().queries, retry: false } });
    return render(
        <QueryClientProvider client={client}>
            <MemoryRouter initialEntries={[path]}>
                <Routes>
                    <Route path="/historique" element={<HistoryPage />} />
                    <Route path="/" element={<p>Accueil</p>} />
                </Routes>
                <LocationSpy />
            </MemoryRouter>
        </QueryClientProvider>,
    );
}

const lastQuery = (api: ReturnType<typeof mockApi>) => callsTo(api, 'GET /downloads').at(-1)?.url.searchParams;

afterEach(() => {
    vi.useRealTimers();
});

describe('Historique', () => {
    it('liste les téléchargements avec leur date et le total', async () => {
        mockApi({
            'GET /downloads': () =>
                pageOf([makeDownload({ status: 'completed', can_cancel: false, created_at: '2026-12-16T13:01:00Z' })], { total: 1 }),
        });
        renderHistory();

        expect(await screen.findByText('1 téléchargement')).toBeInTheDocument();
        expect(screen.getByRole('heading', { level: 3, name: 'Ma vidéo de test' })).toBeInTheDocument();
        expect(screen.getByText(/16 déc\. 2026/)).toBeInTheDocument();
    });

    it('applique la recherche après une pause dans la saisie et revient à la page 1', async () => {
        vi.useFakeTimers({ shouldAdvanceTime: true });
        const user = userEvent.setup({ advanceTimers: (ms) => vi.advanceTimersByTime(ms) });
        const api = mockApi({ 'GET /downloads': () => pageOf([], { total: 0 }) });
        renderHistory('/historique?page=3');
        await screen.findByText('Aucun téléchargement pour l’instant.', { exact: false });

        await user.type(screen.getByRole('searchbox', { name: 'Rechercher' }), 'zoo');
        const before = callsTo(api, 'GET /downloads').length;
        expect(lastQuery(api)?.get('q')).toBeNull();

        await act(() => vi.advanceTimersByTimeAsync(SEARCH_DEBOUNCE_MS));
        await waitFor(() => {
            expect(lastQuery(api)?.get('q')).toBe('zoo');
        });
        expect(callsTo(api, 'GET /downloads').length).toBe(before + 1);
        expect(lastQuery(api)?.get('page')).toBeNull();
        expect(currentLocation()).toBe('/historique?q=zoo');
    });

    it('filtre par statut', async () => {
        const user = userEvent.setup();
        const api = mockApi({ 'GET /downloads': () => pageOf([]) });
        renderHistory();
        await screen.findByText(/Aucun téléchargement/);

        await user.selectOptions(screen.getByRole('combobox', { name: 'Statut' }), 'En échec');

        await waitFor(() => {
            expect(lastQuery(api)?.get('status')).toBe('failed');
        });
        expect(currentLocation()).toBe('/historique?statut=failed');
        expect(await screen.findByText('Aucun téléchargement avec ce statut.')).toBeInTheDocument();
    });

    it('reprend les filtres de l’adresse', async () => {
        const api = mockApi({ 'GET /downloads': () => pageOf([], { total: 0 }) });
        renderHistory('/historique?q=concert&statut=completed&page=2');

        await waitFor(() => {
            expect(lastQuery(api)?.get('q')).toBe('concert');
        });
        expect(lastQuery(api)?.get('status')).toBe('completed');
        expect(screen.getByRole('searchbox', { name: 'Rechercher' })).toHaveValue('concert');
        expect(screen.getByRole('combobox', { name: 'Statut' })).toHaveValue('completed');
    });

    it('pagine', async () => {
        const user = userEvent.setup();
        const api = mockApi({
            'GET /downloads': ({ url }) => {
                const page = Number(url.searchParams.get('page') ?? '1');
                return pageOf([makeDownload({ id: `01JF000000000000000000000${page}`, title: `Vidéo page ${page}`, status: 'completed', can_cancel: false })], {
                    current_page: page,
                    last_page: 3,
                    total: 41,
                });
            },
        });
        renderHistory();

        const nav = await screen.findByRole('navigation', { name: 'Pagination' });
        expect(within(nav).getByText('Page 1 sur 3')).toBeInTheDocument();
        expect(within(nav).getByRole('button', { name: 'Page précédente' })).toBeDisabled();

        await user.click(within(nav).getByRole('button', { name: 'Page suivante' }));
        expect(await screen.findByText('Vidéo page 2')).toBeInTheDocument();
        expect(currentLocation()).toBe('/historique?page=2');
        expect(lastQuery(api)?.get('page')).toBe('2');

        await user.click(screen.getByRole('button', { name: 'Page précédente' }));
        expect(await screen.findByText('Vidéo page 1')).toBeInTheDocument();
        expect(currentLocation()).toBe('/historique');
    });

    it('propose d’effacer les filtres quand rien ne correspond', async () => {
        const user = userEvent.setup();
        mockApi({ 'GET /downloads': ({ url }) => pageOf(url.searchParams.get('q') ? [] : [makeDownload({ status: 'completed', can_cancel: false })]) });
        renderHistory('/historique?q=introuvable');

        expect(await screen.findByText('Aucun téléchargement ne correspond à « introuvable ».')).toBeInTheDocument();
        await user.click(screen.getByRole('button', { name: 'Effacer les filtres' }));

        expect(await screen.findByRole('heading', { level: 3, name: 'Ma vidéo de test' })).toBeInTheDocument();
        expect(screen.getByRole('searchbox', { name: 'Rechercher' })).toHaveValue('');
        expect(currentLocation()).toBe('/historique');
    });

    it('revient à la dernière page si la page demandée n’existe plus', async () => {
        mockApi({
            'GET /downloads': ({ url }) => {
                const page = Number(url.searchParams.get('page') ?? '1');
                return pageOf(page > 2 ? [] : [makeDownload({ status: 'completed', can_cancel: false })], { current_page: page, last_page: 2, total: 21 });
            },
        });
        renderHistory('/historique?page=5');

        await waitFor(() => {
            expect(currentLocation()).toBe('/historique?page=2');
        });
    });
});

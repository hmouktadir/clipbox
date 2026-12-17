import { act, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import type { Download } from '../lib/api';
import { POLL_INTERVAL_MS } from '../lib/downloads';
import { apiError, callsTo, json, makeDownload, mockApi, page, renderWithClient, systemStatus } from '../test/api';
import { DownloadQueue } from './DownloadQueue';

/** Faux serveur dont les listes changent au fil du test. */
function lists(initial: { active?: Download[]; finished?: Download[] } = {}) {
    const state = { active: initial.active ?? [], finished: initial.finished ?? [] };
    const handler = ({ url }: { url: URL }) =>
        page(url.searchParams.get('status') === 'active' ? state.active : state.finished);
    return { state, handler };
}

function sectionNamed(name: string) {
    return screen.getByRole('region', { name: new RegExp(`^${name}`) });
}

describe('File des téléchargements', () => {
    it('affiche les états vides', async () => {
        mockApi({ 'GET /downloads': lists().handler });
        renderWithClient(<DownloadQueue />);

        expect(await screen.findByText(/Aucun téléchargement en cours/)).toBeInTheDocument();
        expect(await screen.findByText('Les téléchargements terminés apparaîtront ici.')).toBeInTheDocument();
    });

    it('affiche la progression, la vitesse et le temps restant', async () => {
        const download = makeDownload({
            status: 'downloading',
            status_label: 'Téléchargement',
            progress: 42.7,
            speed: 2_411_724,
            eta_seconds: 75,
            clip_start: 10,
            clip_end: 95,
        });
        mockApi({ 'GET /downloads': lists({ active: [download] }).handler });
        renderWithClient(<DownloadQueue />);

        const bar = await screen.findByRole('progressbar', { name: 'Progression de « Ma vidéo de test »' });
        expect(bar).toHaveAttribute('aria-valuenow', '42');
        const row = within(sectionNamed('En cours'));
        expect(row.getByText('42 %')).toBeInTheDocument();
        expect(row.getByText('2,3 Mo/s')).toBeInTheDocument();
        expect(row.getByText('reste 1 min 15 s')).toBeInTheDocument();
        expect(row.getByText('Extrait 0:10 à 1:35')).toBeInTheDocument();
        expect(row.getByText('720p')).toBeInTheDocument();
    });

    it('montre une barre indéterminée quand la progression est inconnue (extrait, traitement)', async () => {
        mockApi({
            'GET /downloads': lists({
                active: [
                    makeDownload({ id: '01JF0000000000000000000001', status: 'downloading', progress: null }),
                    makeDownload({ id: '01JF0000000000000000000002', status: 'processing', progress: 100 }),
                ],
            }).handler,
        });
        renderWithClient(<DownloadQueue />);

        const bars = await screen.findAllByRole('progressbar');
        bars.forEach((bar) => {
            expect(bar).not.toHaveAttribute('aria-valuenow');
            expect(bar).toHaveAttribute('aria-valuetext', 'En cours, durée inconnue');
        });
        expect(screen.getByText('Préparation du fichier final')).toBeInTheDocument();
    });

    it('propose le fichier d’un téléchargement terminé et l’erreur d’un échec', async () => {
        mockApi({
            'GET /downloads': lists({
                finished: [
                    makeDownload({
                        id: '01JF0000000000000000000003',
                        status: 'completed',
                        status_label: 'Terminé',
                        file_size: 13_002_342,
                        can_cancel: false,
                        download_url: '/api/v1/downloads/01JF0000000000000000000003/file',
                        file_available: true,
                    }),
                    makeDownload({
                        id: '01JF0000000000000000000004',
                        title: 'Vidéo privée',
                        status: 'failed',
                        status_label: 'Échec',
                        can_cancel: false,
                        can_retry: true,
                        error: { code: 'VIDEO_PRIVATE', message: 'Cette vidéo est privée.' },
                    }),
                ],
            }).handler,
        });
        renderWithClient(<DownloadQueue />);

        const link = await screen.findByRole('link', { name: 'Enregistrer le fichier' });
        expect(link).toHaveAttribute('href', '/api/v1/downloads/01JF0000000000000000000003/file');
        expect(screen.getByText('12,4 Mo')).toBeInTheDocument();
        expect(screen.getByText('Cette vidéo est privée.')).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'Relancer' })).toBeInTheDocument();
    });

    it('annule un téléchargement en cours puis recharge la file', async () => {
        const user = userEvent.setup();
        const { state, handler } = lists({ active: [makeDownload({ status: 'downloading', progress: 10 })] });
        const api = mockApi({
            'GET /downloads': handler,
            'POST /downloads/01JF0000000000000000000001/cancel': () => {
                state.active = [makeDownload({ status: 'downloading', progress: 10, cancel_requested: true })];
                return json({ data: state.active[0] }, 202);
            },
        });
        renderWithClient(<DownloadQueue />);

        await user.click(await screen.findByRole('button', { name: 'Annuler' }));

        expect(await screen.findByRole('button', { name: 'Annulation…' })).toBeDisabled();
        expect(callsTo(api, 'POST /downloads/01JF0000000000000000000001/cancel')).toHaveLength(1);
    });

    it('demande une confirmation avant de supprimer', async () => {
        const user = userEvent.setup();
        const done = makeDownload({ status: 'completed', status_label: 'Terminé', can_cancel: false });
        const { state, handler } = lists({ finished: [done] });
        const api = mockApi({
            'GET /downloads': handler,
            'DELETE /downloads/01JF0000000000000000000001': () => {
                state.finished = [];
                return new Response(null, { status: 204 });
            },
        });
        renderWithClient(<DownloadQueue />);

        await user.click(await screen.findByRole('button', { name: 'Supprimer' }));
        await user.click(screen.getByRole('button', { name: 'Garder' }));
        expect(callsTo(api, 'DELETE /downloads/01JF0000000000000000000001')).toHaveLength(0);

        await user.click(screen.getByRole('button', { name: 'Supprimer' }));
        await user.click(screen.getByRole('button', { name: 'Supprimer définitivement' }));

        expect(await screen.findByText('Les téléchargements terminés apparaîtront ici.')).toBeInTheDocument();
        expect(callsTo(api, 'DELETE /downloads/01JF0000000000000000000001')).toHaveLength(1);
    });

    it('affiche l’erreur d’une action refusée', async () => {
        const user = userEvent.setup();
        mockApi({
            'GET /downloads': lists({
                finished: [makeDownload({ status: 'failed', can_cancel: false, can_retry: true })],
            }).handler,
            'POST /downloads/01JF0000000000000000000001/retry': () =>
                apiError('TOO_MANY_PENDING', 'Trop de téléchargements en attente.', 429),
        });
        renderWithClient(<DownloadQueue />);

        await user.click(await screen.findByRole('button', { name: 'Relancer' }));

        expect(await screen.findByRole('alert')).toHaveTextContent('Trop de téléchargements en attente.');
    });

    it('propose de réessayer si la liste ne se charge pas', async () => {
        const user = userEvent.setup();
        let fail = true;
        mockApi({
            'GET /downloads': () => (fail ? apiError('INTERNAL_ERROR', 'Erreur interne.', 500) : page([])),
        });
        renderWithClient(<DownloadQueue />);

        const alerts = await screen.findAllByRole('alert');
        expect(alerts[0]).toHaveTextContent('Erreur interne.');

        fail = false;
        await user.click(within(sectionNamed('En cours')).getByRole('button', { name: 'Réessayer' }));
        expect(await screen.findByText(/Aucun téléchargement en cours/)).toBeInTheDocument();
    });
});

describe('Rafraîchissement de la file', () => {
    beforeEach(() => {
        vi.useFakeTimers({ shouldAdvanceTime: true });
    });

    afterEach(() => {
        vi.useRealTimers();
    });

    it('interroge chaque seconde tant qu’un téléchargement est actif, puis s’arrête et annonce la fin', async () => {
        const running = makeDownload({ status: 'downloading', progress: 50 });
        const { state, handler } = lists({ active: [running] });
        const api = mockApi({ 'GET /downloads': handler });
        renderWithClient(<DownloadQueue />);

        await screen.findByRole('progressbar');
        const activeCalls = () => callsTo(api, 'GET /downloads').filter((c) => c.url.searchParams.get('status') === 'active').length;
        const before = activeCalls();

        await act(() => vi.advanceTimersByTimeAsync(POLL_INTERVAL_MS));
        await waitFor(() => {
            expect(activeCalls()).toBe(before + 1);
        });

        // Le téléchargement se termine : il quitte la file et rejoint les derniers téléchargements.
        state.active = [];
        state.finished = [{ ...running, status: 'completed', status_label: 'Terminé', can_cancel: false }];
        await act(() => vi.advanceTimersByTimeAsync(POLL_INTERVAL_MS));

        expect(await screen.findByText(/Aucun téléchargement en cours/)).toBeInTheDocument();
        expect(await screen.findByText('« Ma vidéo de test » : terminé.')).toBeInTheDocument();

        const settled = activeCalls();
        await act(() => vi.advanceTimersByTimeAsync(POLL_INTERVAL_MS * 5));
        expect(activeCalls()).toBe(settled);
    });
});

describe('Avertissement du worker', () => {
    it('prévient quand le worker ne tourne pas', async () => {
        mockApi({ 'GET /downloads': lists({ active: [makeDownload()] }).handler, 'GET /system/status': () => systemStatus(false) });
        renderWithClient(<DownloadQueue />);

        expect(await screen.findByText('Le worker ne tourne pas : les téléchargements resteront en attente.')).toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'Voir le diagnostic' })).toHaveAttribute('href', '/diagnostic');
    });

    it('ne dit rien quand le worker tourne', async () => {
        mockApi({ 'GET /downloads': lists({ active: [makeDownload()] }).handler });
        renderWithClient(<DownloadQueue />);

        await screen.findByRole('progressbar');
        expect(screen.queryByText(/Le worker ne tourne pas/)).not.toBeInTheDocument();
    });
});

describe('Fichiers conservés et supprimés', () => {
    it('indique la date de suppression prévue, ou un fichier déjà supprimé', async () => {
        mockApi({
            'GET /downloads': lists({
                finished: [
                    makeDownload({
                        id: '01JF0000000000000000000005',
                        status: 'completed',
                        can_cancel: false,
                        file_available: true,
                        download_url: '/api/v1/downloads/01JF0000000000000000000005/file',
                        expires_at: '2026-12-23T10:00:00Z',
                    }),
                    makeDownload({
                        id: '01JF0000000000000000000006',
                        title: 'Ancienne vidéo',
                        status: 'completed',
                        can_cancel: false,
                        file_available: false,
                        download_url: null,
                    }),
                ],
            }).handler,
        });
        renderWithClient(<DownloadQueue />);

        expect(await screen.findByText('Conservé jusqu’au 23 décembre 2026')).toBeInTheDocument();
        expect(screen.getByText('Fichier supprimé par le nettoyage automatique')).toBeInTheDocument();
        expect(screen.getAllByRole('link', { name: 'Enregistrer le fichier' })).toHaveLength(1);
        expect(screen.getByRole('link', { name: 'Voir tout l’historique' })).toHaveAttribute('href', '/historique');
    });
});

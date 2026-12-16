import { fireEvent, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import { apiError, callsTo, json, makeDownload, mockApi, page, renderWithClient, video } from '../test/api';
import { HomePage } from './HomePage';

function emptyLists() {
    return {
        'GET /downloads': () => page([]),
    };
}

describe('Accueil : analyse du lien', () => {
    it('analyse le lien, montre l’aperçu et les options disponibles', async () => {
        const user = userEvent.setup();
        const api = mockApi({ ...emptyLists(), 'POST /videos/analyze': () => json({ data: video }) });
        renderWithClient(<HomePage />);

        await user.type(screen.getByLabelText('Lien YouTube'), 'https://youtu.be/dQw4w9WgXcQ');
        await user.click(screen.getByRole('button', { name: 'Analyser' }));

        expect(await screen.findByRole('heading', { level: 2, name: 'Ma vidéo de test' })).toBeInTheDocument();
        expect(screen.getByText('Une chaîne')).toBeInTheDocument();
        expect(screen.getByText('3:32')).toBeInTheDocument();
        expect(callsTo(api, 'POST /videos/analyze')[0]?.body).toEqual({ url: 'https://youtu.be/dQw4w9WgXcQ' });

        expect(screen.getByRole('radio', { name: 'Vidéo MP4' })).toBeChecked();
        expect(screen.getByRole('radio', { name: 'Meilleure' })).toBeChecked();

        // La qualité ne concerne que la vidéo.
        await user.click(screen.getByRole('radio', { name: 'Audio MP3' }));
        expect(screen.queryByRole('group', { name: 'Qualité maximale' })).not.toBeInTheDocument();
    });

    it('lance l’analyse dès qu’un lien est collé', async () => {
        const api = mockApi({ ...emptyLists(), 'POST /videos/analyze': () => json({ data: video }) });
        renderWithClient(<HomePage />);

        fireEvent.paste(screen.getByLabelText('Lien YouTube'), {
            clipboardData: { getData: () => ' https://www.youtube.com/watch?v=dQw4w9WgXcQ ' },
        });

        expect(await screen.findByRole('heading', { level: 2, name: 'Ma vidéo de test' })).toBeInTheDocument();
        expect(screen.getByLabelText('Lien YouTube')).toHaveValue('https://www.youtube.com/watch?v=dQw4w9WgXcQ');
        expect(callsTo(api, 'POST /videos/analyze')).toHaveLength(1);
    });

    it('demande un lien si le champ est vide, sans appeler le serveur', async () => {
        const user = userEvent.setup();
        const api = mockApi(emptyLists());
        renderWithClient(<HomePage />);

        await user.click(screen.getByRole('button', { name: 'Analyser' }));

        expect(screen.getByRole('alert')).toHaveTextContent('Collez le lien d’une vidéo YouTube.');
        expect(screen.getByLabelText('Lien YouTube')).toHaveAttribute('aria-invalid', 'true');
        expect(callsTo(api, 'POST /videos/analyze')).toHaveLength(0);
    });

    it.each([
        ['INVALID_URL', 'Ce lien n’est pas un lien YouTube valide.', 422],
        ['VIDEO_PRIVATE', 'Cette vidéo est privée.', 422],
        ['YTDLP_OUTDATED', 'yt-dlp semble obsolète : mettez-le à jour.', 502],
    ])('affiche l’erreur %s renvoyée par le serveur', async (code, message, status) => {
        const user = userEvent.setup();
        mockApi({ ...emptyLists(), 'POST /videos/analyze': () => apiError(code, message, status) });
        renderWithClient(<HomePage />);

        await user.type(screen.getByLabelText('Lien YouTube'), 'https://youtu.be/dQw4w9WgXcQ');
        await user.click(screen.getByRole('button', { name: 'Analyser' }));

        expect(await screen.findByRole('alert')).toHaveTextContent(message);
        expect(screen.getByLabelText('Lien YouTube')).toHaveAccessibleDescription(message);
    });
});

describe('Accueil : lancement du téléchargement', () => {
    async function analyzed(handlers: Parameters<typeof mockApi>[0] = {}) {
        const user = userEvent.setup();
        const api = mockApi({ ...emptyLists(), 'POST /videos/analyze': () => json({ data: video }), ...handlers });
        renderWithClient(<HomePage />);
        await user.type(screen.getByLabelText('Lien YouTube'), 'https://youtu.be/dQw4w9WgXcQ');
        await user.click(screen.getByRole('button', { name: 'Analyser' }));
        await screen.findByRole('heading', { level: 2, name: 'Ma vidéo de test' });
        return { user, api };
    }

    it('envoie le lien canonique, le format et la qualité choisis', async () => {
        const { user, api } = await analyzed({ 'POST /downloads': () => json({ data: makeDownload() }, 202) });

        await user.click(screen.getByRole('radio', { name: '720p' }));
        await user.click(screen.getByRole('button', { name: 'Télécharger' }));

        expect(await screen.findByText(/Téléchargement lancé/)).toBeInTheDocument();
        expect(callsTo(api, 'POST /downloads')[0]?.body).toEqual({
            url: 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
            format: 'mp4',
            quality: '720p',
        });
        // La file est rechargée pour afficher le nouveau téléchargement.
        await waitFor(() => {
            expect(callsTo(api, 'GET /downloads').length).toBeGreaterThan(2);
        });
    });

    it('n’envoie pas de qualité en audio et transmet l’extrait choisi', async () => {
        const { user, api } = await analyzed({ 'POST /downloads': () => json({ data: makeDownload() }, 202) });

        await user.click(screen.getByRole('radio', { name: 'Audio MP3' }));
        await user.click(screen.getByRole('checkbox', { name: 'Ne garder qu’un passage' }));
        const start = screen.getByLabelText('Début');
        await user.clear(start);
        await user.type(start, '0:10{Enter}');
        const end = screen.getByLabelText('Fin');
        await user.clear(end);
        await user.type(end, '1:35{Enter}');
        await user.click(screen.getByRole('button', { name: 'Télécharger' }));

        await screen.findByText(/Téléchargement lancé/);
        expect(callsTo(api, 'POST /downloads')[0]?.body).toEqual({
            url: 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
            format: 'mp3',
            clip_start: '0:10',
            clip_end: '1:35',
        });
    });

    it('affiche sous le champ une erreur de validation de l’extrait', async () => {
        const { user } = await analyzed({
            'POST /downloads': () =>
                apiError('VALIDATION_FAILED', 'Données invalides.', 422, {
                    fields: { clip_end: ['La fin de l’extrait doit être après son début.'] },
                }),
        });

        await user.click(screen.getByRole('checkbox', { name: 'Ne garder qu’un passage' }));
        await user.click(screen.getByRole('button', { name: 'Télécharger' }));

        expect(await screen.findByLabelText('Fin')).toHaveAccessibleDescription('La fin de l’extrait doit être après son début.');
        expect(screen.queryByRole('alert')).not.toBeInTheDocument();
    });

    it('affiche une erreur générale (disque plein, trop de téléchargements)', async () => {
        const { user } = await analyzed({
            'POST /downloads': () => apiError('DISK_FULL', 'Espace disque insuffisant.', 507),
        });

        await user.click(screen.getByRole('button', { name: 'Télécharger' }));

        expect(await screen.findByRole('alert')).toHaveTextContent('Espace disque insuffisant.');
    });
});

describe('Accueil : extrait d’une vidéo 4K', () => {
    it('signale que l’extrait sera en 1080p si « Meilleure » est choisie', async () => {
        const user = userEvent.setup();
        mockApi({ ...emptyLists(), 'POST /videos/analyze': () => json({ data: { ...video, max_height: 2160 } }) });
        renderWithClient(<HomePage />);
        await user.type(screen.getByLabelText('Lien YouTube'), 'https://youtu.be/dQw4w9WgXcQ');
        await user.click(screen.getByRole('button', { name: 'Analyser' }));
        await screen.findByRole('heading', { level: 2, name: 'Ma vidéo de test' });

        await user.click(screen.getByRole('checkbox', { name: 'Ne garder qu’un passage' }));
        expect(screen.getByText(/L’extrait sera en 1080p/)).toBeInTheDocument();

        await user.click(screen.getByRole('radio', { name: '720p' }));
        expect(screen.queryByText(/L’extrait sera en 1080p/)).not.toBeInTheDocument();

        await user.click(screen.getByRole('radio', { name: 'Audio MP3' }));
        expect(screen.queryByText(/L’extrait sera en 1080p/)).not.toBeInTheDocument();
    });

    it('ne dit rien pour une vidéo de 1080p ou moins', async () => {
        const user = userEvent.setup();
        mockApi({ ...emptyLists(), 'POST /videos/analyze': () => json({ data: video }) });
        renderWithClient(<HomePage />);
        await user.type(screen.getByLabelText('Lien YouTube'), 'https://youtu.be/dQw4w9WgXcQ');
        await user.click(screen.getByRole('button', { name: 'Analyser' }));
        await screen.findByRole('heading', { level: 2, name: 'Ma vidéo de test' });

        await user.click(screen.getByRole('checkbox', { name: 'Ne garder qu’un passage' }));
        expect(screen.queryByText(/L’extrait sera en 1080p/)).not.toBeInTheDocument();
    });
});

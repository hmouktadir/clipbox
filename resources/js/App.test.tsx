import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MemoryRouter } from 'react-router';
import { beforeEach, describe, expect, it } from 'vitest';
import { App } from './App';
import { THEME_STORAGE_KEY } from './lib/theme';
import { mockApi, page } from './test/api';

function renderAt(path: string) {
    return render(
        <MemoryRouter initialEntries={[path]}>
            <App />
        </MemoryRouter>,
    );
}

describe('App', () => {
    beforeEach(() => {
        mockApi({ 'GET /downloads': () => page([]) });
    });

    it('affiche la page d’accueil dans la mise en page', () => {
        renderAt('/');

        expect(screen.getByRole('heading', { level: 1, name: 'Télécharger une vidéo' })).toBeInTheDocument();
        expect(screen.getByRole('navigation', { name: 'Navigation principale' })).toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'Accueil' })).toHaveAttribute('aria-current', 'page');
        expect(screen.getByRole('link', { name: 'Historique' })).toHaveAttribute('href', '/historique');
        expect(screen.getByRole('link', { name: 'Diagnostic' })).toHaveAttribute('href', '/diagnostic');
        expect(screen.getByRole('link', { name: 'Aller au contenu' })).toHaveAttribute('href', '#contenu');
    });

    it('affiche une page introuvable pour une adresse inconnue', () => {
        renderAt('/nexiste-pas');

        expect(screen.getByRole('heading', { name: 'Page introuvable' })).toBeInTheDocument();
    });

    it('bascule le thème au clavier et mémorise le choix', async () => {
        const user = userEvent.setup();
        renderAt('/');

        const toggle = screen.getByRole('button', { name: 'Mode sombre' });
        expect(toggle).toHaveAttribute('aria-pressed', 'false');

        toggle.focus();
        await user.keyboard('{Enter}');

        expect(document.documentElement).toHaveClass('dark');
        expect(localStorage.getItem(THEME_STORAGE_KEY)).toBe('dark');
        expect(screen.getByRole('button', { name: 'Mode clair' })).toHaveAttribute('aria-pressed', 'true');
    });
});

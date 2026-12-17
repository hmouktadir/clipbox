import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import type { SystemHealth } from '../lib/api';
import { ytDlpVersionAgeDays } from '../lib/system';
import { apiError, callsTo, json, mockApi, renderWithClient } from '../test/api';
import { buildChecks, DiagnosticPage } from './DiagnosticPage';

const NOW = new Date('2026-12-17T10:00:00Z');

function health(overrides: Partial<SystemHealth> = {}): SystemHealth {
    return {
        worker: { alive: true, last_seen_at: '2026-12-17T09:59:57Z' },
        scheduler: { alive: true, last_seen_at: '2026-12-17T09:59:30Z' },
        yt_dlp: { found: true, version: '2026.12.12' },
        ffmpeg: { found: true, version: '9.1-essentials_build-www.gyan.dev' },
        js_runtime: { name: 'deno', found: true, version: '2.9.9' },
        disk: { free_bytes: 120 * 1024 ** 3, min_free_bytes: 2 * 1024 ** 3 },
        cleanup: { enabled: true, retention_days: 7 },
        downloads: { queued: 2, running: 1 },
        php_version: '8.2.12',
        ...overrides,
    };
}

const check = (h: SystemHealth, key: string) => buildChecks(h, NOW).find((c) => c.key === key);

describe('Vérifications du diagnostic', () => {
    it('tout est au vert sur une installation qui fonctionne', () => {
        const checks = buildChecks(health(), NOW);

        expect(checks.every((c) => c.level === 'ok')).toBe(true);
        expect(check(health(), 'worker')?.value).toBe('Actif, vu il y a 3\u00a0s');
        expect(check(health(), 'js_runtime')?.value).toBe('Deno 2.9.9');
        expect(check(health(), 'disk')?.value).toBe('120\u00a0Go libres');
        expect(check(health(), 'cleanup')?.value).toBe('Fichiers supprimés après 7 jours');
        expect(check(health(), 'queue')?.value).toBe('1 en cours, 2 en attente');
    });

    it('signale un worker arrêté et dit quoi faire', () => {
        const c = check(health({ worker: { alive: false, last_seen_at: '2026-12-17T09:50:00Z' } }), 'worker');

        expect(c?.level).toBe('error');
        expect(c?.value).toBe('Arrêté (vu il y a 10\u00a0min)');
        expect(c?.help).toContain('composer dev');
        expect(check(health({ worker: { alive: false, last_seen_at: null } }), 'worker')?.value).toBe('Arrêté (jamais vu)');
    });

    it('signale les outils absents', () => {
        expect(check(health({ yt_dlp: { found: false, version: null } }), 'yt_dlp')).toMatchObject({ level: 'error', value: 'Introuvable' });
        expect(check(health({ ffmpeg: { found: false, version: null } }), 'ffmpeg')?.help).toContain('FFMPEG_PATH');
        expect(check(health({ js_runtime: { name: 'deno', found: false, version: null } }), 'js_runtime')).toMatchObject({
            level: 'warning',
            value: 'Deno introuvable',
        });
    });

    it('conseille de mettre à jour un yt-dlp de plus de 3 mois', () => {
        expect(check(health({ yt_dlp: { found: true, version: '2026.08.01' } }), 'yt_dlp')).toMatchObject({ level: 'warning' });
        expect(check(health({ yt_dlp: { found: true, version: '2026.10.01' } }), 'yt_dlp')?.level).toBe('ok');
        expect(ytDlpVersionAgeDays('2026.12.12', NOW)).toBe(5);
        expect(ytDlpVersionAgeDays('inconnue', NOW)).toBeNull();
    });

    it('signale un disque presque plein et un planificateur arrêté', () => {
        expect(check(health({ disk: { free_bytes: 1024 ** 3, min_free_bytes: 2 * 1024 ** 3 } }), 'disk')).toMatchObject({
            level: 'error',
            value: '1\u00a0Go libres',
        });
        expect(check(health({ scheduler: { alive: false, last_seen_at: null } }), 'scheduler')?.level).toBe('warning');
        expect(check(health({ cleanup: { enabled: false, retention_days: 0 } }), 'cleanup')?.value).toBe(
            'Désactivé (CLIPBOX_RETENTION_DAYS=0)',
        );
    });
});

describe('Page Diagnostic', () => {
    it('affiche le résumé et le tableau, et vérifie à nouveau sur demande', async () => {
        const user = userEvent.setup();
        const api = mockApi({ 'GET /system/health': () => json({ data: health({ ffmpeg: { found: false, version: null } }) }) });
        renderWithClient(<DiagnosticPage />);

        expect(await screen.findByText('1 point à vérifier.')).toBeInTheDocument();
        const row = screen.getByRole('row', { name: /FFmpeg/ });
        expect(row).toHaveTextContent('Problème');
        expect(row).toHaveTextContent('Introuvable');
        expect(screen.getByRole('table', { name: 'État de l’installation' })).toBeInTheDocument();

        await user.click(screen.getByRole('button', { name: 'Vérifier à nouveau' }));
        await waitFor(() => {
            expect(callsTo(api, 'GET /system/health')).toHaveLength(2);
        });
    });

    it('affiche l’erreur du serveur (débit limité)', async () => {
        mockApi({ 'GET /system/health': () => apiError('RATE_LIMITED', 'Trop de requêtes.', 429) });
        renderWithClient(<DiagnosticPage />);

        expect(await screen.findByRole('alert')).toHaveTextContent('Trop de requêtes.');
    });
});

import { describe, expect, it } from 'vitest';
import { formatBytes, formatDate, formatEta, formatPercent, formatRelative, formatSpeed, formatTimeCode, parseTimeCode } from './format';

describe('horodatages', () => {
    it.each([
        [0, '0:00'],
        [5, '0:05'],
        [95, '1:35'],
        [3600, '1:00:00'],
        [3725, '1:02:05'],
    ])('formate %i s en %s', (seconds, expected) => {
        expect(formatTimeCode(seconds)).toBe(expected);
    });

    it.each([
        ['1:35', 95],
        ['01:35', 95],
        [' 0:05 ', 5],
        ['1:02:05', 3725],
        ['00:00', 0],
    ])('lit « %s »', (input, expected) => {
        expect(parseTimeCode(input)).toBe(expected);
    });

    it.each(['', '95', '1:5', '1:60', '60:00:00:00', '1:75:00', 'a:bc', '1:35s', '-1:00'])('refuse « %s »', (input) => {
        expect(parseTimeCode(input)).toBeNull();
    });
});

describe('tailles, débits et durées', () => {
    it('affiche les tailles en unités binaires, à la française', () => {
        expect(formatBytes(512)).toBe('512\u00a0o');
        expect(formatBytes(1536)).toBe('1,5\u00a0Ko');
        expect(formatBytes(13_002_342)).toBe('12,4\u00a0Mo');
        expect(formatBytes(3 * 1024 ** 3)).toBe('3\u00a0Go');
        expect(formatSpeed(2_411_724)).toBe('2,3\u00a0Mo/s');
    });

    it('affiche le temps restant', () => {
        expect(formatEta(45)).toBe('45\u00a0s');
        expect(formatEta(185)).toBe('3\u00a0min 05\u00a0s');
        expect(formatEta(3720)).toBe('1\u00a0h 02\u00a0min');
    });

    it('n’affiche 100 % que lorsque c’est vraiment fini', () => {
        expect(formatPercent(99.9)).toBe('99\u00a0%');
        expect(formatPercent(100)).toBe('100\u00a0%');
        expect(formatPercent(-3)).toBe('0\u00a0%');
    });
});

describe('dates', () => {
    const now = new Date('2026-12-17T10:00:00Z');

    it('affiche un délai relatif', () => {
        expect(formatRelative('2026-12-17T09:59:57Z', now)).toBe('il y a 3\u00a0s');
        expect(formatRelative('2026-12-17T09:55:00Z', now)).toBe('il y a 5\u00a0min');
        expect(formatRelative('2026-12-17T07:00:00Z', now)).toBe('il y a 3\u00a0h');
        expect(formatRelative('2026-12-10T07:00:00Z', now)).toMatch(/^le 10 déc\. 2026/);
        // Horloges légèrement décalées : jamais de délai négatif.
        expect(formatRelative('2026-12-17T10:00:02Z', now)).toBe('il y a 0\u00a0s');
    });

    it('affiche une date lisible', () => {
        expect(formatDate('2026-12-23T10:00:00Z')).toBe('23 décembre 2026');
    });
});

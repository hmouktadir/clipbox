import { fireEvent, render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { useState } from 'react';
import { describe, expect, it } from 'vitest';
import { ClipRange, tickStep } from './ClipRange';

function Harness({ duration = 212 }: { duration?: number }) {
    const [range, setRange] = useState<[number, number]>([0, duration]);
    return (
        <ClipRange
            duration={duration}
            start={range[0]}
            end={range[1]}
            onChange={(start, end) => {
                setRange([start, end]);
            }}
        />
    );
}

describe('ClipRange', () => {
    // Les flèches du clavier sont gérées nativement par le navigateur (pas par jsdom) :
    // on vérifie ici des curseurs natifs, nommés, et la synchronisation des champs.
    it('déplace les poignées (curseurs natifs) et synchronise les champs', () => {
        render(<Harness />);

        const start = screen.getByRole('slider', { name: 'Début de l’extrait' });
        expect(start).toHaveAttribute('type', 'range');
        fireEvent.change(start, { target: { value: '2' } });

        expect(start).toHaveAttribute('aria-valuetext', '0:02');
        expect(screen.getByLabelText('Début')).toHaveValue('0:02');
        expect(screen.getByText('3:30')).toBeInTheDocument();
    });

    it('garde le début avant la fin', () => {
        render(<Harness />);

        fireEvent.change(screen.getByRole('slider', { name: 'Fin de l’extrait' }), { target: { value: '30' } });
        fireEvent.change(screen.getByRole('slider', { name: 'Début de l’extrait' }), { target: { value: '100' } });

        expect(screen.getByLabelText('Début')).toHaveValue('0:29');
        expect(screen.getByLabelText('Fin')).toHaveValue('0:30');
    });

    it('applique une saisie valide avec Entrée', async () => {
        const user = userEvent.setup();
        render(<Harness />);

        const end = screen.getByLabelText('Fin');
        await user.clear(end);
        await user.type(end, '1:35{Enter}');

        expect(end).toHaveValue('1:35');
        expect(screen.getByRole('slider', { name: 'Fin de l’extrait' })).toHaveValue('95');
    });

    it('signale une saisie mal formée ou au-delà de la vidéo', async () => {
        const user = userEvent.setup();
        render(<Harness />);

        const start = screen.getByLabelText('Début');
        await user.clear(start);
        await user.type(start, '1:75');
        await user.tab();

        expect(start).toHaveAttribute('aria-invalid', 'true');
        expect(start).toHaveAccessibleDescription('Format attendu : mm:ss ou hh:mm:ss.');

        await user.clear(start);
        await user.type(start, '9:00{Enter}');
        expect(start).toHaveAccessibleDescription('La vidéo dure 3:32.');
    });

    it('choisit des graduations rondes', () => {
        expect(tickStep(10)).toBe(1);
        expect(tickStep(212)).toBe(30);
        expect(tickStep(3600)).toBe(300);
        expect(tickStep(4 * 3600)).toBe(1800);
    });
});

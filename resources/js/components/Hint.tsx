import { Tooltip } from 'radix-ui';
import type { ReactElement, ReactNode } from 'react';

interface HintProps {
    /** Texte de l'infobulle (le nom accessible reste porté par l'élément lui-même). */
    label: ReactNode;
    children: ReactElement;
    side?: 'top' | 'bottom' | 'left' | 'right';
}

/** Infobulle Radix : au survol et au focus clavier, fermée avec Échap. */
export function Hint({ label, children, side = 'bottom' }: HintProps) {
    return (
        <Tooltip.Provider delayDuration={300}>
            <Tooltip.Root>
                <Tooltip.Trigger asChild>{children}</Tooltip.Trigger>
                <Tooltip.Portal>
                    <Tooltip.Content
                        side={side}
                        sideOffset={6}
                        className="z-50 rounded-[5px] bg-ink px-2.5 py-1.5 text-xs text-paper shadow-panel"
                    >
                        {label}
                    </Tooltip.Content>
                </Tooltip.Portal>
            </Tooltip.Root>
        </Tooltip.Provider>
    );
}

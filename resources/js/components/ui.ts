/** Classes partagées des boutons et champs (une seule source pour l'apparence). */

const base =
    'inline-flex items-center justify-center gap-2 rounded-[5px] font-medium transition-colors disabled:cursor-not-allowed disabled:opacity-55';

/** Action principale : l'ambre des points d'entrée et de sortie. */
export const buttonPrimary = `${base} bg-accent px-5 py-2.5 text-accent-ink shadow-panel hover:brightness-105 active:brightness-95 disabled:hover:brightness-100`;

export const buttonSecondary = `${base} border border-line bg-raised px-3 py-1.5 text-sm text-ink shadow-panel hover:border-muted`;

export const buttonDanger = `${base} bg-danger px-3 py-1.5 text-sm text-raised hover:brightness-110`;

export const buttonQuiet = `${base} px-3 py-1.5 text-sm text-muted hover:bg-raised hover:text-ink`;

export const textInput =
    'w-full rounded-[5px] border border-line bg-raised px-3 py-2 text-ink shadow-panel placeholder:text-muted/80 focus-visible:border-accent focus-visible:outline-none aria-invalid:border-danger';

/** Panneau de la table de montage (moniteur, inspecteur, pistes). */
export const panel = 'rounded-lg border border-line bg-surface shadow-panel';

/** Lien dans le texte. */
export const textLink = 'font-medium text-accent-text underline decoration-1 underline-offset-3 hover:decoration-2';

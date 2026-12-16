/** Classes partagées des boutons et champs (une seule source pour l'apparence). */

const base =
    'inline-flex items-center justify-center gap-2 rounded-md font-medium transition-colors disabled:cursor-not-allowed disabled:opacity-55';

export const buttonPrimary = `${base} bg-accent px-5 py-2.5 text-accent-ink hover:brightness-110 disabled:hover:brightness-100`;

export const buttonSecondary = `${base} border border-line bg-surface px-3 py-1.5 text-sm text-ink hover:border-muted`;

export const buttonDanger = `${base} border border-danger/40 px-3 py-1.5 text-sm text-danger hover:bg-danger-soft`;

export const buttonQuiet = `${base} px-3 py-1.5 text-sm text-muted hover:text-ink`;

export const textInput =
    'w-full rounded-md border border-line bg-surface px-3 py-2 text-ink placeholder:text-muted/80 aria-invalid:border-danger';

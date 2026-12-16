import { useTheme } from '../lib/theme';

export function ThemeToggle() {
    const { theme, toggleTheme } = useTheme();
    const dark = theme === 'dark';

    return (
        <button
            type="button"
            onClick={toggleTheme}
            aria-pressed={dark}
            className="rounded-md border border-stone-300 px-3 py-1.5 text-sm font-medium text-stone-700 transition-colors hover:bg-stone-200 dark:border-stone-700 dark:text-stone-200 dark:hover:bg-stone-800"
        >
            {dark ? 'Mode clair' : 'Mode sombre'}
        </button>
    );
}

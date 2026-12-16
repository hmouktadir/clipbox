import { useCallback, useState } from 'react';

export type Theme = 'light' | 'dark';

export const THEME_STORAGE_KEY = 'clipbox-theme';

function currentTheme(): Theme {
    return document.documentElement.classList.contains('dark') ? 'dark' : 'light';
}

/**
 * Thème clair/sombre. Le thème initial est posé par app.blade.php avant le
 * rendu (préférence enregistrée, sinon préférence du système).
 */
export function useTheme(): { theme: Theme; toggleTheme: () => void } {
    const [theme, setTheme] = useState<Theme>(currentTheme);

    const toggleTheme = useCallback(() => {
        const next: Theme = currentTheme() === 'dark' ? 'light' : 'dark';
        document.documentElement.classList.toggle('dark', next === 'dark');
        localStorage.setItem(THEME_STORAGE_KEY, next);
        setTheme(next);
    }, []);

    return { theme, toggleTheme };
}

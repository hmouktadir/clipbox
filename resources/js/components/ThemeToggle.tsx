import { useTheme } from '../lib/theme';
import { buttonQuiet } from './ui';

export function ThemeToggle() {
    const { theme, toggleTheme } = useTheme();
    const dark = theme === 'dark';

    return (
        <button type="button" onClick={toggleTheme} aria-pressed={dark} className={`${buttonQuiet} border border-line`}>
            {dark ? 'Mode clair' : 'Mode sombre'}
        </button>
    );
}

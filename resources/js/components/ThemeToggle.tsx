import { useTheme } from '../lib/theme';
import { Hint } from './Hint';
import { MoonIcon, SunIcon } from './Icons';

export function ThemeToggle() {
    const { theme, toggleTheme } = useTheme();
    const dark = theme === 'dark';
    const label = dark ? 'Mode clair' : 'Mode sombre';

    return (
        <Hint label={label}>
            <button
                type="button"
                onClick={toggleTheme}
                aria-pressed={dark}
                aria-label={label}
                className="inline-flex size-9 items-center justify-center rounded-[5px] text-muted transition-colors hover:bg-raised hover:text-ink"
            >
                {dark ? <SunIcon /> : <MoonIcon />}
            </button>
        </Hint>
    );
}

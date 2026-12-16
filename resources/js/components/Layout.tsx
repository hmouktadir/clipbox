import { NavLink, Outlet } from 'react-router';
import { ThemeToggle } from './ThemeToggle';

const links = [
    { to: '/', label: 'Accueil', end: true },
] as const;

export function Layout() {
    return (
        <div className="min-h-screen">
            <a
                href="#contenu"
                className="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-50 focus:rounded-md focus:bg-amber-500 focus:px-3 focus:py-2 focus:text-stone-950"
            >
                Aller au contenu
            </a>
            <header className="border-b border-stone-200 dark:border-stone-800">
                <div className="mx-auto flex max-w-5xl flex-wrap items-center gap-x-6 gap-y-3 px-4 py-4 sm:px-6">
                    <span className="font-mono text-lg font-semibold tracking-tight">ClipBox</span>
                    <nav aria-label="Navigation principale" className="flex-1">
                        <ul className="flex flex-wrap gap-1">
                            {links.map((link) => (
                                <li key={link.to}>
                                    <NavLink
                                        to={link.to}
                                        end={link.end}
                                        className={({ isActive }) =>
                                            `rounded-md px-3 py-1.5 text-sm font-medium transition-colors ${
                                                isActive
                                                    ? 'bg-stone-900 text-stone-50 dark:bg-stone-100 dark:text-stone-900'
                                                    : 'text-stone-700 hover:bg-stone-200 dark:text-stone-300 dark:hover:bg-stone-800'
                                            }`
                                        }
                                    >
                                        {link.label}
                                    </NavLink>
                                </li>
                            ))}
                        </ul>
                    </nav>
                    <ThemeToggle />
                </div>
            </header>
            <main id="contenu" className="mx-auto max-w-5xl px-4 py-8 sm:px-6">
                <Outlet />
            </main>
        </div>
    );
}

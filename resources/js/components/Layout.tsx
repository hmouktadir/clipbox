import { NavLink, Outlet } from 'react-router';
import { ThemeToggle } from './ThemeToggle';

const links = [
    { to: '/', label: 'Accueil', end: true },
    { to: '/historique', label: 'Historique', end: false },
    { to: '/diagnostic', label: 'Diagnostic', end: false },
] as const;

export function Layout() {
    return (
        <div className="min-h-screen">
            <a
                href="#contenu"
                className="sr-only focus:not-sr-only focus:absolute focus:top-4 focus:left-4 focus:z-50 focus:rounded-md focus:bg-accent focus:px-3 focus:py-2 focus:text-accent-ink"
            >
                Aller au contenu
            </a>
            <header className="border-b border-line">
                <div className="mx-auto flex max-w-3xl flex-wrap items-center gap-x-8 gap-y-3 px-4 py-4 sm:px-6">
                    <span className="font-display text-xl font-bold tracking-tight [font-stretch:87.5%]">ClipBox</span>
                    <nav aria-label="Navigation principale" className="order-last w-full sm:order-none sm:w-auto sm:flex-1">
                        <ul className="flex flex-wrap gap-x-4 gap-y-1">
                            {links.map((link) => (
                                <li key={link.to}>
                                    <NavLink
                                        to={link.to}
                                        end={link.end}
                                        className={({ isActive }) =>
                                            `block border-b-2 px-1 py-1 text-sm font-medium transition-colors ${
                                                isActive
                                                    ? 'border-accent text-ink'
                                                    : 'border-transparent text-muted hover:text-ink'
                                            }`
                                        }
                                    >
                                        {link.label}
                                    </NavLink>
                                </li>
                            ))}
                        </ul>
                    </nav>
                    <div className="ml-auto sm:ml-0">
                        <ThemeToggle />
                    </div>
                </div>
            </header>
            <main id="contenu" className="mx-auto max-w-3xl px-4 py-10 sm:px-6">
                <Outlet />
            </main>
        </div>
    );
}

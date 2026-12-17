import { NavLink, Outlet } from 'react-router';
import { LogoMark } from './Icons';
import { ThemeToggle } from './ThemeToggle';

const links = [
    { to: '/', label: 'Accueil', end: true },
    { to: '/historique', label: 'Historique', end: false },
    { to: '/diagnostic', label: 'Diagnostic', end: false },
] as const;

/** Barre d'application façon logiciel de montage : marque, onglets, thème. */
export function Layout() {
    return (
        <div className="min-h-screen">
            <a
                href="#contenu"
                className="sr-only focus:not-sr-only focus:absolute focus:top-3 focus:left-3 focus:z-50 focus:rounded-[5px] focus:bg-accent focus:px-3 focus:py-2 focus:text-accent-ink"
            >
                Aller au contenu
            </a>
            <header className="border-b border-line bg-surface">
                <div className="mx-auto flex max-w-6xl flex-wrap items-center gap-x-8 px-4 sm:px-6">
                    <span className="condensed flex items-center gap-2 py-3 text-xl font-bold tracking-tight">
                        <LogoMark />
                        ClipBox
                    </span>
                    <nav
                        aria-label="Navigation principale"
                        className="order-last -mx-1 w-full overflow-x-auto sm:order-none sm:mx-0 sm:w-auto sm:flex-1"
                    >
                        <ul className="flex gap-1">
                            {links.map((link) => (
                                <li key={link.to}>
                                    <NavLink
                                        to={link.to}
                                        end={link.end}
                                        className={({ isActive }) =>
                                            `relative block px-3 py-3 text-sm font-medium transition-colors sm:py-4 ${
                                                isActive
                                                    ? 'text-ink after:absolute after:inset-x-3 after:bottom-0 after:h-0.5 after:rounded-full after:bg-accent'
                                                    : 'text-muted hover:text-ink'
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
            <main id="contenu" className="mx-auto max-w-6xl px-4 py-8 sm:px-6 sm:py-10">
                <Outlet />
            </main>
        </div>
    );
}

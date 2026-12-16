import { Link } from 'react-router';

export function NotFoundPage() {
    return (
        <section aria-labelledby="titre-introuvable">
            <h1 id="titre-introuvable" className="text-2xl font-semibold tracking-tight">
                Page introuvable
            </h1>
            <p className="mt-2 text-stone-600 dark:text-stone-400">Cette adresse ne correspond à aucune page de ClipBox.</p>
            <Link to="/" className="mt-4 inline-block font-medium text-amber-800 underline dark:text-amber-300">
                Retour à l’accueil
            </Link>
        </section>
    );
}

import { Link } from 'react-router';

export function NotFoundPage() {
    return (
        <section aria-labelledby="titre-introuvable">
            <h1 id="titre-introuvable" className="font-display text-2xl font-semibold tracking-tight">
                Page introuvable
            </h1>
            <p className="mt-2 text-muted">Cette adresse ne correspond à aucune page de ClipBox.</p>
            <Link to="/" className="mt-4 inline-block font-medium text-accent underline underline-offset-2">
                Retour à l’accueil
            </Link>
        </section>
    );
}

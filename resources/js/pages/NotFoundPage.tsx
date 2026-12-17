import { Link } from 'react-router';
import { textLink } from '../components/ui';

export function NotFoundPage() {
    return (
        <section aria-labelledby="titre-introuvable">
            <h1 id="titre-introuvable" className="condensed text-3xl font-semibold tracking-tight">
                Page introuvable
            </h1>
            <p className="mt-2 text-muted">Cette adresse ne correspond à aucune page de ClipBox.</p>
            <Link to="/" className={`${textLink} mt-4 inline-block`}>
                Retour à l’accueil
            </Link>
        </section>
    );
}

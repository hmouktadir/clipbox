import { Link } from 'react-router';
import { useSystemStatus } from '../lib/system';

interface WorkerWarningProps {
    /** Des téléchargements attendent : l'état du worker est revérifié régulièrement. */
    waiting: boolean;
}

/**
 * Prévient quand le worker ne tourne pas : sans lui, les téléchargements
 * restent « En attente ». Rien n'est affiché tant que l'état n'est pas connu.
 */
export function WorkerWarning({ waiting }: WorkerWarningProps) {
    const status = useSystemStatus(waiting);

    if (!status.data || status.data.worker.alive) {
        return null;
    }

    return (
        <div role="status" className="rounded-md border border-danger/40 bg-danger-soft px-4 py-3 text-sm">
            <p className="font-medium text-danger">Le worker ne tourne pas : les téléchargements resteront en attente.</p>
            <p className="mt-1 text-ink">
                Lancez <code className="figures">composer dev</code> (ou{' '}
                <code className="figures">php artisan queue:work --queue=downloads,default</code>), puis patientez
                quelques secondes.{' '}
                <Link to="/diagnostic" className="font-medium text-accent underline underline-offset-2">
                    Voir le diagnostic
                </Link>
            </p>
        </div>
    );
}

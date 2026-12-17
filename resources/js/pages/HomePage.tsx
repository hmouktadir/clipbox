import { useMutation } from '@tanstack/react-query';
import { useState, type ClipboardEvent, type SubmitEvent } from 'react';
import { DownloadForm } from '../components/DownloadForm';
import { DownloadQueue } from '../components/DownloadQueue';
import { buttonPrimary, panel } from '../components/ui';
import { ApiError, analyzeVideo } from '../lib/api';

const EMPTY_URL_MESSAGE = 'Collez le lien d’une vidéo YouTube.';

export function HomePage() {
    const [url, setUrl] = useState('');
    const [localError, setLocalError] = useState<string | null>(null);
    const analysis = useMutation({ mutationFn: (value: string) => analyzeVideo(value) });

    const analyze = (value: string) => {
        const trimmed = value.trim();
        if (trimmed === '') {
            setLocalError(EMPTY_URL_MESSAGE);
            return;
        }
        setLocalError(null);
        analysis.mutate(trimmed);
    };

    const onSubmit = (event: SubmitEvent<HTMLFormElement>) => {
        event.preventDefault();
        analyze(url);
    };

    // Un lien collé dans un champ vide est analysé tout de suite.
    const onPaste = (event: ClipboardEvent<HTMLInputElement>) => {
        const pasted = event.clipboardData.getData('text').trim();
        if (url.trim() === '' && /^https?:\/\//i.test(pasted)) {
            event.preventDefault();
            setUrl(pasted);
            analyze(pasted);
        }
    };

    const apiError = analysis.error instanceof ApiError ? analysis.error : null;
    const error = localError ?? apiError?.fieldErrors.url?.[0] ?? analysis.error?.message ?? null;

    return (
        <div className="space-y-10">
            <section aria-labelledby="titre-accueil" className="space-y-5">
                <h1 id="titre-accueil" className="condensed text-3xl font-semibold tracking-tight">
                    Télécharger une vidéo
                </h1>

                <form onSubmit={onSubmit} noValidate className="space-y-2">
                    <label htmlFor="lien" className="block text-sm font-medium text-muted">
                        Lien YouTube
                    </label>
                    <div className="flex flex-col gap-2 sm:flex-row">
                        <input
                            id="lien"
                            name="url"
                            type="url"
                            inputMode="url"
                            autoComplete="off"
                            spellCheck={false}
                            placeholder="https://www.youtube.com/watch?v=…"
                            value={url}
                            onChange={(e) => {
                                setUrl(e.target.value);
                                setLocalError(null);
                            }}
                            onPaste={onPaste}
                            aria-invalid={error ? true : undefined}
                            aria-describedby={error ? 'lien-erreur' : 'lien-aide'}
                            className="min-w-0 flex-1 rounded-[5px] border border-line bg-raised px-4 py-3 font-display text-lg text-ink shadow-panel placeholder:text-muted/70 focus-visible:border-accent focus-visible:ring-2 focus-visible:ring-accent/30 focus-visible:outline-none aria-invalid:border-danger"
                        />
                        <button type="submit" className={buttonPrimary} disabled={analysis.isPending}>
                            {analysis.isPending ? 'Analyse…' : 'Analyser'}
                        </button>
                    </div>
                    {error ? (
                        <p id="lien-erreur" role="alert" className="text-sm text-danger">
                            {error}
                        </p>
                    ) : (
                        <p id="lien-aide" className="text-sm text-muted">
                            Liens youtube.com, youtu.be ou Shorts. L’analyse démarre dès que vous collez le lien.
                        </p>
                    )}
                </form>

                <div aria-live="polite" aria-busy={analysis.isPending}>
                    {analysis.data ? null : <EmptyMonitor pending={analysis.isPending} />}
                </div>

                {analysis.data ? <DownloadForm key={analysis.data.video_id} video={analysis.data} /> : null}
            </section>

            <DownloadQueue />
        </div>
    );
}

/** Moniteur sans vidéo : dit ce qui va s'afficher, ou que l'analyse est en cours. */
function EmptyMonitor({ pending }: { pending: boolean }) {
    return (
        <div className={`${panel} grid min-h-40 place-items-center px-6 py-8 text-center sm:min-h-52`}>
            {pending ? (
                <p className="text-sm text-muted">
                    <span className="progress-indeterminate mx-auto mb-4 block h-1 w-32 rounded-full" aria-hidden="true" />
                    Analyse de la vidéo : titre, durée et qualités disponibles…
                </p>
            ) : (
                <p className="max-w-sm text-sm text-muted">
                    L’aperçu, la durée et les qualités disponibles s’afficheront ici. Vous pourrez aussi ne garder qu’un
                    passage.
                </p>
            )}
        </div>
    );
}

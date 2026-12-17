<?php

/*
|--------------------------------------------------------------------------
| ClipBox
|--------------------------------------------------------------------------
|
| Tous les réglages propres à l'application. Les valeurs viennent du fichier
| .env (voir .env.example pour la description de chaque variable).
|
*/

return [

    'binaries' => [
        // Exécutable yt-dlp : nom présent dans le PATH ou chemin absolu.
        'yt_dlp' => env('YTDLP_PATH', 'yt-dlp'),

        // Exécutable FFmpeg : nom présent dans le PATH ou chemin absolu.
        'ffmpeg' => env('FFMPEG_PATH', 'ffmpeg'),

        // Runtime JavaScript utilisé par yt-dlp pour YouTube (deno, node, quickjs ou bun).
        'js_runtime' => env('JS_RUNTIME', 'deno'),

        // Chemin du runtime JavaScript ; vide = recherche dans le PATH.
        'js_runtime_path' => env('JS_RUNTIME_PATH') ?: null,
    ],

    'storage' => [
        // Disque Laravel (config/filesystems.php) qui reçoit les fichiers finis.
        'disk' => 'downloads',

        // Dossier racine des fichiers temporaires, un sous-dossier par téléchargement.
        'temp_path' => storage_path('app/private/tmp'),
    ],

    'limits' => [
        // Durée maximale d'une vidéo acceptée, en secondes.
        'max_duration_seconds' => (int) env('CLIPBOX_MAX_DURATION', 4 * 3600),

        // Taille maximale d'un fichier, en mégaoctets.
        'max_filesize_mb' => (int) env('CLIPBOX_MAX_FILESIZE_MB', 4096),

        // Espace disque libre minimal à conserver, en mégaoctets.
        'min_free_disk_mb' => (int) env('CLIPBOX_MIN_FREE_DISK_MB', 2048),

        // Durée maximale d'un téléchargement (processus yt-dlp), en secondes.
        'download_timeout_seconds' => (int) env('CLIPBOX_DOWNLOAD_TIMEOUT', 7200),

        // Durée maximale de l'analyse d'un lien, en secondes.
        'analyze_timeout_seconds' => (int) env('CLIPBOX_ANALYZE_TIMEOUT', 45),

        // Durée de mise en cache des métadonnées d'une vidéo, en secondes.
        'metadata_cache_seconds' => (int) env('CLIPBOX_METADATA_CACHE', 600),

        // Nombre de téléchargements non terminés (en file ou en cours) autorisés.
        'max_pending_downloads' => (int) env('CLIPBOX_MAX_PENDING', 20),
    ],

    'rate_limits' => [
        // Requêtes par minute.
        'api' => (int) env('CLIPBOX_RATE_LIMIT_API', 300),
        'analyze' => (int) env('CLIPBOX_RATE_LIMIT_ANALYZE', 20),
        'downloads' => (int) env('CLIPBOX_RATE_LIMIT_DOWNLOADS', 10),
        'health' => (int) env('CLIPBOX_RATE_LIMIT_HEALTH', 20),
    ],

    'retention' => [
        // Suppression automatique des fichiers après ce nombre de jours ; 0 = désactivé.
        'days' => (int) env('CLIPBOX_RETENTION_DAYS', 7),
    ],

    'queue' => [
        'name' => 'downloads',
    ],

    // Intervalle minimal entre deux écritures de progression en base, en secondes.
    'progress_write_interval' => 1.0,

    'worker' => [
        // Pause entre deux tours de la boucle de surveillance de yt-dlp, en secondes.
        'poll_interval' => 0.25,

        // Intervalle entre deux vérifications d'une demande d'annulation, en secondes.
        'cancel_check_interval' => 0.5,

        // Le job signale qu'il est vivant (updated_at) à cet intervalle, en secondes.
        'heartbeat_interval' => 10,

        // Sans signe de vie depuis ce délai, un téléchargement en cours est
        // considéré comme interrompu (worker arrêté ou bloqué), en secondes.
        'stale_after_seconds' => (int) env('CLIPBOX_STALE_AFTER', 120),
    ],

];

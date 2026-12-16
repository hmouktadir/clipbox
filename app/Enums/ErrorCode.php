<?php

namespace App\Enums;

enum ErrorCode: string
{
    // Requête
    case ValidationFailed = 'VALIDATION_FAILED';
    case InvalidUrl = 'INVALID_URL';
    case NotFound = 'NOT_FOUND';
    case MethodNotAllowed = 'METHOD_NOT_ALLOWED';
    case RateLimited = 'RATE_LIMITED';
    case Forbidden = 'FORBIDDEN';
    case InvalidTransition = 'INVALID_TRANSITION';
    case TooManyPending = 'TOO_MANY_PENDING';
    case FileNotAvailable = 'FILE_NOT_AVAILABLE';
    case BadRequest = 'BAD_REQUEST';

    // Vidéo
    case VideoUnavailable = 'VIDEO_UNAVAILABLE';
    case VideoPrivate = 'VIDEO_PRIVATE';
    case VideoRemoved = 'VIDEO_REMOVED';
    case VideoRestricted = 'VIDEO_RESTRICTED';
    case LiveNotSupported = 'LIVE_NOT_SUPPORTED';
    case DurationExceeded = 'DURATION_EXCEEDED';
    case FormatUnavailable = 'FORMAT_UNAVAILABLE';

    // Exécution
    case NetworkError = 'NETWORK_ERROR';
    case AccessBlocked = 'ACCESS_BLOCKED';
    case AnalysisFailed = 'ANALYSIS_FAILED';
    case YtDlpOutdated = 'YTDLP_OUTDATED';
    case YtDlpMissing = 'YTDLP_MISSING';
    case FfmpegMissing = 'FFMPEG_MISSING';
    case FileTooLarge = 'FILE_TOO_LARGE';
    case DiskFull = 'DISK_FULL';
    case OutOfMemory = 'OUT_OF_MEMORY';
    case Timeout = 'TIMEOUT';
    case Interrupted = 'INTERRUPTED';
    case DownloadFailed = 'DOWNLOAD_FAILED';
    case InternalError = 'INTERNAL_ERROR';

    /**
     * Message par défaut, en français, montrable tel quel à l'utilisateur.
     */
    public function message(): string
    {
        return match ($this) {
            self::ValidationFailed => 'Certaines informations sont invalides.',
            self::InvalidUrl => 'Ce lien n\'est pas un lien de vidéo YouTube valide.',
            self::NotFound => 'Élément introuvable.',
            self::MethodNotAllowed => 'Cette action n\'est pas autorisée sur cette adresse.',
            self::RateLimited => 'Trop de requêtes. Patientez quelques instants avant de réessayer.',
            self::Forbidden => 'Accès refusé : ClipBox n\'est accessible que depuis cet ordinateur.',
            self::InvalidTransition => 'Cette action n\'est pas possible dans l\'état actuel du téléchargement.',
            self::TooManyPending => 'Trop de téléchargements en attente. Attendez qu\'une partie se termine.',
            self::FileNotAvailable => 'Le fichier n\'est plus disponible sur le disque.',
            self::BadRequest => 'Requête invalide.',
            self::VideoUnavailable => 'Cette vidéo n\'est pas disponible.',
            self::VideoPrivate => 'Cette vidéo est privée.',
            self::VideoRemoved => 'Cette vidéo a été supprimée.',
            self::VideoRestricted => 'Cette vidéo est restreinte (âge, région ou membres) et ne peut pas être récupérée.',
            self::LiveNotSupported => 'Les diffusions en direct ne sont pas prises en charge.',
            self::DurationExceeded => 'Cette vidéo dépasse la durée maximale autorisée.',
            self::FormatUnavailable => 'Le format demandé n\'est pas disponible pour cette vidéo.',
            self::NetworkError => 'Problème de connexion réseau. Vérifiez votre accès à Internet puis réessayez.',
            self::AccessBlocked => 'YouTube refuse temporairement la requête (vérification anti-robot ou trop de requêtes). Réessayez plus tard ou mettez à jour yt-dlp.',
            self::AnalysisFailed => 'Impossible d\'analyser ce lien. Réessayez ; si le problème persiste, mettez à jour yt-dlp.',
            self::YtDlpOutdated => 'yt-dlp semble obsolète. Mettez-le à jour (voir le README) puis réessayez.',
            self::YtDlpMissing => 'yt-dlp est introuvable. Vérifiez YTDLP_PATH dans le fichier .env.',
            self::FfmpegMissing => 'FFmpeg est introuvable. Vérifiez FFMPEG_PATH dans le fichier .env.',
            self::FileTooLarge => 'Le fichier dépasse la taille maximale autorisée.',
            self::DiskFull => 'Espace disque insuffisant.',
            self::OutOfMemory => 'Mémoire insuffisante pour préparer le fichier. Fermez des applications ou choisissez une qualité plus basse, puis relancez.',
            self::Timeout => 'L\'opération a pris trop de temps et a été interrompue.',
            self::Interrupted => 'Le téléchargement a été interrompu (arrêt de l\'application). Vous pouvez le relancer.',
            self::DownloadFailed => 'Le téléchargement a échoué.',
            self::InternalError => 'Une erreur interne est survenue.',
        };
    }

    public function httpStatus(): int
    {
        return match ($this) {
            self::ValidationFailed, self::InvalidUrl, self::DurationExceeded, self::LiveNotSupported => 422,
            self::NotFound, self::FileNotAvailable => 404,
            self::MethodNotAllowed => 405,
            self::RateLimited, self::TooManyPending => 429,
            self::Forbidden => 403,
            self::BadRequest => 400,
            self::InvalidTransition => 409,
            self::VideoUnavailable, self::VideoPrivate, self::VideoRemoved,
            self::VideoRestricted, self::FormatUnavailable => 422,
            self::DiskFull, self::FileTooLarge => 507,
            self::NetworkError, self::AccessBlocked, self::AnalysisFailed,
            self::YtDlpOutdated, self::Timeout => 502,
            self::YtDlpMissing, self::FfmpegMissing, self::OutOfMemory => 503,
            self::Interrupted, self::DownloadFailed, self::InternalError => 500,
        };
    }
}

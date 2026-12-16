<?php

namespace App\YtDlp;

use App\Youtube\VideoMetadata;
use App\Youtube\YoutubeUrl;

/**
 * Accès à yt-dlp. Simulé dans les tests : aucun appel réseau réel.
 */
interface YtDlpClient
{
    /**
     * Informations d'une vidéo, sans téléchargement.
     *
     * @throws YtDlpException
     */
    public function fetchMetadata(YoutubeUrl $url): VideoMetadata;
}

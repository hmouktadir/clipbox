<?php

namespace App\Downloads;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Dossiers de travail temporaires : un par téléchargement, sous
 * clipbox.storage.temp_path, supprimé en fin de traitement quoi qu'il arrive.
 */
final class DownloadWorkspace
{
    public function root(): string
    {
        return rtrim((string) config('clipbox.storage.temp_path'), '\\/');
    }

    public function path(string $downloadId): string
    {
        // L'identifiant compose un chemin : seul un ULID est accepté.
        if (! Str::isUlid($downloadId)) {
            throw new InvalidArgumentException('Identifiant de téléchargement invalide.');
        }

        return $this->root().DIRECTORY_SEPARATOR.strtolower($downloadId);
    }

    public function create(string $downloadId): string
    {
        $path = $this->path($downloadId);

        File::deleteDirectory($path);
        File::ensureDirectoryExists($path);

        return $path;
    }

    public function delete(string $downloadId): void
    {
        File::deleteDirectory($this->path($downloadId));
    }

    /**
     * Supprime les dossiers de travail sauf ceux des identifiants donnés.
     *
     * @param  list<string>  $keep
     * @return int nombre de dossiers supprimés
     */
    public function purge(array $keep = []): int
    {
        if (! is_dir($this->root())) {
            return 0;
        }

        $keep = array_map('strtolower', $keep);
        $deleted = 0;

        foreach (File::directories($this->root()) as $directory) {
            if (! in_array(strtolower(basename($directory)), $keep, true) && File::deleteDirectory($directory)) {
                $deleted++;
            }
        }

        return $deleted;
    }

    /**
     * Le fichier est-il bien à l'intérieur du dossier de travail (pas de traversée) ?
     */
    public function contains(string $downloadId, string $file): bool
    {
        $root = realpath($this->path($downloadId));
        $real = realpath($file);

        return $root !== false && $real !== false && is_file($real)
            && str_starts_with(strtolower($real), strtolower($root).DIRECTORY_SEPARATOR);
    }
}

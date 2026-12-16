<?php

namespace App\Process;

/**
 * Variables d'environnement transmises explicitement à yt-dlp (et, par lui, à
 * FFmpeg et Deno).
 *
 * Sous Windows, Symfony Process ne transmet que les variables présentes à la
 * fois dans getenv() et dans $_SERVER. Dans une requête web, Laravel y a mis
 * les clés du .env, si bien que TEMP, TMP et le profil Windows disparaissent :
 * yt-dlp.exe (PyInstaller) échoue alors avec « Could not create temporary
 * directory ». Le worker, lancé en ligne de commande, n'est pas concerné.
 */
final class ChildEnvironment
{
    /** Variables système et du profil utilisateur nécessaires aux binaires Windows. */
    public const VARIABLES = [
        'SYSTEMROOT',
        'SYSTEMDRIVE',
        'WINDIR',
        'COMSPEC',
        'PATH',
        'PATHEXT',
        'TEMP',
        'TMP',
        'USERPROFILE',
        'HOMEDRIVE',
        'HOMEPATH',
        'APPDATA',
        'LOCALAPPDATA',
        'PROGRAMDATA',
    ];

    /**
     * @return array<string, string> variables définies (les absentes sont omises)
     */
    public static function variables(): array
    {
        $variables = [];

        foreach (self::VARIABLES as $name) {
            // getenv() lit l'environnement réel du processus, quel que soit variables_order.
            $value = getenv($name);
            if (is_string($value) && $value !== '') {
                $variables[$name] = $value;
            }
        }

        return $variables;
    }
}

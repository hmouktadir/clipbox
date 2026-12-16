# Projet : ClipBox, gestionnaire local de téléchargement de clips

Cahier des charges d'origine, fourni par l'utilisateur. Il fait foi.

Tu es architecte logiciel et développeur full-stack senior (Laravel, React, sécurité).
Construis une application web complète, testée et utilisable.

## 1. Contexte
- Usage personnel, un seul utilisateur, sous Windows, accessible sur 127.0.0.1 uniquement.
- Je colle un lien YouTube, je vois l'aperçu, je choisis le format, je suis la progression et je récupère le fichier.
- Contenus visés : mes vidéos, contenus libres ou autorisés.
- Hors périmètre : comptes, paiement, hébergement public, contournement de DRM, import de cookies, proxys, playlists.

## 2. Stack
- Backend : PHP 8.3+, Laravel 12, API REST JSON
- Frontend : React, TypeScript strict, Vite, Tailwind CSS, TanStack Query, dans le même dépôt Laravel
- Base : SQLite
- Queue : driver `database` (pas de Redis)
- Moteur : yt-dlp + FFmpeg, chemins configurables dans `.env`
- Tests : Pest (backend), Vitest + Testing Library (frontend)

## 3. Architecture
React -> API Laravel -> table `downloads` -> job en queue -> yt-dlp/FFmpeg -> stockage privé

- Contrôleurs fins, validation par Form Requests, réponses par API Resources.
- `YoutubeUrl` : value object qui valide l'URL et extrait l'ID.
- `YtDlpCommandBuilder` : construit les arguments, sans rien exécuter.
- `YtDlpClient` : interface + implémentation, simulable dans les tests.
- `ProgressParser` : transforme la sortie en progression.
- `ProcessDownload` : job qui orchestre le téléchargement.
- Enums : `DownloadStatus`, `OutputFormat`, `ErrorCode`.

## 4. Fonctionnalités
1. Analyse du lien : titre, chaîne, durée, miniature, qualités réellement disponibles.
2. Formats : MP4 (meilleure, 1080p, 720p, 480p), MP3, M4A.
3. Extrait optionnel : début et fin en mm:ss ou hh:mm:ss, avec validation selon la durée.
4. File d'attente avec progression, vitesse et temps restant.
5. Annuler, relancer, supprimer.
6. Historique avec recherche, filtre par statut et pagination.
7. Nettoyage automatique des fichiers après X jours (configurable, désactivable).
8. Page Diagnostic : versions de yt-dlp et FFmpeg, runtime JavaScript, état du worker, espace disque.

## 5. Modèle `downloads`
id (ULID), video_id, source_url, title, channel, thumbnail_url, duration_seconds,
format, quality, clip_start, clip_end, status, progress, speed, eta_seconds,
file_path, file_name, file_size, error_code, error_message, cancel_requested_at,
started_at, completed_at, expires_at, timestamps.
Index sur status, video_id et created_at.

Statuts : queued -> downloading -> processing -> completed | failed | cancelled.
Interdis les transitions invalides.

## 6. API (`/api/v1`)
| Méthode | Route | Rôle |
|---|---|---|
| POST | /videos/analyze | Métadonnées et qualités |
| GET | /downloads | Liste paginée, recherche, filtre |
| POST | /downloads | Créer (202) |
| GET | /downloads/{id} | Détail et progression |
| POST | /downloads/{id}/cancel | Annuler |
| POST | /downloads/{id}/retry | Relancer |
| DELETE | /downloads/{id} | Supprimer entrée et fichier |
| GET | /downloads/{id}/file | Récupérer le fichier |
| GET | /system/health | Diagnostic |

Erreurs au format `{ "error": { "code", "message", "details" } }`, messages en français.
Progression par polling : 1 s si un téléchargement est actif, sinon arrêt. Pas de WebSocket.

## 7. Intégration yt-dlp
- Vérifie chaque option avec `yt-dlp --help` sur la version installée avant de coder.
- Métadonnées : `--dump-single-json --no-playlist --skip-download`, timeout 45 s, cache 10 min.
- Téléchargement : `--ignore-config --no-playlist --newline --progress --windows-filenames`.
- Progression lisible par machine via `--progress-template`, jamais en analysant le texte affiché.
- Chemin final via `--print after_move:filepath`.
- MP4 : privilégie H.264 + AAC, fusion FFmpeg, avec repli si indisponible.
- Extrait : `--download-sections` + `--force-keyframes-at-cuts`. La progression peut être absente : affiche une barre indéterminée.
- Chaque téléchargement travaille dans son propre dossier temporaire, nettoyé en cas d'échec ou d'annulation.
- Limite les écritures de progression en base à une par seconde.

## 8. Contraintes Windows
- `pcntl` n'existe pas : ne compte pas sur `$timeout` du job, utilise le timeout du processus.
- `retry_after` de la queue doit dépasser la durée maximale d'un téléchargement.
- Annulation : le job surveille `cancel_requested_at` et arrête lui-même le processus et ses enfants.
- Gère les chemins avec espaces et accents.
- Active le mode WAL et un busy_timeout pour SQLite.
- Au démarrage, repère les téléchargements interrompus et marque-les en échec relançable.

## 9. Sécurité
- Liste blanche stricte : youtube.com, www.youtube.com, m.youtube.com, music.youtube.com, youtu.be. HTTPS uniquement.
- Reconstruis une URL canonique depuis l'ID vidéo ; ne passe jamais l'URL brute à yt-dlp.
- Commandes sous forme de tableau d'arguments, jamais de chaîne shell. Mets `--` avant l'URL.
- Format et qualité viennent d'enums ; aucun argument libre venant du client.
- Fichiers hors de `public/`, protection contre la traversée de chemin.
- Rate limiting, durée et taille maximales configurables, contrôle de l'espace disque.
- Ne renvoie jamais les traces ou chemins internes au navigateur ; journalise-les côté serveur.

## 10. Interface
- En français, responsive, modes clair et sombre, navigation clavier, contrastes WCAG AA.
- Accueil : champ de lien, aperçu, options, téléchargements actifs.
- Pages Historique et Diagnostic.
- États vide, chargement, erreur et succès tous traités.
- Design sobre et soigné, sans logo YouTube ni aspect de template générique.
- Erreurs utiles : vidéo privée, supprimée, restreinte, réseau, yt-dlp obsolète, disque plein.

## 11. Tests
- URL valides, invalides et malveillantes ; construction des commandes ; parsing ; transitions de statut.
- Tous les endpoints ; job en succès, échec et annulation ; nettoyage.
- Frontend : formulaire, progression, erreurs.
- Aucun appel réseau réel dans la suite automatique : simule `YtDlpClient`.

## 12. Méthode
1. Vérifie l'environnement : PHP, Composer, Node, yt-dlp, FFmpeg. Signale ce qui manque.
2. Présente un plan court et attends ma validation.
3. Avance par phases : socle -> analyse -> téléchargement -> interface -> historique/nettoyage -> finitions.
4. À chaque phase, lance tests, Pint, ESLint et vérification TypeScript, corrige, puis fais un commit clair.
5. N'ajoute aucune dépendance sans la justifier. Ne laisse ni TODO ni code factice.

## 13. Livrables
- Application fonctionnelle, `.env.example` commenté.
- `README.md` en français : installation Windows, utilisation, dépannage, mise à jour de yt-dlp.
- Une commande unique `composer dev` qui lance serveur, worker, scheduler et Vite.

## 14. Terminé quand
- Une installation propre suit le README sans étape cachée.
- MP4, MP3 et extrait fonctionnent sur une vidéo que je fournirai.
- L'annulation ne laisse ni processus ni fichier temporaire.
- Un redémarrage ne laisse aucun téléchargement bloqué.
- Tous les tests et contrôles passent. Dis clairement ce que tu n'as pas pu vérifier.

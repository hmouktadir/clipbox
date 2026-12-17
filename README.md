# ClipBox

ClipBox télécharge des vidéos YouTube sur votre PC Windows, en vidéo MP4 ou en audio MP3 / M4A.
Vous pouvez aussi ne garder qu'un passage de la vidéo.

Tout se passe sur votre machine : l'application ne répond qu'à `http://127.0.0.1:8000`. Elle
s'appuie sur [yt-dlp](https://github.com/yt-dlp/yt-dlp) pour récupérer la vidéo et sur
[FFmpeg](https://ffmpeg.org) pour préparer le fichier final.

> Téléchargez seulement des vidéos que vous avez le droit de copier : les vôtres, celles sous
> licence libre, ou celles dont l'auteur l'autorise. Les conditions d'utilisation de YouTube
> s'appliquent.

## Sommaire

- [Ce qu'il faut installer](#ce-quil-faut-installer)
- [Installation](#installation)
- [Lancer ClipBox](#lancer-clipbox)
- [Utilisation](#utilisation)
- [Réglages](#réglages)
- [Mettre à jour yt-dlp](#mettre-à-jour-yt-dlp)
- [Dépannage](#dépannage)
- [Limites connues](#limites-connues)
- [Sécurité](#sécurité)
- [Développement](#développement)

## Ce qu'il faut installer

| Outil | Version | Rôle |
|---|---|---|
| PHP | 8.2 ou plus récent | Fait tourner l'application (Laravel) |
| Composer | 2.x | Installe les dépendances PHP |
| Node.js | 22 LTS ou plus récent (ou 20.19+) | Construit l'interface |
| Git | n'importe laquelle | Récupère le projet |
| yt-dlp | récente (moins de 3 mois) | Récupère les vidéos |
| FFmpeg | 6 ou plus récent | Assemble, convertit et coupe les fichiers |
| Deno | 2.x | Exécute le JavaScript dont yt-dlp a besoin pour YouTube |

### PHP

Une installation de [XAMPP](https://www.apachefriends.org) suffit : ClipBox utilise seulement son
PHP (`C:\xampp\php\php.exe`), pas Apache ni MySQL. Ajoutez `C:\xampp\php` au `PATH` pour pouvoir
taper `php` dans un terminal.

Les extensions suivantes doivent être actives : `pdo_sqlite`, `fileinfo`, `mbstring`, `openssl`
et `zip`. Pour vérifier :

```powershell
php -m
```

S'il en manque une, ouvrez `C:\xampp\php\php.ini`, retirez le `;` devant la ligne
`extension=…` correspondante, puis rouvrez le terminal.

### yt-dlp, FFmpeg et Deno

Le plus simple est winget, dans un terminal PowerShell :

```powershell
winget install yt-dlp.yt-dlp
winget install Gyan.FFmpeg
winget install DenoLand.Deno
```

Fermez puis rouvrez le terminal, et vérifiez :

```powershell
yt-dlp --version
ffmpeg -version
deno --version
```

Si une commande est introuvable alors que l'outil est installé, ClipBox peut quand même s'en
servir : indiquez son chemin complet dans le fichier `.env` (voir [Réglages](#réglages)).

#### Conseillé : la version « dossier » de yt-dlp, plus rapide

Le `yt-dlp.exe` habituel (celui de winget) est un fichier unique qui se décompresse à chaque
lancement : environ 1,5 s perdue à chaque analyse et à chaque téléchargement. La version
« dossier » démarre en 0,5 s environ.

1. Téléchargez `yt-dlp_win.zip` depuis la
   [page des versions de yt-dlp](https://github.com/yt-dlp/yt-dlp/releases/latest).
2. Décompressez-le dans un dossier à lui, par exemple `C:\Outils\yt-dlp` : il contient
   `yt-dlp.exe` et un dossier `_internal`, qui doivent rester ensemble.
3. Dans `.env` : `YTDLP_PATH="C:\Outils\yt-dlp\yt-dlp.exe"`, puis relancez ClipBox.

## Installation

```powershell
git clone https://github.com/hmouktadir/clipbox.git
cd clipbox
composer setup
```

`composer setup` fait tout le reste :
- il installe les dépendances PHP et JavaScript ;
- il crée le fichier `.env` à partir de `.env.example` et génère la clé de l'application ;
- il crée la base de données SQLite (`database/database.sqlite`) et ses tables ;
- il construit l'interface.

Si `yt-dlp`, `ffmpeg` ou `deno` ne sont pas reconnus dans le terminal, ouvrez `.env` et
donnez leurs chemins complets :

```ini
YTDLP_PATH="C:\Outils\yt-dlp.exe"
FFMPEG_PATH="C:\Outils\ffmpeg\bin\ffmpeg.exe"
JS_RUNTIME_PATH="C:\Outils\deno.exe"
```

Pour retrouver le chemin d'un outil installé avec winget : `where.exe yt-dlp` (dans un
terminal où la commande fonctionne).

## Lancer ClipBox

```powershell
composer start
```

Puis ouvrez <http://127.0.0.1:8000>.

Cette commande construit l'interface (quelques secondes), puis lance trois programmes dans le
même terminal :

| Nom | Rôle |
|---|---|
| `server` | Le site lui-même |
| `worker` | Les téléchargements. **Sans lui, tout reste « En attente ».** |
| `scheduler` | Les tâches régulières : nettoyage des anciens fichiers, détection des téléchargements bloqués |

Pour modifier le code de ClipBox, utilisez plutôt `composer dev` : il ajoute `vite`, qui
recharge l'interface à chaque modification. Les pages s'affichent alors moins vite (0,6 à 1,6 s
au lieu de 0,2 à 0,4 s), car l'interface est servie en dizaines de petits fichiers.

Au démarrage, ClipBox remet aussi en ordre ce qu'un arrêt brutal a pu laisser : les
téléchargements interrompus passent en échec (vous pouvez les relancer) et les fichiers
temporaires sont effacés.

Pour arrêter : `Ctrl+C` dans le terminal.

## Utilisation

1. **Collez un lien YouTube** dans le champ de l'accueil. L'analyse démarre toute seule et
   affiche l'aperçu, la durée et les qualités disponibles. Les liens `youtube.com`, `youtu.be`
   et les Shorts sont acceptés. Pour un lien de playlist, seule la vidéo indiquée par le lien est
   téléchargée ; les directs sont refusés.
2. **Choisissez le format** : Vidéo MP4, Audio MP3 ou Audio M4A, et pour la vidéo la qualité
   maximale.
3. **Pour ne garder qu'un passage**, cochez « Ne garder qu'un passage » : faites glisser les
   deux poignées sur la pellicule, ou tapez le début et la fin (`1:05`, `1:02:30`).
4. **Cliquez sur « Télécharger »**. Le téléchargement apparaît dans « En cours » avec sa
   progression, sa vitesse et le temps restant.
5. Une fois terminé, **« Enregistrer le fichier »** l'enregistre sur votre PC avec un nom lisible.

Les autres pages :
- **Historique** : tous les téléchargements, avec recherche (titre, chaîne ou identifiant de la
  vidéo), filtre par statut et pagination.
- **Diagnostic** : vérifie que yt-dlp, FFmpeg, Deno, le worker et le planificateur fonctionnent,
  et l'espace disque. C'est la première page à ouvrir quand quelque chose ne marche pas.

Les fichiers sont gardés **7 jours** dans ClipBox (`storage/app/private/downloads`), puis
supprimés automatiquement. L'entrée reste dans l'historique. Pensez donc à enregistrer vos
fichiers.

## Réglages

Tous les réglages sont dans `.env` ; chacun est expliqué dans `.env.example`. Après une
modification, arrêtez ClipBox (`Ctrl+C`) puis relancez `composer start`.

| Réglage | Par défaut | Signification |
|---|---|---|
| `YTDLP_PATH` | `yt-dlp` | Nom ou chemin complet de yt-dlp |
| `FFMPEG_PATH` | `ffmpeg` | Nom ou chemin complet de FFmpeg |
| `JS_RUNTIME` / `JS_RUNTIME_PATH` | `deno` / vide | Runtime JavaScript utilisé par yt-dlp, et son chemin |
| `CLIPBOX_RETENTION_DAYS` | `7` | Jours de conservation des fichiers. `0` = jamais supprimés |
| `CLIPBOX_MAX_DURATION` | `14400` | Durée maximale d'une vidéo acceptée, en secondes (4 h) |
| `CLIPBOX_MAX_FILESIZE_MB` | `4096` | Taille maximale d'un fichier produit, en Mo |
| `CLIPBOX_MIN_FREE_DISK_MB` | `2048` | Espace disque à garder libre : en dessous, les téléchargements sont refusés |
| `CLIPBOX_MAX_PENDING` | `20` | Nombre maximal de téléchargements en attente ou en cours |
| `CLIPBOX_DOWNLOAD_TIMEOUT` | `7200` | Durée maximale d'un téléchargement, en secondes |

## Mettre à jour yt-dlp

YouTube change régulièrement. Quand des vidéos qui marchaient échouent soudain, la solution est
presque toujours de **mettre yt-dlp à jour**. La page Diagnostic prévient quand votre version a
plus de 3 mois.

- Installé avec winget :

  ```powershell
  winget upgrade yt-dlp.yt-dlp
  ```

- Version « dossier » ou fichier `yt-dlp.exe` téléchargé à la main (celui indiqué dans
  `YTDLP_PATH`) :

  ```powershell
  & "C:\Outils\yt-dlp.exe" -U
  ```

Aucun redémarrage de ClipBox n'est nécessaire. Vérifiez ensuite la version sur la page
Diagnostic.

## Dépannage

Commencez par la page **Diagnostic** : elle dit ce qui manque et comment le corriger.

**Tout reste « En attente ».** Le worker ne tourne pas. L'accueil l'indique aussi. Lancez
ClipBox avec `composer start` (ou `composer dev`), et non avec `php artisan serve` seul, qui ne
démarre que le site.

**La page reste noire ou vide.** Un fichier `public/hot` est resté après un arrêt brutal de
Vite : la page attend une interface qui ne tourne plus. Lancez ClipBox avec `composer start`, qui
supprime ce fichier, ou supprimez `public/hot` vous-même. Si vous utilisez `php artisan serve`
seul, construisez d'abord l'interface avec `npm run build`.

**« yt-dlp est introuvable » ou « FFmpeg est introuvable ».** Donnez le chemin complet dans
`.env` (`YTDLP_PATH`, `FFMPEG_PATH`), puis relancez ClipBox.

**« YouTube refuse temporairement la requête ».** YouTube limite les demandes trop nombreuses
ou croit avoir affaire à un robot. Attendez une heure environ, puis
[mettez yt-dlp à jour](#mettre-à-jour-yt-dlp).

**« yt-dlp semble obsolète » ou « Impossible d'analyser ce lien ».**
[Mettez yt-dlp à jour](#mettre-à-jour-yt-dlp), puis réessayez.

**« Mémoire insuffisante pour préparer le fichier ».** Pour couper un passage à la seconde
près, la vidéo est réencodée, ce qui demande beaucoup de mémoire. Fermez des applications,
choisissez une qualité plus basse, puis relancez. Les extraits vidéo sont déjà limités à 1080p
pour cette raison.

**« Espace disque insuffisant ».** Libérez de la place, supprimez d'anciens téléchargements
depuis l'Historique, ou baissez `CLIPBOX_MIN_FREE_DISK_MB`.

**« Le téléchargement a été interrompu ».** ClipBox a été arrêté pendant le téléchargement, ou
le worker ne répondait plus. Cliquez sur « Relancer ».

**Autre chose.** Les détails techniques sont dans `storage/logs` (un fichier par jour). Ils ne
sont jamais affichés dans le navigateur.

## Limites connues

- **Vitesse de téléchargement** : YouTube envoie chaque flux (image, son) à environ 3 à 5 Mo/s,
  même avec une connexion plus rapide. Une vidéo de 3 min en 1080p (80 Mo) prend donc une
  vingtaine de secondes. Un téléchargement lancé dans les 10 minutes qui suivent l'analyse
  démarre plus vite : ClipBox réutilise les informations déjà récupérées.
- **Un seul utilisateur, une seule machine.** ClipBox refuse toute connexion qui ne vient pas
  du PC lui-même. Ce n'est pas un service à mettre en ligne.
- **`php artisan serve` traite une requête à la fois.** Pendant l'enregistrement d'un gros
  fichier, la progression des autres téléchargements peut se figer quelques instants. C'est
  sans conséquence : elle reprend ensuite.
- **Extraits vidéo limités à 1080p** (voir « Mémoire insuffisante » ci-dessus). Les vidéos
  entières ne sont pas limitées.
- **« Meilleure qualité » au-delà de 1080p** peut donner un MP4 en VP9 ou AV1 plutôt qu'en
  H.264. Les lecteurs récents (navigateurs, VLC, application Films et TV de Windows) le lisent ;
  certains vieux appareils non. Choisissez 1080p pour un fichier H.264 compatible partout.
- **La recherche de l'historique** ne fait pas la différence entre majuscules et minuscules,
  sauf pour les lettres accentuées : « Été » ne trouve pas « été ».
- **Une vidéo à la fois** : pas de playlist entière. Pas de directs, ni de vidéos privées,
  soumises à une limite d'âge ou réservées aux membres.

## Sécurité

- ClipBox n'écoute que sur `127.0.0.1` et vérifie l'adresse de chaque visiteur et l'en-tête
  `Host`. Un site web ne peut donc pas viser ClipBox en faisant pointer son nom vers votre PC.
- Les actions qui modifient quelque chose (lancer, annuler, supprimer) exigent un en-tête que
  seule l'interface de ClipBox envoie. Elles sont refusées depuis une autre origine.
- Aucun site ne peut afficher ClipBox dans un cadre, ce qui empêche de vous faire cliquer à
  votre insu.
- Seuls les liens YouTube sont acceptés. yt-dlp reçoit une adresse reconstruite à partir de
  l'identifiant de la vidéo et des options fixées par ClipBox, jamais du texte libre. Ses
  fichiers de configuration personnels sont ignorés.
- Le navigateur ne reçoit jamais de chemin interne ni de message technique.

## Développement

| Action | Commande |
|---|---|
| Lancer pour l'usage quotidien (interface construite) | `composer start` |
| Tout lancer, avec rechargement de l'interface (Vite) | `composer dev` |
| Tests PHP (Pest) | `composer test` |
| Style PHP (Pint) | `vendor/bin/pint` (vérification seule : `composer lint`) |
| Tests de l'interface (Vitest) | `npm test` |
| Types / lint de l'interface | `npm run typecheck` · `npm run lint` |
| Construire l'interface | `npm run build` |

Le projet est une API JSON Laravel 12 (`app/`, `routes/api.php`), une file d'attente en base
de données pour les téléchargements (`app/Jobs/ProcessDownload.php`) et une interface React +
TypeScript (`resources/js`). Le cahier des charges est dans
[docs/cahier-des-charges.md](docs/cahier-des-charges.md).

Les tests n'appellent jamais YouTube : yt-dlp et les processus sont simulés.

Si `npm test` échoue au démarrage avec « failed to find the current suite », relancez-le :
cela arrive de temps en temps sur une machine qui manque de mémoire.

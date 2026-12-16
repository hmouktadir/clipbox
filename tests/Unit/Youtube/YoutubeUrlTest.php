<?php

use App\Enums\ErrorCode;
use App\Exceptions\ApiException;
use App\Youtube\YoutubeUrl;

it('accepte les formes de lien YouTube courantes', function (string $url) {
    expect(YoutubeUrl::parse($url)->videoId)->toBe('dQw4w9WgXcQ');
})->with([
    'watch' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
    'sans www' => 'https://youtube.com/watch?v=dQw4w9WgXcQ',
    'mobile' => 'https://m.youtube.com/watch?v=dQw4w9WgXcQ',
    'music' => 'https://music.youtube.com/watch?v=dQw4w9WgXcQ',
    'lien court' => 'https://youtu.be/dQw4w9WgXcQ',
    'lien court avec horodatage' => 'https://youtu.be/dQw4w9WgXcQ?t=42',
    'shorts' => 'https://www.youtube.com/shorts/dQw4w9WgXcQ',
    'embed' => 'https://www.youtube.com/embed/dQw4w9WgXcQ',
    'live' => 'https://www.youtube.com/live/dQw4w9WgXcQ',
    'paramètres en plus' => 'https://www.youtube.com/watch?feature=share&v=dQw4w9WgXcQ&t=10s',
    'vidéo dans une playlist' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ&list=PL1234567890',
    'barre finale' => 'https://www.youtube.com/shorts/dQw4w9WgXcQ/',
    'port 443 explicite' => 'https://www.youtube.com:443/watch?v=dQw4w9WgXcQ',
    'majuscules dans l’hôte' => 'HTTPS://WWW.YouTube.com/watch?v=dQw4w9WgXcQ',
    'espaces autour' => "  https://youtu.be/dQw4w9WgXcQ \n",
    'ancre' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ#t=30',
]);

it('reconstruit une URL canonique depuis le seul identifiant', function () {
    $url = YoutubeUrl::parse('https://m.youtube.com/watch?v=dQw4w9WgXcQ&list=PLx&index=3&t=10');

    expect($url->canonical())->toBe('https://www.youtube.com/watch?v=dQw4w9WgXcQ');
});

it('garde la casse de l’identifiant, qui est significative', function () {
    expect(YoutubeUrl::parse('https://youtu.be/AbC-_12xYz9')->videoId)->toBe('AbC-_12xYz9');
});

it('refuse les liens invalides', function (string $url) {
    expect(YoutubeUrl::tryParse($url))->toBeNull();
})->with([
    'vide' => '',
    'texte' => 'pas un lien',
    'http' => 'http://www.youtube.com/watch?v=dQw4w9WgXcQ',
    'sans schéma' => 'www.youtube.com/watch?v=dQw4w9WgXcQ',
    'schéma relatif' => '//www.youtube.com/watch?v=dQw4w9WgXcQ',
    'autre schéma' => 'ftp://www.youtube.com/watch?v=dQw4w9WgXcQ',
    'identifiant trop court' => 'https://www.youtube.com/watch?v=dQw4w9WgXc',
    'identifiant trop long' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQQ',
    'caractère interdit dans l’identifiant' => 'https://www.youtube.com/watch?v=dQw4w9WgX.Q',
    'sans identifiant' => 'https://www.youtube.com/watch',
    'v vide' => 'https://www.youtube.com/watch?v=',
    'v en tableau' => 'https://www.youtube.com/watch?v[]=dQw4w9WgXcQ',
    'playlist seule' => 'https://www.youtube.com/playlist?list=PL1234567890',
    'chaîne' => 'https://www.youtube.com/@machaine',
    'page d’accueil' => 'https://www.youtube.com/',
    'chemin inconnu' => 'https://www.youtube.com/clip/dQw4w9WgXcQ',
    'segment en trop' => 'https://www.youtube.com/shorts/dQw4w9WgXcQ/extra',
    'lien court sans identifiant' => 'https://youtu.be/',
    'autre port' => 'https://www.youtube.com:8443/watch?v=dQw4w9WgXcQ',
    'hôte hors liste' => 'https://gaming.youtube.com/watch?v=dQw4w9WgXcQ',
    'nocookie' => 'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ',
]);

it('refuse les liens malveillants', function (string $url) {
    expect(YoutubeUrl::tryParse($url))->toBeNull();
})->with([
    'identifiants dans l’URL' => 'https://www.youtube.com@evil.example/watch?v=dQw4w9WgXcQ',
    'utilisateur et mot de passe' => 'https://user:pass@www.youtube.com/watch?v=dQw4w9WgXcQ',
    'suffixe trompeur' => 'https://www.youtube.com.evil.example/watch?v=dQw4w9WgXcQ',
    'préfixe trompeur' => 'https://evilyoutube.com/watch?v=dQw4w9WgXcQ',
    'sous-domaine trompeur' => 'https://youtube.com.evil.example/watch?v=dQw4w9WgXcQ',
    'point final dans l’hôte' => 'https://www.youtube.com./watch?v=dQw4w9WgXcQ',
    'barre oblique inverse' => 'https://evil.example\\@www.youtube.com/watch?v=dQw4w9WgXcQ',
    'homographe cyrillique' => 'https://www.yоutube.com/watch?v=dQw4w9WgXcQ',
    'hôte encodé' => 'https://www.%79outube.com/watch?v=dQw4w9WgXcQ',
    'javascript' => 'javascript:alert(1)//www.youtube.com/watch?v=dQw4w9WgXcQ',
    'data' => 'data:text/html,https://youtu.be/dQw4w9WgXcQ',
    'file' => 'file:///C:/Windows/win.ini',
    'injection d’option' => 'https://www.youtube.com/watch?v=--exec=calc',
    'injection shell' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ;calc',
    'injection shell encodée' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ%26calc',
    'espace interne' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ &calc',
    'saut de ligne' => "https://www.youtube.com/watch?v=dQw4w9WgXcQ\n--exec calc",
    'octet nul' => "https://www.youtube.com/watch?v=dQw4w9WgXcQ\0",
    'redirection' => 'https://www.youtube.com/redirect?q=https://evil.example',
    'adresse IP' => 'https://142.250.74.46/watch?v=dQw4w9WgXcQ',
    'trop long' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ&x='.str_repeat('a', 2100),
]);

it('lève INVALID_URL avec le détail du champ', function () {
    try {
        YoutubeUrl::parse('https://evil.example/watch?v=dQw4w9WgXcQ');
        $this->fail('Une exception était attendue.');
    } catch (ApiException $e) {
        expect($e->errorCode)->toBe(ErrorCode::InvalidUrl)
            ->and($e->details)->toHaveKey('fields.url');
    }
});

it('valide l’identifiant passé directement', function () {
    expect(YoutubeUrl::fromVideoId('dQw4w9WgXcQ')->canonical())->toBe('https://www.youtube.com/watch?v=dQw4w9WgXcQ');

    YoutubeUrl::fromVideoId('--exec=calc');
})->throws(InvalidArgumentException::class);

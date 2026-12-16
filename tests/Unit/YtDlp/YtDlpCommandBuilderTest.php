<?php

use App\Youtube\YoutubeUrl;
use App\YtDlp\YtDlpCommandBuilder;

it('construit la commande d’analyse sous forme de tableau d’arguments', function () {
    $command = (new YtDlpCommandBuilder)->metadata(
        'C:\\Outils\\yt dlp\\yt-dlp.exe',
        YoutubeUrl::parse('https://youtu.be/dQw4w9WgXcQ?list=PLx&t=3'),
    );

    expect($command)->toBe([
        'C:\\Outils\\yt dlp\\yt-dlp.exe',
        '--ignore-config',
        '--no-playlist',
        '--encoding', 'utf-8',
        '--socket-timeout', '20',
        '--no-js-runtimes',
        '--js-runtimes', 'deno',
        '--skip-download',
        '--dump-single-json',
        '--',
        'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
    ]);
});

it('place l’URL canonique en dernier, juste après « -- »', function () {
    // Un identifiant valide peut commencer par « - » : « -- » empêche de le lire comme une option.
    $command = (new YtDlpCommandBuilder)->metadata('yt-dlp', YoutubeUrl::fromVideoId('-abcdefghij'));

    expect(array_slice($command, -2))->toBe(['--', 'https://www.youtube.com/watch?v=-abcdefghij'])
        ->and(array_count_values($command)['--'])->toBe(1);
});

it('transmet le runtime JavaScript et son chemin configurés', function () {
    config([
        'clipbox.binaries.js_runtime' => ' Node ',
        'clipbox.binaries.js_runtime_path' => '"C:\\Program Files\\nodejs\\node.exe"',
    ]);

    $command = YtDlpCommandBuilder::fromConfig()->metadata('yt-dlp', YoutubeUrl::fromVideoId('dQw4w9WgXcQ'));
    $index = array_search('--js-runtimes', $command, true);

    expect($command[$index + 1])->toBe('node:C:\\Program Files\\nodejs\\node.exe')
        ->and($command[$index - 1])->toBe('--no-js-runtimes');
});

it('ignore un chemin de runtime vide', function () {
    config(['clipbox.binaries.js_runtime' => 'deno', 'clipbox.binaries.js_runtime_path' => '  ']);

    expect(YtDlpCommandBuilder::fromConfig()->metadata('yt-dlp', YoutubeUrl::fromVideoId('dQw4w9WgXcQ')))
        ->toContain('deno');
});

it('refuse un runtime JavaScript inconnu', function () {
    new YtDlpCommandBuilder('powershell');
})->throws(InvalidArgumentException::class);

<?php

use App\Downloads\Progress\ProgressEvent;
use App\Downloads\Progress\ProgressParser;
use App\Downloads\Progress\ProgressTracker;

/** Ligne de progression telle qu'émise par yt-dlp 2026.12.12 avec notre gabarit (raccourcie). */
function realProgressLine(string $status, int $downloaded, ?int $total, ?float $speed, ?int $eta, string $format): string
{
    return 'CLIPBOX_PROGRESS '.json_encode([
        'progress' => [
            'status' => $status,
            'downloaded_bytes' => $downloaded,
            'total_bytes' => $total,
            'tmpfilename' => 'C:\\tmp\\media.mp4',
            'filename' => 'C:\\tmp\\media.mp4',
            'eta' => $eta,
            'speed' => $speed,
            'elapsed' => 0.18,
            '_percent_str' => '  0.5%',
            '_default_template' => '  0.5% of  614.43KiB',
        ],
        'format_id' => $format,
    ]);
}

it('lit une ligne de progression réelle de yt-dlp', function () {
    $line = 'CLIPBOX_PROGRESS {"progress":{"status": "downloading", "downloaded_bytes": 3072, "total_bytes": 629172, '
        .'"tmpfilename": "C:\\\\x\\\\media.mp4", "filename": "C:\\\\x\\\\media.mp4", "eta": 0, "speed": 1379392.1301787817, '
        .'"elapsed": 0.1808936595916748, "ctx_id": null, "_eta_str": "00:00", "_percent": 0.4882607617630791},"format_id":"18"}';

    $event = (new ProgressParser)->parse($line);

    expect($event->type)->toBe(ProgressEvent::DOWNLOAD)
        ->and($event->status)->toBe('downloading')
        ->and($event->downloadedBytes)->toBe(3072)
        ->and($event->totalBytes)->toBe(629172)
        ->and($event->speed)->toBe(1379392.1301787817)
        ->and($event->eta)->toBe(0)
        ->and($event->formatId)->toBe('18')
        ->and($event->fraction())->toEqualWithDelta(0.00488, 0.0001);
});

it('utilise la taille estimée puis les fragments quand la taille est inconnue', function () {
    $parser = new ProgressParser;

    $estimate = $parser->parse('CLIPBOX_PROGRESS {"progress":{"status":"downloading","downloaded_bytes":50,"total_bytes":null,"total_bytes_estimate":200},"format_id":"137"}');
    $fragments = $parser->parse('CLIPBOX_PROGRESS {"progress":{"status":"downloading","downloaded_bytes":50,"fragment_index":3,"fragment_count":12},"format_id":"137"}');
    $unknown = $parser->parse('CLIPBOX_PROGRESS {"progress":{"status":"downloading","downloaded_bytes":50},"format_id":null}');

    expect($estimate->fraction())->toBe(0.25)
        ->and($fragments->fraction())->toBe(0.25)
        ->and($unknown->fraction())->toBeNull()
        ->and($unknown->formatId)->toBeNull();
});

it('lit les lignes de post-traitement, de format et de fichier final', function () {
    $parser = new ProgressParser;

    $post = $parser->parse('CLIPBOX_POSTPROCESS {"status": "started", "postprocessor": "Merger", "_default_template": "Merger started"}');
    $format = $parser->parse('CLIPBOX_FORMAT "135+140"');
    $file = $parser->parse('CLIPBOX_FILE "C:\\\\Users\\\\Jos\u00e9 L\u00f3pez\\\\tmp\\\\media.mp4"');

    expect($post->type)->toBe(ProgressEvent::POSTPROCESS)
        ->and($post->status)->toBe('started')
        ->and($post->postprocessor)->toBe('Merger')
        ->and($format->formatId)->toBe('135+140')
        ->and($file->path)->toBe('C:\\Users\\José López\\tmp\\media.mp4');
});

it('ignore le texte affiché et les lignes mal formées', function (string $line) {
    expect((new ProgressParser)->parse($line))->toBeNull();
})->with([
    '[download]  42.0% of 10.00MiB at 1.00MiB/s ETA 00:05',
    'WARNING: [youtube] something',
    '',
    'CLIPBOX_PROGRESS',
    'CLIPBOX_PROGRESS {pas du json',
    'CLIPBOX_PROGRESS {"progress":"texte"}',
    'CLIPBOX_PROGRESS {"progress":{"downloaded_bytes":1}}',
    'CLIPBOX_POSTPROCESS {"postprocessor":"Merger"}',
    'CLIPBOX_FORMAT 135',
    'CLIPBOX_FILE ""',
    'CLIPBOX_INCONNU {"a":1}',
    'xCLIPBOX_PROGRESS {"progress":{"status":"downloading"}}',
]);

it('ignore les nombres invalides (négatifs, NaN)', function () {
    $event = (new ProgressParser)->parse('CLIPBOX_PROGRESS {"progress":{"status":"downloading","downloaded_bytes":-5,"total_bytes":"100","speed":-1,"eta":1e400},"format_id":"18"}');

    expect($event->downloadedBytes)->toBeNull()
        ->and($event->totalBytes)->toBeNull()
        ->and($event->speed)->toBeNull()
        ->and($event->eta)->toBeNull();
});

it('suit un flux unique jusqu’à 100 %', function () {
    $parser = new ProgressParser;
    $tracker = new ProgressTracker;

    $tracker->apply($parser->parse(realProgressLine('downloading', 250, 1000, 2048.4, 12, '18')));
    expect($tracker->snapshot())->toBe(['progress' => 25.0, 'speed' => 2048, 'eta_seconds' => 12]);

    $tracker->apply($parser->parse(realProgressLine('finished', 1000, 1000, 900.0, null, '18')));
    expect($tracker->snapshot())->toBe(['progress' => 100.0, 'speed' => null, 'eta_seconds' => null]);
});

it('répartit la progression entre la vidéo et l’audio fusionnés', function () {
    $parser = new ProgressParser;
    $tracker = new ProgressTracker;

    $tracker->apply($parser->parse('CLIPBOX_FORMAT "135+140"'));
    $tracker->apply($parser->parse(realProgressLine('downloading', 500, 1000, 1.0, 5, '135')));
    expect($tracker->percent())->toBe(25.0);

    $tracker->apply($parser->parse(realProgressLine('finished', 1000, 1000, 1.0, null, '135')));
    expect($tracker->percent())->toBe(50.0);

    $tracker->apply($parser->parse(realProgressLine('downloading', 100, 400, 1.0, 1, '140')));
    expect($tracker->percent())->toBe(62.5);

    $tracker->apply($parser->parse(realProgressLine('finished', 400, 400, 1.0, null, '140')));
    expect($tracker->percent())->toBe(100.0);
});

it('ne recule jamais et reste inconnu sans information (extrait)', function () {
    $parser = new ProgressParser;
    $tracker = new ProgressTracker;

    $tracker->apply($parser->parse('CLIPBOX_PROGRESS {"progress":{"status":"downloading","downloaded_bytes":10},"format_id":"18"}'));
    expect($tracker->percent())->toBeNull();

    $tracker->apply($parser->parse(realProgressLine('downloading', 800, 1000, null, null, '18')));
    $tracker->apply($parser->parse(realProgressLine('downloading', 200, 1000, null, null, '18')));
    expect($tracker->percent())->toBe(80.0);
});

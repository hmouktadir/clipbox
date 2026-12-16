<?php

use App\Enums\ErrorCode;
use App\Enums\OutputFormat;
use App\Enums\VideoQuality;

it('donne un message et un statut HTTP d’erreur à chaque code', function (ErrorCode $code) {
    expect($code->message())->not->toBeEmpty()
        ->and($code->httpStatus())->toBeGreaterThanOrEqual(400)->toBeLessThan(600);
})->with(ErrorCode::cases());

it('ne réserve le choix de qualité qu’à la vidéo', function () {
    expect(OutputFormat::Mp4->supportsQuality())->toBeTrue()
        ->and(OutputFormat::Mp3->supportsQuality())->toBeFalse()
        ->and(OutputFormat::M4a->isAudio())->toBeTrue()
        ->and(OutputFormat::Mp4->isAudio())->toBeFalse();
});

it('associe chaque format à un type MIME', function () {
    expect(OutputFormat::Mp4->mimeType())->toBe('video/mp4')
        ->and(OutputFormat::Mp3->mimeType())->toBe('audio/mpeg')
        ->and(OutputFormat::M4a->mimeType())->toBe('audio/mp4');
});

it('traduit chaque qualité en hauteur maximale', function () {
    expect(VideoQuality::Best->maxHeight())->toBeNull()
        ->and(VideoQuality::P1080->maxHeight())->toBe(1080)
        ->and(VideoQuality::P720->maxHeight())->toBe(720)
        ->and(VideoQuality::P480->maxHeight())->toBe(480);
});

it('refuse les valeurs hors liste', function () {
    expect(OutputFormat::tryFrom('webm'))->toBeNull()
        ->and(VideoQuality::tryFrom('4320p'))->toBeNull();
});

it('limite la qualité d’un extrait vidéo à 1080p', function (VideoQuality $quality, VideoQuality $expected) {
    expect(VideoQuality::forClip($quality))->toBe($expected);
})->with([
    [VideoQuality::Best, VideoQuality::P1080],
    [VideoQuality::P1080, VideoQuality::P1080],
    [VideoQuality::P720, VideoQuality::P720],
    [VideoQuality::P480, VideoQuality::P480],
]);

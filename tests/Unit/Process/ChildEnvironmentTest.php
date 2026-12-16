<?php

use App\Process\ChildEnvironment;

it('reprend les variables système et du profil définies', function () {
    $variables = ChildEnvironment::variables();

    expect($variables)->toHaveKeys(['SYSTEMROOT', 'PATH', 'TEMP', 'TMP'])
        ->and($variables['TEMP'])->toBe(getenv('TEMP'));
})->skip(PHP_OS_FAMILY !== 'Windows', 'Variables propres à Windows.');

it('omet les variables absentes ou vides et ne transmet rien d’autre', function () {
    $previous = getenv('LOCALAPPDATA');
    putenv('LOCALAPPDATA=');

    try {
        $variables = ChildEnvironment::variables();
    } finally {
        putenv($previous === false ? 'LOCALAPPDATA' : 'LOCALAPPDATA='.$previous);
    }

    expect($variables)->not->toHaveKey('LOCALAPPDATA')
        ->and(array_diff(array_keys($variables), ChildEnvironment::VARIABLES))->toBe([]);
});

<?php

use App\Enums\DownloadStatus as S;

$allowed = [
    'queued → downloading' => [S::Queued, S::Downloading],
    'queued → failed' => [S::Queued, S::Failed],
    'queued → cancelled' => [S::Queued, S::Cancelled],
    'downloading → processing' => [S::Downloading, S::Processing],
    'downloading → failed' => [S::Downloading, S::Failed],
    'downloading → cancelled' => [S::Downloading, S::Cancelled],
    'processing → completed' => [S::Processing, S::Completed],
    'processing → failed' => [S::Processing, S::Failed],
    'processing → cancelled' => [S::Processing, S::Cancelled],
    'failed → queued (relance)' => [S::Failed, S::Queued],
    'cancelled → queued (relance)' => [S::Cancelled, S::Queued],
];

it('autorise les transitions prévues', function (S $from, S $to) {
    expect($from->canTransitionTo($to))->toBeTrue();
})->with($allowed);

it('refuse toutes les autres transitions', function () use ($allowed) {
    $allowedPairs = array_map(fn (array $pair) => $pair[0]->value.'>'.$pair[1]->value, array_values($allowed));

    foreach (S::cases() as $from) {
        foreach (S::cases() as $to) {
            $expected = in_array($from->value.'>'.$to->value, $allowedPairs, true);
            expect($from->canTransitionTo($to))->toBe($expected, "{$from->value} → {$to->value}");
        }
    }
});

it('ne permet aucune sortie de l’état terminé', function () {
    expect(S::Completed->allowedTransitions())->toBe([]);
});

it('classe les statuts actifs et terminaux', function () {
    expect(S::active())->toBe([S::Queued, S::Downloading, S::Processing])
        ->and(S::Completed->isTerminal())->toBeTrue()
        ->and(S::Downloading->isRunning())->toBeTrue()
        ->and(S::Queued->isRunning())->toBeFalse()
        ->and(S::Failed->isRetryable())->toBeTrue()
        ->and(S::Completed->isRetryable())->toBeFalse();
});

it('a un libellé français pour chaque statut', function (S $status) {
    expect($status->label())->not->toBeEmpty();
})->with(S::cases());

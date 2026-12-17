<?php

use App\System\Heartbeats;
use Carbon\CarbonImmutable;
use Illuminate\Queue\Events\Looping;
use Illuminate\Support\Facades\Cache;

afterEach(function () {
    CarbonImmutable::setTestNow();
});

it('considère un service actif tant que son signal est récent', function () {
    CarbonImmutable::setTestNow('2026-12-17 10:00:00');
    $heartbeats = new Heartbeats(Cache::store());

    expect($heartbeats->isAlive(Heartbeats::WORKER))->toBeFalse()
        ->and($heartbeats->state(Heartbeats::WORKER))->toBe(['alive' => false, 'last_seen_at' => null]);

    $heartbeats->beat(Heartbeats::WORKER);
    CarbonImmutable::setTestNow('2026-12-17 10:00:45');
    expect($heartbeats->isAlive(Heartbeats::WORKER))->toBeTrue();

    CarbonImmutable::setTestNow('2026-12-17 10:00:46');
    expect($heartbeats->isAlive(Heartbeats::WORKER))->toBeFalse()
        ->and($heartbeats->lastSeen(Heartbeats::WORKER)?->toIso8601String())->toBe('2026-12-17T10:00:00+00:00');
});

it('laisse plus de temps au planificateur, qui tourne chaque minute', function () {
    CarbonImmutable::setTestNow('2026-12-17 10:00:00');
    $heartbeats = new Heartbeats(Cache::store());
    $heartbeats->beat(Heartbeats::SCHEDULER);

    CarbonImmutable::setTestNow('2026-12-17 10:02:30');
    expect($heartbeats->isAlive(Heartbeats::SCHEDULER))->toBeTrue();
});

it('espace les écritures dans un même processus', function () {
    CarbonImmutable::setTestNow('2026-12-17 10:00:00');
    $heartbeats = new Heartbeats(Cache::store());
    $heartbeats->beat(Heartbeats::WORKER);

    CarbonImmutable::setTestNow('2026-12-17 10:00:04');
    $heartbeats->beat(Heartbeats::WORKER);
    expect($heartbeats->lastSeen(Heartbeats::WORKER)?->format('H:i:s'))->toBe('10:00:00');

    CarbonImmutable::setTestNow('2026-12-17 10:00:05');
    $heartbeats->beat(Heartbeats::WORKER);
    expect($heartbeats->lastSeen(Heartbeats::WORKER)?->format('H:i:s'))->toBe('10:00:05');
});

it('reçoit le signal du worker à chaque tour de la boucle de la file', function () {
    event(new Looping('database', 'downloads,default'));

    expect(app(Heartbeats::class)->isAlive(Heartbeats::WORKER))->toBeTrue();
});

it('planifie le nettoyage, la détection des blocages et le signal du planificateur', function () {
    $this->artisan('schedule:list')
        ->expectsOutputToContain('clipbox:fail-stale')
        ->expectsOutputToContain('clipbox:cleanup')
        ->expectsOutputToContain('clipbox:scheduler-heartbeat')
        ->assertSuccessful();
});

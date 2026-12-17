<?php

use App\Enums\ErrorCode;
use App\Exceptions\ApiException;
use App\Http\Middleware\AddSecurityHeaders;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    // Routes de test montées dans le groupe « api » réel (mêmes middlewares).
    Route::middleware('api')->prefix('api/v1/_test')->group(function () {
        Route::post('/validate', fn (Request $r) => $r->validate(['name' => 'required']));
        Route::get('/boom', fn () => throw new RuntimeException('C:\\secret\\chemin interne'));
        Route::get('/business', fn () => throw new ApiException(ErrorCode::VideoPrivate, details: ['video_id' => 'abc']));
        Route::post('/write', fn () => ['ok' => true]);
        Route::get('/read', fn () => ['ok' => true]);
    });
});

function writeHeaders(array $extra = []): array
{
    return array_merge(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'], $extra);
}

it('renvoie une route inconnue au format d’erreur JSON', function () {
    $this->getJson('/api/v1/nexiste-pas')
        ->assertNotFound()
        ->assertExactJson(['error' => ['code' => 'NOT_FOUND', 'message' => 'Élément introuvable.', 'details' => []]]);
});

it('formate les erreurs de validation avec le détail par champ', function () {
    $this->postJson('/api/v1/_test/validate', [], writeHeaders())
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'VALIDATION_FAILED')
        ->assertJsonStructure(['error' => ['code', 'message', 'details' => ['fields' => ['name']]]]);
});

it('rend les erreurs métier avec leur code, message et détails', function () {
    $this->getJson('/api/v1/_test/business')
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'VIDEO_PRIVATE')
        ->assertJsonPath('error.message', 'Cette vidéo est privée.')
        ->assertJsonPath('error.details.video_id', 'abc');
});

it('ne divulgue ni trace ni chemin interne en cas d’erreur inattendue', function () {
    config(['app.debug' => true]);

    $response = $this->getJson('/api/v1/_test/boom')
        ->assertStatus(500)
        ->assertJsonPath('error.code', 'INTERNAL_ERROR');

    expect($response->getContent())
        ->not->toContain('secret')
        ->not->toContain('trace')
        ->not->toContain('RuntimeException');
});

it('refuse une méthode non prévue', function () {
    $this->deleteJson('/api/v1/_test/read', [], writeHeaders())
        ->assertStatus(405)
        ->assertJsonPath('error.code', 'METHOD_NOT_ALLOWED');
});

it('refuse les clients qui ne sont pas sur la machine locale', function () {
    $this->withServerVariables(['REMOTE_ADDR' => '192.168.1.20'])
        ->getJson('/api/v1/_test/read')
        ->assertForbidden()
        ->assertJsonPath('error.code', 'FORBIDDEN');
});

it('refuse un en-tête Host étranger (DNS rebinding)', function () {
    $this->getJson('http://attaquant.example/api/v1/_test/read')
        ->assertForbidden();
});

it('accepte localhost et 127.0.0.1', function (string $host) {
    $this->getJson("http://{$host}:8000/api/v1/_test/read")->assertOk();
})->with(['localhost', '127.0.0.1']);

it('exige X-Requested-With pour les écritures', function () {
    $this->postJson('/api/v1/_test/write')
        ->assertForbidden();

    $this->postJson('/api/v1/_test/write', [], writeHeaders())
        ->assertOk();
});

it('refuse une écriture venant d’une origine étrangère', function () {
    $this->postJson('/api/v1/_test/write', [], writeHeaders(['Origin' => 'https://evil.example']))
        ->assertForbidden();

    $this->postJson('/api/v1/_test/write', [], writeHeaders(['Origin' => 'http://127.0.0.1:8000']))
        ->assertOk();
});

it('ne répond pas favorablement aux requêtes CORS préalables', function () {
    $response = $this->call('OPTIONS', '/api/v1/_test/write', server: [
        'HTTP_ORIGIN' => 'https://evil.example',
        'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
        'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'x-requested-with',
    ]);

    expect($response->headers->has('Access-Control-Allow-Origin'))->toBeFalse();
});

it('limite le débit de l’API et indique quand réessayer', function () {
    config(['clipbox.rate_limits.api' => 2]);

    $this->getJson('/api/v1/_test/read')->assertOk();
    $this->getJson('/api/v1/_test/read')->assertOk();
    $this->getJson('/api/v1/_test/read')
        ->assertStatus(429)
        ->assertJsonPath('error.code', 'RATE_LIMITED')
        ->assertJsonStructure(['error' => ['details' => ['retry_after']]]);
});

it('sert l’application React sur les adresses hors API', function (string $path) {
    $this->withoutVite()->get($path)->assertOk()->assertSee('<div id="root">', false);
})->with(['/', '/historique', '/diagnostic']);

it('interdit l’affichage dans un cadre et ajoute les en-têtes de sécurité', function (string $path) {
    $response = $this->get($path);

    foreach (AddSecurityHeaders::HEADERS as $name => $value) {
        $response->assertHeader($name, $value);
    }
})->with(['/', '/historique', '/api/v1/_test/read', '/api/v1/nexiste-pas']);

it('ajoute les en-têtes de sécurité même aux requêtes refusées', function () {
    $this->withServerVariables(['REMOTE_ADDR' => '192.168.1.20'])
        ->getJson('/api/v1/_test/read')
        ->assertForbidden()
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('Content-Security-Policy', "frame-ancestors 'none'");
});

<?php

namespace App\Providers;

use App\Process\ProcessLauncher;
use App\Process\SymfonyProcessLauncher;
use App\System\Heartbeats;
use App\YtDlp\ProcessYtDlpClient;
use App\YtDlp\YtDlpClient;
use App\YtDlp\YtDlpCommandBuilder;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(YtDlpCommandBuilder::class, fn () => YtDlpCommandBuilder::fromConfig());
        $this->app->bind(YtDlpClient::class, ProcessYtDlpClient::class);
        $this->app->bind(ProcessLauncher::class, SymfonyProcessLauncher::class);
        // Un seul exemplaire par processus : espace les écritures du signal de vie.
        $this->app->singleton(Heartbeats::class);
    }

    public function boot(): void
    {
        // Détecte tôt les attributs inconnus ou le chargement paresseux involontaire.
        Model::shouldBeStrict(! $this->app->isProduction());

        $this->configureRateLimiting();

        // Signal de vie du worker (page Diagnostic, avertissement de l'accueil).
        Queue::looping(fn () => $this->app->make(Heartbeats::class)->beat(Heartbeats::WORKER));
    }

    private function configureRateLimiting(): void
    {
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute((int) config('clipbox.rate_limits.api'))->by($request->ip()));
        RateLimiter::for('analyze', fn (Request $request) => Limit::perMinute((int) config('clipbox.rate_limits.analyze'))->by($request->ip()));
        RateLimiter::for('downloads', fn (Request $request) => Limit::perMinute((int) config('clipbox.rate_limits.downloads'))->by($request->ip()));
        RateLimiter::for('health', fn (Request $request) => Limit::perMinute((int) config('clipbox.rate_limits.health'))->by($request->ip()));
    }
}

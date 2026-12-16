<?php

namespace App\Providers;

use App\Process\ProcessLauncher;
use App\Process\SymfonyProcessLauncher;
use App\YtDlp\ProcessYtDlpClient;
use App\YtDlp\YtDlpClient;
use App\YtDlp\YtDlpCommandBuilder;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(YtDlpCommandBuilder::class, fn () => YtDlpCommandBuilder::fromConfig());
        $this->app->bind(YtDlpClient::class, ProcessYtDlpClient::class);
        $this->app->bind(ProcessLauncher::class, SymfonyProcessLauncher::class);
    }

    public function boot(): void
    {
        // Détecte tôt les attributs inconnus ou le chargement paresseux involontaire.
        Model::shouldBeStrict(! $this->app->isProduction());

        $this->configureRateLimiting();
    }

    private function configureRateLimiting(): void
    {
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute((int) config('clipbox.rate_limits.api'))->by($request->ip()));
        RateLimiter::for('analyze', fn (Request $request) => Limit::perMinute((int) config('clipbox.rate_limits.analyze'))->by($request->ip()));
        RateLimiter::for('downloads', fn (Request $request) => Limit::perMinute((int) config('clipbox.rate_limits.downloads'))->by($request->ip()));
    }
}

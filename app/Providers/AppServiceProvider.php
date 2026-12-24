<?php

namespace App\Providers;

use App\Support\SqliteConnector;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        if (PHP_VERSION_ID < 80400) {
            $this->app->bind('db.connector.sqlite', SqliteConnector::class);
        }
    }

    public function boot(): void
    {
        // Hosting bersama sering meneruskan https sebagai http biasa.
        str_starts_with((string) config('app.url'), 'https://') && URL::forceScheme('https');
        // Alat dibatasi per kunci, karena satu pabrik biasanya memakai satu alamat internet.
        RateLimiter::for('alat', fn (Request $r) => [Limit::perMinute(240)->by('alat:'.sha1((string) $r->bearerToken())), Limit::perMinute(3000)->by('alat-ip:'.$r->ip())]);
    }
}

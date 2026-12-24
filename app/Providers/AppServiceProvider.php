<?php

namespace App\Providers;

use App\Support\SqliteConnector;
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
    }
}

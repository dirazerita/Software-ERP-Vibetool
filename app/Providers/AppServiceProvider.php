<?php

namespace App\Providers;

use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Hosting bersama sering meneruskan https sebagai http biasa.
        str_starts_with((string) config('app.url'), 'https://') && URL::forceScheme('https');
    }
}

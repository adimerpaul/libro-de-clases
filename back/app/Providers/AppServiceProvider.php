<?php

namespace App\Providers;

use App\Support\ColegioActual;
use Illuminate\Database\Events\MigrationsStarted;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // migrate:fresh borra la tabla colegios: que el trait DelColegio vuelva a comprobarla
        Event::listen(MigrationsStarted::class, fn () => ColegioActual::reiniciar());
    }
}

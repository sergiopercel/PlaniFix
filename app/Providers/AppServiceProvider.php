<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Gate;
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
        // Acciones reservadas al coordinador (p. ej. gestionar entrenadores).
        // Se usa en rutas con ->middleware('can:administrar') y en vistas con @can('administrar').
        Gate::define('administrar', fn (User $user) => $user->rol === 'admin');

        // ->links() genera por defecto la paginación con clases de Tailwind: se usa la plantilla de Bootstrap 5.
        Paginator::useBootstrapFive();
    }
}

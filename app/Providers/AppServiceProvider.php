<?php

namespace App\Providers;

use App\Models\User;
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
    }
}

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('layouts._cabecera')
    </head>
    <body class="bg-body-tertiary">
        {{-- Pantallas de acceso (login, recuperar contraseña...): tarjeta centrada con el logo completo del centro --}}
        <main class="min-vh-100 d-flex align-items-center justify-content-center py-4 px-3">
            <div class="card shadow-sm tarjeta-acceso">
                <div class="card-body p-4">
                    <div class="text-center mb-4">
                        <x-application-logo variante="logo_acceso" class="logo-acceso" />
                    </div>

                    {{ $slot }}
                </div>
            </div>
        </main>
    </body>
</html>

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('layouts._cabecera')
    </head>
    <body class="bg-body-tertiary">
        @include('layouts.navigation')

        @isset($header)
            <header class="bg-body border-bottom">
                <div class="container py-3">
                    {{ $header }}
                </div>
            </header>
        @endisset

        <main class="container py-4">
            @include('layouts._avisos')

            {{ $slot }}
        </main>
    </body>
</html>

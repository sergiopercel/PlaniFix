{{-- <head> común a todos los layouts. Sin fuentes externas: la app funciona en la red local del centro sin internet. --}}
@use('App\Support\Marca')

<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">

<title>{{ isset($titulo) ? "{$titulo} · " : '' }}{{ Marca::nombre() }}</title>

<link rel="icon" href="{{ Marca::url('favicon') }}">
<link rel="apple-touch-icon" href="{{ Marca::url('icono_app') }}">

@vite(['resources/sass/app.scss', 'resources/js/app.js'])

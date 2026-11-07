{{-- Logo del centro (o el neutro de PlaniFix). variante: 'logo' (barra de navegación) o 'logo_acceso' (inicio de sesión). --}}
@props(['variante' => 'logo'])

<img src="{{ \App\Support\Marca::url($variante) }}" alt="{{ \App\Support\Marca::nombre() }}" {{ $attributes }}>

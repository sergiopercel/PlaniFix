@php
    // Secciones del menú. Un único menú sirve para escritorio y para móvil/tablet (Bootstrap lo pliega tras el botón ☰).
    $secciones = [
        ['ruta' => 'dashboard', 'activa' => 'dashboard', 'texto' => 'Panel'],
        ['ruta' => 'ejercicios.index', 'activa' => 'ejercicios.*', 'texto' => 'Ejercicios'],
        ['ruta' => 'alumnos.index', 'activa' => 'alumnos.*', 'texto' => 'Alumnos'],
        ['ruta' => 'entrenadores.index', 'activa' => 'entrenadores.*', 'texto' => 'Entrenadores', 'permiso' => 'administrar'],
    ];
@endphp

<nav class="navbar navbar-expand-md bg-body border-bottom shadow-sm">
    <div class="container">
        <a class="navbar-brand" href="{{ route('dashboard') }}">
            <x-application-logo />
        </a>

        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#menu-principal" aria-controls="menu-principal" aria-expanded="false" aria-label="Abrir el menú">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="menu-principal">
            <ul class="navbar-nav me-auto">
                @foreach ($secciones as $seccion)
                    @if (! isset($seccion['permiso']) || Gate::allows($seccion['permiso']))
                    @php($activa = request()->routeIs($seccion['activa']))
                    <li class="nav-item">
                        <a class="nav-link @if ($activa) active fw-semibold @endif" href="{{ route($seccion['ruta']) }}" @if ($activa) aria-current="page" @endif>
                            {{ $seccion['texto'] }}
                        </a>
                    </li>
                    @endif
                @endforeach
            </ul>

            <!-- Menú del usuario -->
            <ul class="navbar-nav">
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                        {{ Auth::user()->name }}
                    </a>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <li><span class="dropdown-item-text small text-body-secondary">{{ Auth::user()->email }}</span></li>
                        <li><a class="dropdown-item" href="{{ route('profile.edit') }}">Mi perfil</a></li>
                        <li><hr class="dropdown-divider"></li>
                        <li>
                            {{-- Cerrar sesión modifica el estado (POST): botón de envío, funciona sin JavaScript --}}
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit" class="dropdown-item">Cerrar sesión</button>
                            </form>
                        </li>
                    </ul>
                </li>
            </ul>
        </div>
    </div>
</nav>

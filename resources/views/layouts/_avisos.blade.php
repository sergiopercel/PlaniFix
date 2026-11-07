{{-- Mensajes tras una acción (redirect()->with('success'|'error', ...)). Se muestran en todas las páginas desde el layout. --}}
@foreach (['success' => 'success', 'error' => 'danger'] as $clave => $color)
    @if (session($clave))
    <div class="alert alert-{{ $color }} alert-dismissible fade show" role="alert">
        {{ session($clave) }}
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
    </div>
    @endif
@endforeach

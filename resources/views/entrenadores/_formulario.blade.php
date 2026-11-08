{{-- Campos comunes a alta y edición. Variables: $entrenador (null en el alta), $carpetas (null si kDrive no responde), $avisoKdrive --}}
@php
    $carpetaActual = $entrenador?->kdrive_folder_id ?? '';
@endphp

<div class="mb-3">
    <label for="name" class="form-label">Nombre</label>
    <input type="text" name="name" id="name" value="{{ old('name', $entrenador?->name) }}" class="form-control @error('name') is-invalid @enderror" required autofocus>
    @error('name')
        <div class="invalid-feedback">{{ $message }}</div>
    @enderror
</div>

<div class="mb-3">
    <label for="email" class="form-label">Email (con él inicia sesión)</label>
    <input type="email" name="email" id="email" value="{{ old('email', $entrenador?->email) }}" class="form-control @error('email') is-invalid @enderror" required>
    @error('email')
        <div class="invalid-feedback">{{ $message }}</div>
    @enderror
</div>

<div class="mb-3">
    <label for="password" class="form-label">
        {{ $entrenador ? 'Nueva contraseña (déjala vacía para no cambiarla)' : 'Contraseña inicial' }}
    </label>
    <input type="password" name="password" id="password" class="form-control @error('password') is-invalid @enderror" autocomplete="new-password" @required(! $entrenador)>
    @error('password')
        <div class="invalid-feedback">{{ $message }}</div>
    @enderror
    <div class="form-text">Mínimo 8 caracteres. El entrenador podrá cambiarla desde su perfil.</div>
</div>

<div class="mb-3">
    <label for="password_confirmation" class="form-label">Repite la contraseña</label>
    <input type="password" name="password_confirmation" id="password_confirmation" class="form-control" autocomplete="new-password" @required(! $entrenador)>
</div>

<div class="mb-4">
    <label for="kdrive_folder_id" class="form-label">Carpeta de sesiones en kDrive</label>

    @if ($carpetas === null)
        {{-- Sin lista de carpetas no se envía el campo: al editar se conserva la carpeta actual --}}
        <div class="alert alert-warning small mb-0">
            No se ha podido cargar la lista de carpetas: {{ $avisoKdrive }}
            {{ $carpetaActual ? 'Se mantendrá la carpeta actual.' : 'Puedes guardar sin carpeta y vincularla más tarde.' }}
        </div>
    @else
        <select name="kdrive_folder_id" id="kdrive_folder_id" data-inicial="{{ $carpetaActual }}" class="form-select @error('kdrive_folder_id') is-invalid @enderror">
            <option value="">— Sin carpeta —</option>
            @foreach ($carpetas as $carpeta)
                <option value="{{ $carpeta['id'] }}" @selected((string) old('kdrive_folder_id', $carpetaActual) === (string) $carpeta['id'])>
                    {{ $carpeta['nombre'] }}
                </option>
            @endforeach
        </select>
        <div class="form-text">Solo aparecen las carpetas que no están vinculadas a otro entrenador. Al guardar se le asignarán los alumnos que contiene.</div>
    @endif

    {{-- d-block: si kDrive no respondió no hay <select> al que acompañar, y el error debe verse igual --}}
    @error('kdrive_folder_id')
        <div class="invalid-feedback d-block">{{ $message }}</div>
    @enderror
</div>

<div class="d-flex justify-content-end align-items-center gap-2">
    <a href="{{ route('entrenadores.index') }}" class="btn btn-outline-secondary">Cancelar</a>
    <button type="submit" class="btn btn-primary">Guardar entrenador</button>
</div>

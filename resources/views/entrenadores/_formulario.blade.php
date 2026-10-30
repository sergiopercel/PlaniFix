{{-- Campos comunes a alta y edición. Variables: $entrenador (null en el alta), $carpetas (null si kDrive no responde), $avisoKdrive --}}
@php
    $carpetaActual = $entrenador?->kdrive_folder_id ?? '';
@endphp

<!-- Nombre -->
<div class="mb-4">
    <label for="name" class="block font-medium text-sm text-gray-700">Nombre</label>
    <input type="text" name="name" id="name" class="border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm mt-1 block w-full" value="{{ old('name', $entrenador?->name) }}" required autofocus>
    @error('name')
        <p class="text-red-500 text-xs mt-1">{{ $message }}</p>
    @enderror
</div>

<!-- Email -->
<div class="mb-4">
    <label for="email" class="block font-medium text-sm text-gray-700">Email (con él inicia sesión)</label>
    <input type="email" name="email" id="email" class="border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm mt-1 block w-full" value="{{ old('email', $entrenador?->email) }}" required>
    @error('email')
        <p class="text-red-500 text-xs mt-1">{{ $message }}</p>
    @enderror
</div>

<!-- Contraseña -->
<div class="mb-4">
    <label for="password" class="block font-medium text-sm text-gray-700">
        {{ $entrenador ? 'Nueva contraseña (déjala vacía para no cambiarla)' : 'Contraseña inicial' }}
    </label>
    <input type="password" name="password" id="password" class="border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm mt-1 block w-full" autocomplete="new-password" @required(! $entrenador)>
    <p class="text-gray-500 text-xs mt-1">Mínimo 8 caracteres. El entrenador podrá cambiarla desde su perfil.</p>
    @error('password')
        <p class="text-red-500 text-xs mt-1">{{ $message }}</p>
    @enderror
</div>

<div class="mb-4">
    <label for="password_confirmation" class="block font-medium text-sm text-gray-700">Repite la contraseña</label>
    <input type="password" name="password_confirmation" id="password_confirmation" class="border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm mt-1 block w-full" autocomplete="new-password" @required(! $entrenador)>
</div>

<!-- Carpeta de kDrive -->
<div class="mb-4">
    <label for="kdrive_folder_id" class="block font-medium text-sm text-gray-700">Carpeta de sesiones en kDrive</label>

    @if ($carpetas === null)
        {{-- Sin lista de carpetas no se envía el campo: al editar se conserva la carpeta actual --}}
        <div class="mt-1 bg-yellow-100 border border-yellow-400 text-yellow-800 px-4 py-3 rounded text-sm">
            No se ha podido cargar la lista de carpetas: {{ $avisoKdrive }}
            {{ $carpetaActual ? 'Se mantendrá la carpeta actual.' : 'Puedes guardar sin carpeta y vincularla más tarde.' }}
        </div>
    @else
        <select name="kdrive_folder_id" id="kdrive_folder_id" data-inicial="{{ $carpetaActual }}" class="border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm mt-1 block w-full">
            <option value="">— Sin carpeta —</option>
            @foreach ($carpetas as $carpeta)
                <option value="{{ $carpeta['id'] }}" @selected((string) old('kdrive_folder_id', $carpetaActual) === (string) $carpeta['id'])>
                    {{ $carpeta['nombre'] }}
                </option>
            @endforeach
        </select>
        <p class="text-gray-500 text-xs mt-1">Solo aparecen las carpetas que no están vinculadas a otro entrenador. Al guardar se le asignarán los alumnos que contiene.</p>
    @endif

    @error('kdrive_folder_id')
        <p class="text-red-500 text-xs mt-1">{{ $message }}</p>
    @enderror
</div>

<!-- Botones -->
<div class="flex items-center justify-end mt-4 gap-4">
    <a href="{{ route('entrenadores.index') }}" class="text-sm text-gray-600 hover:text-gray-900">Cancelar</a>
    <button type="submit" class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 disabled:opacity-60 text-white font-semibold text-sm rounded-md shadow-sm transition-colors duration-150">
        Guardar Entrenador
    </button>
</div>

<x-guest-layout>
    <h1 class="h5 text-center mb-3">Confirma tu contraseña</h1>

    <p class="text-body-secondary small">
        Vas a hacer una acción delicada. Por seguridad, escribe tu contraseña para continuar.
    </p>

    <form method="POST" action="{{ route('password.confirm') }}">
        @csrf

        <div class="mb-4">
            <label for="password" class="form-label">Contraseña</label>
            <input id="password" type="password" name="password" class="form-control @error('password') is-invalid @enderror" required autofocus autocomplete="current-password">
            @error('password')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <button type="submit" class="btn btn-primary w-100">Confirmar</button>
    </form>
</x-guest-layout>

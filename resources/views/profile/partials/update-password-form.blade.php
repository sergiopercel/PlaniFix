<section>
    <h2 class="h5 card-title">Cambiar la contraseña</h2>
    <p class="text-body-secondary small">Usa una contraseña larga que no utilices en otros sitios.</p>

    {{-- Los errores van en la bolsa "updatePassword" (validateWithBag): así no se mezclan con los del formulario de datos --}}
    <form method="POST" action="{{ route('password.update') }}">
        @csrf
        @method('PUT')

        <div class="mb-3">
            <label for="update_password_current_password" class="form-label">Contraseña actual</label>
            <input id="update_password_current_password" type="password" name="current_password" class="form-control @error('current_password', 'updatePassword') is-invalid @enderror" autocomplete="current-password">
            @error('current_password', 'updatePassword')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <div class="mb-3">
            <label for="update_password_password" class="form-label">Contraseña nueva</label>
            <input id="update_password_password" type="password" name="password" class="form-control @error('password', 'updatePassword') is-invalid @enderror" autocomplete="new-password">
            @error('password', 'updatePassword')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <div class="mb-4">
            <label for="update_password_password_confirmation" class="form-label">Repite la contraseña nueva</label>
            <input id="update_password_password_confirmation" type="password" name="password_confirmation" class="form-control" autocomplete="new-password">
        </div>

        <button type="submit" class="btn btn-primary">Cambiar contraseña</button>
    </form>
</section>

<x-app-layout>
    <x-slot name="header">
        <h1 class="h4 mb-0">Mi perfil</h1>
    </x-slot>

    {{-- Sin "borrar mi cuenta": las bajas de entrenadores las da el coordinador desde Entrenadores --}}
    <div class="row g-4">
        <div class="col-lg-6">
            <div class="card shadow-sm h-100">
                <div class="card-body">
                    @include('profile.partials.update-profile-information-form')
                </div>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="card shadow-sm h-100">
                <div class="card-body">
                    @include('profile.partials.update-password-form')
                </div>
            </div>
        </div>
    </div>
</x-app-layout>

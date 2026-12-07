<x-layouts.app title="Acceso institucional | FEI Sustentabilidad">
    <section class="mx-auto flex max-w-lg flex-col gap-6" aria-labelledby="titulo-acceso-institucional">
        <div class="flex flex-col gap-3">
            <h1 id="titulo-acceso-institucional" class="text-2xl font-bold text-ink">Acceso institucional</h1>
            <p class="text-sm text-muted">Inicia sesión con tu correo y contraseña de la Universidad Veracruzana. Tu cuenta debe estar registrada previamente en el sistema.</p>
        </div>

        <form method="POST" action="{{ route('acceso-institucional.iniciar') }}" class="flex flex-col gap-5 rounded-lg border border-line bg-white p-6">
            @csrf
            <div class="flex flex-col gap-2">
                <label for="correoInstitucional" class="text-sm font-semibold text-ink">Correo institucional</label>
                <input id="correoInstitucional" name="correoInstitucional" type="email" value="{{ is_string(old('correoInstitucional')) ? old('correoInstitucional') : '' }}"
                       autocomplete="username" required maxlength="255"
                       @error('correoInstitucional') aria-invalid="true" aria-describedby="error-correo" @enderror
                       class="w-full rounded-lg border border-line px-3 py-2 text-ink focus:border-uv-blue focus:outline-2 focus:outline-uv-blue">
                @error('correoInstitucional')
                    <p id="error-correo" role="alert" class="text-sm text-red-800">{{ $message }}</p>
                @enderror
            </div>

            <div class="flex flex-col gap-2">
                <label for="password" class="text-sm font-semibold text-ink">Contraseña institucional</label>
                <input id="password" name="password" type="password" autocomplete="current-password" required maxlength="1024"
                       @error('password') aria-invalid="true" aria-describedby="error-password" @enderror
                       class="w-full rounded-lg border border-line px-3 py-2 text-ink focus:border-uv-blue focus:outline-2 focus:outline-uv-blue">
                @error('password')
                    <p id="error-password" role="alert" class="text-sm text-red-800">{{ $message }}</p>
                @enderror
            </div>

            <button type="submit" class="rounded-lg bg-uv-blue px-4 py-2 text-sm font-semibold text-white hover:bg-uv-blue/90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-uv-blue">
                Iniciar sesión
            </button>
        </form>

        <a href="{{ route('acciones.consultar') }}" class="self-start text-sm font-semibold text-uv-blue underline underline-offset-4 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-uv-blue">
            Volver al catálogo público
        </a>
    </section>
</x-layouts.app>

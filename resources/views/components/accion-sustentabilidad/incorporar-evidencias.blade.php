@props(['accion'])

<section {{ $attributes->merge(['class' => 'flex flex-col gap-6 rounded-2xl border border-line bg-white p-6 shadow-sm sm:p-8']) }} aria-labelledby="incorporar-evidencias-titulo">
    <div class="flex flex-col gap-2">
        <h2 id="incorporar-evidencias-titulo" class="text-lg font-bold text-ink">Incorporar evidencias y finalizar acción</h2>
        <p id="incorporar-evidencias-ayuda" class="text-sm leading-relaxed text-muted">Adjunta las evidencias de la actividad realizada. Al guardar, la acción pasará de Aprobada a Finalizada (Realizada) y conservará sus evidencias anteriores.</p>
    </div>

    <form method="POST" action="{{ route('acciones.incorporar-evidencias', $accion) }}" enctype="multipart/form-data" class="flex flex-col gap-6" aria-describedby="incorporar-evidencias-ayuda">
        @csrf

        <div class="flex flex-col gap-2">
            <label for="cierre-numeroParticipantes" class="text-sm font-semibold text-ink">Total de asistentes <span class="font-normal text-muted">(opcional)</span></label>
            <input type="number" id="cierre-numeroParticipantes" name="numeroParticipantes" min="0" max="4294967295" step="1" value="{{ is_scalar(old('numeroParticipantes')) ? old('numeroParticipantes') : '' }}" aria-describedby="cierre-numeroParticipantes-ayuda{{ $errors->has('numeroParticipantes') ? ' cierre-numeroParticipantes-error' : '' }}" aria-invalid="{{ $errors->has('numeroParticipantes') ? 'true' : 'false' }}" class="w-full rounded-lg border border-line bg-white px-3 py-2 text-sm text-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-uv-blue">
            <p id="cierre-numeroParticipantes-ayuda" class="text-xs leading-relaxed text-muted">Captura el total de personas que asistieron a la actividad. No establece un cupo ni aumenta con las inscripciones en línea. Si lo dejas vacío, se conserva el total registrado{{ $accion->numeroParticipantes !== null ? ' ('.$accion->numeroParticipantes.')' : '' }}.</p>
            @error('numeroParticipantes')
                <p id="cierre-numeroParticipantes-error" class="text-sm text-red-700">{{ $message }}</p>
            @enderror
        </div>

        <x-accion-sustentabilidad.campos-evidencias id="cierre-evidencias" :required="true" />

        <button type="submit" class="inline-flex self-start rounded-lg bg-uv-green px-5 py-3 text-sm font-semibold text-white hover:bg-uv-green/90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-uv-blue">Guardar evidencias y finalizar</button>
    </form>
</section>

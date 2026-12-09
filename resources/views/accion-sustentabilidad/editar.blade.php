<x-layouts.app :title="'Editar propuesta | ' . $accion->folio . ' | FEI Sustentabilidad'">
    @php
        $enCorrecciones = $accion->estadoAccion->nombre === \App\Enums\EstadoAccionEnum::CorreccionesSolicitadas;
    @endphp

    <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
        <a href="{{ route('acciones.mis-propuestas.detalle', $accion) }}" class="inline-flex self-start rounded text-sm font-semibold text-uv-blue hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-uv-blue">
            ← Volver a mi propuesta
        </a>

        <div class="flex flex-col gap-2">
            <p class="text-xs font-semibold uppercase tracking-wider text-uv-blue">{{ $accion->folio }}</p>
            <h1 class="text-2xl font-bold tracking-tight text-ink sm:text-3xl">{{ $enCorrecciones ? 'Corregir y reenviar' : 'Editar propuesta' }}</h1>
            <p class="text-sm text-muted">
                {{ $enCorrecciones ? 'Atiende las observaciones y guarda los cambios para enviar nuevamente tu propuesta a revisión.' : 'Actualiza la información de tu propuesta mientras está pendiente de revisión.' }}
            </p>
        </div>

        @if ($ultimaEvaluacion && filled($ultimaEvaluacion->motivo))
            <section class="flex flex-col gap-3 rounded-xl border border-line bg-uv-blue-soft p-6" aria-labelledby="observaciones-titulo">
                <h2 id="observaciones-titulo" class="text-lg font-bold text-uv-blue">Observaciones de la última evaluación</h2>
                <p class="text-xs font-semibold text-muted">
                    {{ $ultimaEvaluacion->estadoAccion?->nombre?->etiqueta() }} · {{ $ultimaEvaluacion->fechaCambio?->format('d/m/Y H:i') }}
                </p>
                <p class="whitespace-pre-line text-sm leading-relaxed text-ink">{{ $ultimaEvaluacion->motivo }}</p>
            </section>
        @endif

        <form method="POST" action="{{ route('acciones.actualizar', $accion) }}" enctype="multipart/form-data" class="flex flex-col gap-6 rounded-xl border border-line bg-white p-6 shadow-sm sm:p-8">
            @csrf
            @method('PUT')

            @if ($errors->any())
                <div role="alert" class="rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-700">
                    <p class="font-semibold">Revisa los campos indicados:</p>
                    <ul class="mt-2 list-inside list-disc">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div>
                <label for="nombre" class="mb-1.5 block text-sm font-semibold text-gray-700">Nombre de la propuesta (obligatorio)</label>
                <input type="text" id="nombre" name="nombre" value="{{ old('nombre', $accion->nombre) }}" required maxlength="200"
                       @error('nombre') aria-invalid="true" aria-describedby="nombre-error" @enderror
                       class="w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2.5 text-sm text-gray-900 shadow-xs focus:border-uv-green focus:outline-none focus:ring-2 focus:ring-[#28AD56]/25">
                @error('nombre')
                    <p id="nombre-error" class="mt-1.5 text-xs font-medium text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="descripcion" class="mb-1.5 block text-sm font-semibold text-gray-700">Descripción (obligatorio)</label>
                <textarea id="descripcion" name="descripcion" rows="4" required maxlength="1200"
                          @error('descripcion') aria-invalid="true" aria-describedby="descripcion-error" @enderror
                          class="w-full resize-y rounded-lg border border-gray-300 bg-white px-3.5 py-2.5 text-sm leading-relaxed text-gray-900 shadow-xs focus:border-uv-green focus:outline-none focus:ring-2 focus:ring-[#28AD56]/25">{{ old('descripcion', $accion->descripcion) }}</textarea>
                @error('descripcion')
                    <p id="descripcion-error" class="mt-1.5 text-xs font-medium text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <div class="grid gap-6 sm:grid-cols-2">
                <div>
                    <label for="idEjeTrabajo" class="mb-1.5 block text-sm font-semibold text-gray-700">Eje de trabajo (obligatorio)</label>
                    <select id="idEjeTrabajo" name="idEjeTrabajo" required
                            @error('idEjeTrabajo') aria-invalid="true" aria-describedby="eje-error" @enderror
                            class="w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2.5 text-sm text-gray-900 shadow-xs focus:border-uv-green focus:outline-none focus:ring-2 focus:ring-[#28AD56]/25">
                        @foreach ($ejesTrabajo as $eje)
                            <option value="{{ $eje->getKey() }}" @selected((string) old('idEjeTrabajo', $accion->idEjeTrabajo) === (string) $eje->getKey())>{{ $eje->nombre }}</option>
                        @endforeach
                    </select>
                    @error('idEjeTrabajo')
                        <p id="eje-error" class="mt-1.5 text-xs font-medium text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="modalidad" class="mb-1.5 block text-sm font-semibold text-gray-700">Modalidad (obligatorio)</label>
                    <select id="modalidad" name="modalidad" required
                            @error('modalidad') aria-invalid="true" aria-describedby="modalidad-error" @enderror
                            class="w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2.5 text-sm text-gray-900 shadow-xs focus:border-uv-green focus:outline-none focus:ring-2 focus:ring-[#28AD56]/25">
                        @foreach (['Presencial', 'Virtual', 'Híbrida'] as $modalidad)
                            <option value="{{ $modalidad }}" @selected(old('modalidad', $accion->modalidad) === $modalidad)>{{ $modalidad }}</option>
                        @endforeach
                    </select>
                    @error('modalidad')
                        <p id="modalidad-error" class="mt-1.5 text-xs font-medium text-red-600">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <div>
                <label for="formaTrabajo" class="mb-1.5 block text-sm font-semibold text-gray-700">Forma de trabajo (obligatorio)</label>
                <select id="formaTrabajo" name="formaTrabajo" required
                        @error('formaTrabajo') aria-invalid="true" aria-describedby="formaTrabajo-error" @enderror
                        class="w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2.5 text-sm text-gray-900 shadow-xs focus:border-uv-green focus:outline-none focus:ring-2 focus:ring-[#28AD56]/25">
                    @foreach (\App\Enums\FormaTrabajoEnum::cases() as $formaTrabajo)
                        <option value="{{ $formaTrabajo->value }}" @selected(old('formaTrabajo', $accion->formaTrabajo?->value) === $formaTrabajo->value)>{{ $formaTrabajo->value }}</option>
                    @endforeach
                </select>
                @error('formaTrabajo')
                    <p id="formaTrabajo-error" class="mt-1.5 text-xs font-medium text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <div class="grid gap-6 sm:grid-cols-2">
                <div>
                    <label for="fechaInicio" class="mb-1.5 block text-sm font-semibold text-gray-700">Fecha de inicio (obligatorio)</label>
                    <input type="date" id="fechaInicio" name="fechaInicio" value="{{ old('fechaInicio', $accion->fechaInicio?->format('Y-m-d')) }}" required
                           @if ($fechaMinima) min="{{ $fechaMinima }}" @endif
                           aria-describedby="fechaInicio-ayuda @error('fechaInicio') fechaInicio-error @enderror"
                           @error('fechaInicio') aria-invalid="true" @enderror
                           class="w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2.5 text-sm text-gray-900 shadow-xs focus:border-uv-green focus:outline-none focus:ring-2 focus:ring-[#28AD56]/25">
                    <p id="fechaInicio-ayuda" class="mt-1.5 text-xs text-muted">{{ $fechaMinima ? 'Selecciona hoy o una fecha posterior.' : 'Puedes registrar acciones con fechas pasadas.' }}</p>
                    @error('fechaInicio')
                        <p id="fechaInicio-error" class="mt-1.5 text-xs font-medium text-red-600">{{ $message }}</p>
                    @enderror
                </div>
                <div>
                    <label for="fechaTermino" class="mb-1.5 block text-sm font-semibold text-gray-700">Fecha de término (obligatorio)</label>
                    <input type="date" id="fechaTermino" name="fechaTermino" value="{{ old('fechaTermino', $accion->fechaTermino?->format('Y-m-d')) }}" required
                           min="{{ max($fechaMinima ?? '', old('fechaInicio', $accion->fechaInicio?->format('Y-m-d') ?? '')) }}"
                           aria-describedby="fechaTermino-ayuda @error('fechaTermino') fechaTermino-error @enderror"
                           @error('fechaTermino') aria-invalid="true" @enderror
                           class="w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2.5 text-sm text-gray-900 shadow-xs focus:border-uv-green focus:outline-none focus:ring-2 focus:ring-[#28AD56]/25">
                    <p id="fechaTermino-ayuda" class="mt-1.5 text-xs text-muted">Debe ser igual o posterior a la fecha de inicio.</p>
                    @error('fechaTermino')
                        <p id="fechaTermino-error" class="mt-1.5 text-xs font-medium text-red-600">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <div>
                <label for="requerimientos" class="mb-1.5 block text-sm font-semibold text-gray-700">Requerimientos (opcional)</label>
                <textarea id="requerimientos" name="requerimientos" rows="2" maxlength="600"
                          @error('requerimientos') aria-invalid="true" aria-describedby="requerimientos-error" @enderror
                          class="w-full resize-y rounded-lg border border-gray-300 bg-white px-3.5 py-2.5 text-sm leading-relaxed text-gray-900 shadow-xs focus:border-uv-green focus:outline-none focus:ring-2 focus:ring-[#28AD56]/25">{{ old('requerimientos', $accion->requerimientos) }}</textarea>
                @error('requerimientos')
                    <p id="requerimientos-error" class="mt-1.5 text-xs font-medium text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <section class="flex flex-col gap-3" aria-labelledby="evidencias-titulo">
                <h2 id="evidencias-titulo" class="text-lg font-bold text-ink">Evidencias</h2>
                @if ($accion->evidencias->isNotEmpty())
                    <ul class="flex flex-col gap-2 text-sm">
                        @foreach ($accion->evidencias as $evidencia)
                            <li>
                                <a href="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($evidencia->ubicacionArchivo) }}" class="rounded font-semibold text-uv-blue hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-uv-blue">{{ $evidencia->nombreArchivo }}</a>
                            </li>
                        @endforeach
                    </ul>
                @endif
                <p id="evidencias-ayuda" class="text-sm text-muted">Las evidencias ya cargadas se conservan. Puedes adjuntar nuevos archivos PDF, JPG o PNG de hasta 5 MB cada uno.</p>
                <label for="evidencias" class="text-sm font-semibold text-gray-700">Nuevas evidencias (opcional)</label>
                <input type="file" id="evidencias" name="evidencias[]" multiple accept=".pdf,.jpg,.jpeg,.png" aria-describedby="evidencias-ayuda"
                       class="w-full rounded-lg border border-gray-300 bg-white px-3.5 py-2.5 text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-[#28AD56]/25">
                @error('evidencias')
                    <p class="text-xs font-medium text-red-600">{{ $message }}</p>
                @enderror
                @error('evidencias.*')
                    <p class="text-xs font-medium text-red-600">{{ $message }}</p>
                @enderror
            </section>

            <div class="flex flex-col-reverse gap-3 border-t border-line pt-6 sm:flex-row sm:justify-between">
                <a href="{{ route('acciones.mis-propuestas.detalle', $accion) }}" class="inline-flex items-center justify-center rounded-lg border border-gray-300 bg-white px-5 py-2.5 text-sm font-semibold text-gray-700 hover:bg-gray-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-uv-blue">Cancelar</a>
                <button type="submit" class="inline-flex items-center justify-center rounded-lg bg-uv-green px-5 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-[#229348] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-uv-green">{{ $enCorrecciones ? 'Corregir y reenviar' : 'Guardar cambios' }}</button>
            </div>
        </form>
    </div>
</x-layouts.app>

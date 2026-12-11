<x-layouts.app :title="$accion->nombre . ' | Evaluación de propuestas | FEI Sustentabilidad'">
    <div class="mx-auto flex max-w-5xl flex-col gap-6">
        <a href="{{ route('evaluacion.propuestas.index') }}" class="inline-flex self-start rounded text-sm font-semibold text-uv-blue hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-uv-blue">
            ← Volver a la bandeja de propuestas
        </a>

        @if ($errors->any())
            <div role="alert" class="flex flex-col gap-2 rounded-xl border border-red-300 bg-red-50 p-4 text-sm text-red-800">
                <p class="font-semibold">No se pudo guardar el dictamen.</p>
                <ul class="list-disc pl-5">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <article class="overflow-hidden rounded-2xl border border-line bg-white shadow-sm">
            <div class="flex flex-col gap-4 border-b-4 border-uv-green bg-uv-blue px-6 py-8 text-white sm:px-8 sm:py-10">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <p class="text-xs font-semibold uppercase tracking-wider">{{ $accion->folio }}</p>
                    <span class="rounded-full bg-white px-3 py-1 text-xs font-semibold text-uv-blue">{{ $accion->estadoAccion?->nombre?->etiqueta() ?? 'Sin estado' }}</span>
                </div>
                <h1 class="text-2xl font-bold leading-tight sm:text-3xl">{{ $accion->nombre }}</h1>
                <p class="text-sm text-white/90">{{ $accion->ejeTrabajo?->nombre ?? 'Sin eje asignado' }}</p>
            </div>

            <div class="grid gap-8 p-6 sm:p-8 lg:grid-cols-3">
                <div class="flex flex-col gap-8 lg:col-span-2">
                    <section class="flex flex-col gap-3" aria-labelledby="descripcion-titulo">
                        <h2 id="descripcion-titulo" class="text-lg font-bold text-ink">Descripción de la propuesta</h2>
                        <p class="whitespace-pre-line text-sm leading-relaxed text-muted">{{ $accion->descripcion ?: 'No hay una descripción disponible.' }}</p>
                    </section>

                    <section class="flex flex-col gap-3" aria-labelledby="solicitante-titulo">
                        <h2 id="solicitante-titulo" class="text-lg font-bold text-ink">Datos del solicitante</h2>
                        <dl class="grid gap-4 text-sm sm:grid-cols-2">
                            <div>
                                <dt class="text-xs font-semibold text-muted">Nombre completo</dt>
                                <dd class="mt-1 font-semibold">{{ $accion->solicitante?->nombreCompleto ?? 'No disponible' }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs font-semibold text-muted">Identificador institucional</dt>
                                <dd class="mt-1">{{ $accion->solicitante?->identificadorInstitucional ?? 'No disponible' }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs font-semibold text-muted">Correo institucional</dt>
                                <dd class="mt-1 wrap-break-word">{{ $accion->solicitante?->correoInstitucional ?? 'No disponible' }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs font-semibold text-muted">Teléfono de contacto</dt>
                                <dd class="mt-1">{{ $accion->solicitante?->telefonoContacto ?: 'No disponible' }}</dd>
                            </div>
                        </dl>
                    </section>

                    <section class="flex flex-col gap-3" aria-labelledby="requerimientos-titulo">
                        <h2 id="requerimientos-titulo" class="text-lg font-bold text-ink">Requerimientos</h2>
                        <p class="whitespace-pre-line text-sm leading-relaxed text-muted">{{ $accion->requerimientos ?: 'Sin requerimientos.' }}</p>
                    </section>

                    <section class="flex flex-col gap-3" aria-labelledby="evidencias-titulo">
                        <h2 id="evidencias-titulo" class="text-lg font-bold text-ink">Evidencias</h2>
                        @if ($accion->evidencias->isEmpty())
                            <p class="text-sm text-muted">Sin evidencias registradas.</p>
                        @else
                            <ul class="flex flex-col gap-3 text-sm">
                                @foreach ($accion->evidencias as $evidencia)
                                    <li>
                                        <a href="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($evidencia->ubicacionArchivo) }}" class="inline-flex rounded font-semibold text-uv-blue hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-uv-blue">
                                            {{ $evidencia->nombreArchivo }}
                                        </a>
                                        @if ($evidencia->descripcion !== null && $evidencia->descripcion !== '')
                                            <p class="mt-1 whitespace-pre-line leading-relaxed text-muted">{{ $evidencia->descripcion }}</p>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </section>
                </div>

                <section class="flex h-fit flex-col gap-5 rounded-xl bg-uv-blue-soft p-5" aria-labelledby="informacion-titulo">
                    <h2 id="informacion-titulo" class="text-base font-bold text-uv-blue">Información general</h2>
                    <dl class="grid gap-5 text-sm sm:grid-cols-2 lg:grid-cols-1">
                        <div>
                            <dt class="text-xs font-semibold text-muted">Solicitante</dt>
                            <dd class="mt-1 font-semibold">{{ $accion->solicitante?->nombreCompleto ?? 'No disponible' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-semibold text-muted">Modalidad</dt>
                            <dd class="mt-1 font-semibold">{{ $accion->modalidad ?? 'No especificada' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-semibold text-muted">Forma de trabajo</dt>
                            <dd class="mt-1 font-semibold">{{ $accion->formaTrabajo?->value ?? 'No especificada' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-semibold text-muted">Fecha de inicio</dt>
                            <dd class="mt-1 font-semibold">{{ $accion->fechaInicioFormateada ?? 'Por definir' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-semibold text-muted">Fecha de finalización</dt>
                            <dd class="mt-1 font-semibold">{{ $accion->fechaTerminoFormateada ?? 'Por definir' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-semibold text-muted">Fecha de registro</dt>
                            <dd class="mt-1 font-semibold">{{ $accion->fechaRegistroFormateada ?? 'No disponible' }}</dd>
                        </div>
                        @if ($accion->numeroParticipantes !== null)
                            <div>
                                <dt class="text-xs font-semibold text-muted">Total de asistentes</dt>
                                <dd class="mt-1 font-semibold">{{ $accion->numeroParticipantes }}</dd>
                            </div>
                        @endif
                        <div>
                            <dt class="text-xs font-semibold text-muted">Participantes inscritos</dt>
                            <dd class="mt-1 font-semibold">{{ $accion->participaciones_count }}</dd>
                        </div>
                    </dl>
                </section>
            </div>
        </article>

        @if ($accion->estadoAccion?->nombre?->esEvaluable())
            <section class="flex flex-col gap-6 rounded-2xl border border-line bg-white p-6 shadow-sm sm:p-8" aria-labelledby="dictamen-titulo">
                <h2 id="dictamen-titulo" class="text-lg font-bold text-ink">Emitir dictamen</h2>
                <form method="POST" action="{{ route('evaluacion.propuestas.dictaminar', $accion) }}" class="flex flex-col gap-5">
                    @csrf

                    <div class="flex flex-col gap-2">
                        <label for="dictamen-estado" class="text-sm font-semibold text-ink">Dictamen (obligatorio)</label>
                        <select id="dictamen-estado" name="estado" required aria-invalid="{{ $errors->has('estado') ? 'true' : 'false' }}" @if ($errors->has('estado')) aria-describedby="dictamen-estado-error" @endif class="w-full rounded-lg border border-line bg-white px-3 py-2 text-sm text-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-uv-blue">
                            <option value="">Selecciona un dictamen</option>
                            @foreach ([
                                \App\Enums\EstadoAccionEnum::Aprobada->value => 'Aprobar',
                                \App\Enums\EstadoAccionEnum::CorreccionesSolicitadas->value => 'Solicitar correcciones',
                                \App\Enums\EstadoAccionEnum::Rechazada->value => 'Rechazar',
                            ] as $valor => $etiqueta)
                                <option value="{{ $valor }}" @selected(old('estado') === $valor)>{{ $etiqueta }}</option>
                            @endforeach
                        </select>
                        @error('estado')
                            <p id="dictamen-estado-error" class="text-sm text-red-700">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="flex flex-col gap-2">
                        <label for="dictamen-motivo" class="text-sm font-semibold text-ink">Comentario / motivo (obligatorio)</label>
                        <p id="dictamen-motivo-ayuda" class="text-sm text-muted">Explica el motivo de la aprobación, las correcciones solicitadas o el rechazo.</p>
                        <textarea id="dictamen-motivo" name="motivo" rows="5" required aria-invalid="{{ $errors->has('motivo') ? 'true' : 'false' }}" aria-describedby="dictamen-motivo-ayuda{{ $errors->has('motivo') ? ' dictamen-motivo-error' : '' }}" class="w-full rounded-lg border border-line bg-white px-3 py-2 text-sm text-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-uv-blue">{{ old('motivo') }}</textarea>
                        @error('motivo')
                            <p id="dictamen-motivo-error" class="text-sm text-red-700">{{ $message }}</p>
                        @enderror
                    </div>

                    <button type="submit" class="inline-flex self-start rounded-lg bg-uv-blue px-5 py-3 text-sm font-semibold text-white hover:bg-uv-blue/90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-uv-blue">Guardar dictamen</button>
                </form>
            </section>
        @elseif ($accion->estadoAccion?->nombre === \App\Enums\EstadoAccionEnum::CorreccionesSolicitadas)
            <section class="flex flex-col gap-3 rounded-2xl border border-line bg-uv-blue-soft p-6 sm:p-8" aria-labelledby="espera-correcciones-titulo">
                <h2 id="espera-correcciones-titulo" class="text-lg font-bold text-uv-blue">En espera de correcciones</h2>
                <p class="text-sm leading-relaxed text-muted">El solicitante debe corregir y reenviar la propuesta antes de que puedas emitir un nuevo dictamen.</p>
            </section>
        @endif

        <section class="flex flex-col gap-6 rounded-2xl border border-line bg-white p-6 shadow-sm sm:p-8" aria-labelledby="historial-titulo">
            <h2 id="historial-titulo" class="text-lg font-bold text-ink">Historial de estados</h2>
            @if ($accion->historialEstados->isEmpty())
                <p class="text-sm text-muted">No hay cambios de estado registrados.</p>
            @else
                <ol class="flex flex-col gap-6 border-l-2 border-uv-green pl-5">
                    @foreach ($accion->historialEstados as $historial)
                        <li class="flex flex-col gap-3">
                            <h3 class="text-sm font-bold text-uv-blue">
                                @if (! $loop->first)
                                    {{ $accion->historialEstados[$loop->index - 1]->estadoAccion?->nombre?->etiqueta() ?? 'Sin estado' }} →
                                @endif
                                {{ $historial->estadoAccion?->nombre?->etiqueta() ?? 'Sin estado' }}
                            </h3>
                            <dl class="grid gap-3 text-sm sm:grid-cols-2">
                                <div>
                                    <dt class="text-xs font-semibold text-muted">Fecha</dt>
                                    <dd class="mt-1">{{ $historial->fechaCambio?->format('d/m/Y H:i') ?? 'No disponible' }}</dd>
                                </div>
                                <div>
                                    <dt class="text-xs font-semibold text-muted">Responsable</dt>
                                    <dd class="mt-1">{{ $historial->usuarioResponsable?->nombreCompleto ?? 'No disponible' }}</dd>
                                </div>
                                <div class="sm:col-span-2">
                                    <dt class="text-xs font-semibold text-muted">Motivo / observaciones</dt>
                                    <dd class="mt-1 whitespace-pre-line leading-relaxed">{{ $historial->motivo ?: 'Sin observaciones.' }}</dd>
                                </div>
                            </dl>
                        </li>
                    @endforeach
                </ol>
            @endif
        </section>
    </div>
</x-layouts.app>

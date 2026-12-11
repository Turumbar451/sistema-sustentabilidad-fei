@props(['id' => 'evidencias', 'required' => false])

<div {{ $attributes->merge(['class' => 'flex flex-col gap-3']) }} data-campos-evidencias
     data-descripciones="{{ json_encode(old('descripcionesEvidencias', [])) }}"
     data-identidades="{{ json_encode(old('identidadesEvidencias', [])) }}"
     data-errores="{{ json_encode($errors->getMessages()) }}">
    <span class="block text-[13px] font-semibold text-gray-700">Evidencias <span class="ml-1 text-[11px] font-normal text-gray-400">{{ $required ? '(obligatorias)' : '(opcional)' }}</span></span>
    <label for="{{ $id }}" data-zona-archivos
           class="group flex cursor-pointer flex-col items-center justify-center gap-2 rounded-xl border-2 border-dashed border-gray-300 bg-gray-50/70 px-6 py-8 text-center transition hover:border-uv-green hover:bg-uv-green/5 focus-within:border-uv-green focus-within:bg-uv-green/5 focus-within:ring-2 focus-within:ring-[#28AD56]/25">
        <svg class="h-8 w-8 text-gray-400 transition group-hover:text-uv-green" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.4" aria-hidden="true">
            <path d="M12 16.5V9.75m0 0 3 3m-3-3-3 3M6.75 19.5a4.5 4.5 0 0 1-1.41-8.775 5.25 5.25 0 0 1 10.233-2.33 3 3 0 0 1 3.758 3.848A3.752 3.752 0 0 1 18 19.5H6.75Z" stroke-linecap="round" stroke-linejoin="round"/>
        </svg>
        <span class="text-sm font-medium text-gray-700">
            Arrastra tus archivos aquí o
            <span class="font-semibold text-[#1B7A40] underline underline-offset-2">selecciónalos</span>
        </span>
        <span class="text-[11px] text-gray-500">{{ $required ? 'Adjuntar evidencias de la actividad' : 'Adjuntar archivos opcionales de apoyo' }} (PDF, JPG, PNG) · Máx. 5 MB por archivo</span>
        <input id="{{ $id }}" name="evidencias[]" type="file" multiple accept=".pdf,.jpg,.jpeg,.png" @required($required)
               aria-label="{{ $required ? 'Seleccionar evidencias obligatorias' : 'Seleccionar evidencias opcionales' }}"
               aria-describedby="{{ $id }}-ayuda {{ $id }}-errores"
               @if ($errors->has('evidencias') || $errors->has('evidencias.*')) aria-invalid="true" @endif
               class="sr-only">
    </label>
    <p id="{{ $id }}-ayuda" class="text-xs leading-relaxed text-muted">Puedes escribir una descripción opcional para cada archivo seleccionado.</p>
    @if ($errors->any())
        <p class="text-xs font-semibold text-muted">Vuelve a seleccionar los archivos después de corregir los errores. Las descripciones se recuperan al elegir los mismos archivos.</p>
    @endif
    <div id="{{ $id }}-errores" class="flex flex-col gap-1 text-xs text-red-700" role="alert">
        @foreach ($errors->getMessages() as $campo => $mensajes)
            @if ($campo === 'evidencias' || str_starts_with($campo, 'evidencias.') || $campo === 'descripcionesEvidencias' || str_starts_with($campo, 'descripcionesEvidencias.'))
                @foreach ($mensajes as $mensaje)
                    <p>{{ $mensaje }}</p>
                @endforeach
            @endif
        @endforeach
    </div>
    <p class="text-xs font-semibold text-muted" aria-live="polite" data-resumen-archivos></p>
    <div class="flex flex-col gap-4" data-descripciones-archivos></div>
    <template data-plantilla-descripcion>
        <div class="flex flex-col gap-2 rounded-lg border border-line bg-white p-4">
            <p class="wrap-anywhere text-sm font-semibold text-ink" data-nombre-archivo></p>
            <label class="text-xs font-semibold text-muted">Descripción de la evidencia (opcional)</label>
            <textarea rows="2" maxlength="1200" class="w-full rounded-lg border border-line bg-white px-3 py-2 text-sm text-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-uv-blue"></textarea>
            <input type="hidden" data-identidad-archivo>
        </div>
    </template>
</div>

@once
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            document.querySelectorAll('[data-campos-evidencias]').forEach(contenedor => {
                const input = contenedor.querySelector('input[type="file"]');
                const lista = contenedor.querySelector('[data-descripciones-archivos]');
                const resumen = contenedor.querySelector('[data-resumen-archivos]');
                const plantilla = contenedor.querySelector('[data-plantilla-descripcion]');
                const zona = contenedor.querySelector('[data-zona-archivos]');
                const descripciones = new Map();
                const erroresPorArchivo = new Map();
                const anteriores = JSON.parse(contenedor.dataset.descripciones) ?? {};
                const identidades = JSON.parse(contenedor.dataset.identidades) ?? {};
                const errores = JSON.parse(contenedor.dataset.errores) ?? {};

                // Las descripciones pertenecen al archivo, incluso si cambia su índice.
                Object.entries(identidades).forEach(([indice, identidad]) => {
                    if (typeof identidad === 'string') {
                        if (typeof anteriores[indice] === 'string') {
                            descripciones.set(identidad, anteriores[indice]);
                        }
                        erroresPorArchivo.set(identidad, [
                            ...(errores[`evidencias.${indice}`] ?? []),
                            ...(errores[`descripcionesEvidencias.${indice}`] ?? []),
                        ]);
                    }
                });

                const pintar = () => {
                    lista.replaceChildren();
                    const archivos = Array.from(input.files);
                    resumen.textContent = archivos.length === 0
                        ? ''
                        : archivos.length === 1
                            ? `1 archivo seleccionado: ${archivos[0].name}`
                            : `${archivos.length} archivos seleccionados`;

                    archivos.forEach((archivo, indice) => {
                        const identidad = JSON.stringify([archivo.name, archivo.size, archivo.lastModified]);
                        const fila = plantilla.content.cloneNode(true);
                        const etiqueta = fila.querySelector('label');
                        const descripcion = fila.querySelector('textarea');
                        const metadato = fila.querySelector('[data-identidad-archivo]');
                        const idDescripcion = `${input.id}-descripcion-${indice}`;

                        fila.querySelector('[data-nombre-archivo]').textContent = archivo.name;
                        etiqueta.htmlFor = idDescripcion;
                        descripcion.id = idDescripcion;
                        descripcion.name = `descripcionesEvidencias[${indice}]`;
                        descripcion.value = descripciones.get(identidad) ?? '';
                        descripcion.addEventListener('input', () => descripciones.set(identidad, descripcion.value));
                        metadato.name = `identidadesEvidencias[${indice}]`;
                        metadato.value = identidad;
                        const mensajes = erroresPorArchivo.get(identidad) ?? [];
                        if (mensajes.length) {
                            const error = document.createElement('p');
                            error.id = `${idDescripcion}-error`;
                            error.className = 'text-xs text-red-700';
                            error.textContent = mensajes.join(' ');
                            descripcion.setAttribute('aria-describedby', error.id);
                            fila.querySelector('div').append(error);
                        }
                        lista.append(fila);
                    });
                };

                input.addEventListener('change', pintar);
                ['dragenter', 'dragover'].forEach(evento => zona.addEventListener(evento, e => {
                    e.preventDefault();
                    zona.classList.add('border-[#28AD56]', 'bg-[#28AD56]/5');
                }));
                ['dragleave', 'drop'].forEach(evento => zona.addEventListener(evento, e => {
                    e.preventDefault();
                    zona.classList.remove('border-[#28AD56]', 'bg-[#28AD56]/5');
                }));
                zona.addEventListener('drop', e => {
                    e.preventDefault();
                    if (e.dataTransfer?.files?.length) {
                        input.files = e.dataTransfer.files;
                        pintar();
                    }
                });
                pintar();
            });
        });
    </script>
@endonce

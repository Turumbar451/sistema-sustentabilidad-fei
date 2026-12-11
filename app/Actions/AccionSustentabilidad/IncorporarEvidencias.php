<?php

declare(strict_types=1);

namespace App\Actions\AccionSustentabilidad;

use App\Enums\EstadoAccionEnum;
use App\Enums\RolSistemaEnum;
use App\Models\AccionSustentabilidad;
use App\Models\EstadoAccion;
use App\Models\UsuarioInstitucional;
use App\Support\AccionSustentabilidad\TransicionEstadoAccion;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use RuntimeException;
use Throwable;

class IncorporarEvidencias
{
    /**
     * @param  array<int, UploadedFile>  $archivos
     * @param  array{
     *     numeroParticipantes?: int|string|null,
     *     descripcionesEvidencias?: array<int, string|null>|null
     * }  $datos
     */
    public function ejecutar(
        AccionSustentabilidad $accionSustentabilidad,
        array $archivos,
        UsuarioInstitucional $responsable,
        array $datos = [],
    ): AccionSustentabilidad {
        if (! $responsable->tieneRol(RolSistemaEnum::CoordinadoraSustentabilidad)) {
            throw new AuthorizationException('Solo la coordinadora de sustentabilidad puede incorporar evidencias y finalizar acciones.');
        }

        $datos = Validator::make([...$datos, 'evidencias' => $archivos], [
            'numeroParticipantes' => ['nullable', 'integer', 'min:0', 'max:4294967295'],
            'evidencias' => ['required', 'array', 'min:1'],
            'evidencias.*' => ['required', 'file', 'mimes:pdf,jpg,png', 'max:5120'],
            'descripcionesEvidencias' => ['nullable', 'array'],
            'descripcionesEvidencias.*' => ['nullable', 'string', 'max:1200'],
        ], [
            'numeroParticipantes.integer' => 'El número de participantes debe ser un entero.',
            'numeroParticipantes.min' => 'El número de participantes debe ser mayor o igual a cero.',
            'numeroParticipantes.max' => 'El número de participantes no puede superar los 4294967295 asistentes.',
            'evidencias.required' => 'Adjunta al menos una evidencia para finalizar la acción.',
            'evidencias.min' => 'Adjunta al menos una evidencia para finalizar la acción.',
            'evidencias.*.required' => 'Selecciona un archivo de evidencia válido.',
            'evidencias.*.file' => 'Cada evidencia debe ser un archivo válido.',
            'evidencias.*.mimes' => 'Las evidencias solo pueden ser archivos PDF, JPG o PNG.',
            'evidencias.*.max' => 'Cada evidencia puede pesar como máximo 5 MB.',
            'descripcionesEvidencias.array' => 'Las descripciones de evidencias deben enviarse como una lista.',
            'descripcionesEvidencias.*.string' => 'La descripción de cada evidencia debe ser un texto.',
            'descripcionesEvidencias.*.max' => 'La descripción de cada evidencia no puede superar los 1200 caracteres.',
        ])->validate();

        $rutasGuardadas = [];

        try {
            return DB::transaction(function () use ($accionSustentabilidad, $archivos, $responsable, $datos, &$rutasGuardadas): AccionSustentabilidad {
                // Volver a consultar evita cerrar dos veces una acción con un modelo desactualizado.
                $accion = AccionSustentabilidad::query()->lockForUpdate()->findOrFail($accionSustentabilidad->getKey());

                TransicionEstadoAccion::validar(
                    $accion->estadoAccion->nombre,
                    EstadoAccionEnum::Finalizada,
                    RolSistemaEnum::CoordinadoraSustentabilidad,
                );

                $fechaCarga = now();

                foreach ($archivos as $indice => $archivo) {
                    $ruta = $archivo->store('evidencias/'.$accion->getKey(), 'public');

                    if ($ruta === false) {
                        throw new RuntimeException('No fue posible guardar una de las evidencias.');
                    }

                    $rutasGuardadas[] = $ruta;

                    $accion->evidencias()->create([
                        'nombreArchivo' => mb_substr($archivo->getClientOriginalName(), 0, 255),
                        'ubicacionArchivo' => $ruta,
                        'tipoArchivo' => $archivo->getMimeType(),
                        'descripcion' => $datos['descripcionesEvidencias'][$indice] ?? null,
                        'fechaCarga' => $fechaCarga,
                        'idUsuarioCarga' => $responsable->getKey(),
                    ]);
                }

                // Cero es un total capturado; un dato omitido o nulo conserva el total anterior.
                if (isset($datos['numeroParticipantes'])) {
                    $accion->update(['numeroParticipantes' => $datos['numeroParticipantes']]);
                }

                $accion->registrarCambioEstado(
                    EstadoAccion::idPara(EstadoAccionEnum::Finalizada),
                    $responsable->getKey(),
                    'Incorporación de evidencias y cierre de la acción por la Coordinadora de Sustentabilidad.',
                );

                return $accion->load(['estadoAccion', 'evidencias', 'historialEstados']);
            });
        } catch (Throwable $exception) {
            if ($rutasGuardadas !== []) {
                Storage::disk('public')->delete($rutasGuardadas);
            }

            throw $exception;
        }
    }
}

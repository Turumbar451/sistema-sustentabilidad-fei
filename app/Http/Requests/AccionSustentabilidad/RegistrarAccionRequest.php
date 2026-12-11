<?php

declare(strict_types=1);

namespace App\Http\Requests\AccionSustentabilidad;

use App\Enums\EstadoAccionEnum;
use App\Enums\FormaTrabajoEnum;
use App\Enums\RolSistemaEnum;
use App\Models\EjeTrabajo;
use App\Models\UsuarioInstitucional;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RegistrarAccionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $usuario = $this->user();

        return $usuario instanceof UsuarioInstitucional && $usuario->tieneAlgunRol([
            RolSistemaEnum::Estudiante,
            RolSistemaEnum::Maestro,
            RolSistemaEnum::CoordinadoraSustentabilidad,
        ]);
    }

    /**
     * @return array<string, array<mixed>>
     */
    public function rules(): array
    {
        $esCoordinadora = $this->user()?->tieneRol(RolSistemaEnum::CoordinadoraSustentabilidad) ?? false;

        return [
            'nombre' => ['required', 'string', 'max:200'],
            'descripcion' => ['required', 'string', 'max:1200'],
            'idEjeTrabajo' => ['required', 'integer', Rule::exists(EjeTrabajo::class, 'idEjeTrabajo')],
            'modalidad' => ['required', 'string', Rule::in(['Presencial', 'Virtual', 'Híbrida'])],
            'formaTrabajo' => ['required', 'string', Rule::enum(FormaTrabajoEnum::class)],
            'fechaInicio' => [
                'required',
                'date_format:Y-m-d',
                Rule::when(! $esCoordinadora, ['after_or_equal:today']),
            ],
            'fechaTermino' => ['required', 'date_format:Y-m-d', 'after_or_equal:fechaInicio'],
            'requerimientos' => ['nullable', 'string', 'max:600'],
            'numeroParticipantes' => [Rule::excludeIf(! $esCoordinadora), 'nullable', 'integer', 'min:0', 'max:4294967295'],
            'estadoInicial' => [
                Rule::excludeIf(! $esCoordinadora),
                'sometimes',
                'required',
                Rule::enum(EstadoAccionEnum::class)->only([
                    EstadoAccionEnum::Aprobada,
                    EstadoAccionEnum::Finalizada,
                ]),
            ],
            'evidencias' => ['nullable', 'array'],
            'evidencias.*' => ['required', 'file', 'mimes:pdf,jpg,png', 'max:5120'],
            'descripcionesEvidencias' => ['nullable', 'array'],
            'descripcionesEvidencias.*' => ['nullable', 'string', 'max:1200'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        $tipoRegistro = $this->user()?->tieneRol(RolSistemaEnum::CoordinadoraSustentabilidad)
            ? 'acción'
            : 'propuesta';

        return [
            'nombre.required' => "Escribe el nombre de la {$tipoRegistro}.",
            'nombre.string' => 'El nombre debe ser un texto.',
            'nombre.max' => 'El nombre no puede superar los 200 caracteres.',
            'descripcion.required' => "Describe la {$tipoRegistro}.",
            'descripcion.string' => 'La descripción debe ser un texto.',
            'descripcion.max' => 'La descripción no puede superar los 1200 caracteres.',
            'idEjeTrabajo.required' => 'Selecciona un eje de trabajo.',
            'idEjeTrabajo.integer' => 'El eje de trabajo debe ser un identificador válido.',
            'idEjeTrabajo.exists' => 'El eje de trabajo seleccionado no existe.',
            'modalidad.required' => 'Selecciona la modalidad.',
            'modalidad.string' => 'La modalidad debe ser un texto.',
            'modalidad.in' => 'Selecciona Presencial, Virtual o Híbrida como modalidad.',
            'formaTrabajo.required' => 'Selecciona la forma de trabajo.',
            'formaTrabajo.string' => 'La forma de trabajo debe ser un texto.',
            'formaTrabajo.enum' => 'Selecciona Individual o Equipo conformado como forma de trabajo.',
            'fechaInicio.required' => 'Indica la fecha de inicio.',
            'fechaInicio.date_format' => 'La fecha de inicio debe tener el formato AAAA-MM-DD y ser válida.',
            'fechaInicio.after_or_equal' => 'La fecha de inicio debe ser hoy o una fecha posterior.',
            'fechaTermino.required' => 'Indica la fecha de término.',
            'fechaTermino.date_format' => 'La fecha de término debe tener el formato AAAA-MM-DD y ser válida.',
            'fechaTermino.after_or_equal' => 'La fecha de término debe ser igual o posterior a la fecha de inicio.',
            'requerimientos.string' => 'Los requerimientos deben ser un texto.',
            'requerimientos.max' => 'Los requerimientos no pueden superar los 600 caracteres.',
            'numeroParticipantes.integer' => 'El número de participantes debe ser un entero.',
            'numeroParticipantes.min' => 'El número de participantes debe ser mayor o igual a cero.',
            'numeroParticipantes.max' => 'El número de participantes no puede superar los 4294967295 asistentes.',
            'estadoInicial.required' => 'Selecciona el estado inicial de la acción.',
            'estadoInicial.enum' => 'El estado inicial debe ser Aprobada o Finalizada.',
            'evidencias.array' => 'Las evidencias deben enviarse como una lista de archivos.',
            'evidencias.*.required' => 'Selecciona un archivo de evidencia válido.',
            'evidencias.*.file' => 'Cada evidencia debe ser un archivo válido.',
            'evidencias.*.mimes' => 'Las evidencias solo pueden ser archivos PDF, JPG o PNG.',
            'evidencias.*.max' => 'Cada evidencia puede pesar como máximo 5 MB.',
            'descripcionesEvidencias.array' => 'Las descripciones de evidencias deben enviarse como una lista.',
            'descripcionesEvidencias.*.string' => 'La descripción de cada evidencia debe ser un texto.',
            'descripcionesEvidencias.*.max' => 'La descripción de cada evidencia no puede superar los 1200 caracteres.',
        ];
    }
}

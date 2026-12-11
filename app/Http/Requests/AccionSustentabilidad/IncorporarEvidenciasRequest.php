<?php

declare(strict_types=1);

namespace App\Http\Requests\AccionSustentabilidad;

use App\Enums\RolSistemaEnum;
use App\Models\UsuarioInstitucional;
use Illuminate\Foundation\Http\FormRequest;

class IncorporarEvidenciasRequest extends FormRequest
{
    public function authorize(): bool
    {
        $usuario = $this->user();

        return $usuario instanceof UsuarioInstitucional
            && $usuario->tieneRol(RolSistemaEnum::CoordinadoraSustentabilidad);
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'numeroParticipantes' => ['nullable', 'integer', 'min:0', 'max:4294967295'],
            'evidencias' => ['required', 'array', 'min:1'],
            'evidencias.*' => ['required', 'file', 'mimes:pdf,jpg,png', 'max:5120'],
            'descripcionesEvidencias' => ['nullable', 'array'],
            'descripcionesEvidencias.*' => ['nullable', 'string', 'max:1200'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'numeroParticipantes.integer' => 'El número de participantes debe ser un entero.',
            'numeroParticipantes.min' => 'El número de participantes debe ser mayor o igual a cero.',
            'numeroParticipantes.max' => 'El número de participantes no puede superar los 4294967295 asistentes.',
            'evidencias.required' => 'Adjunta al menos una evidencia para finalizar la acción.',
            'evidencias.array' => 'Las evidencias deben enviarse como una lista de archivos.',
            'evidencias.min' => 'Adjunta al menos una evidencia para finalizar la acción.',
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

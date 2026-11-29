<?php

declare(strict_types=1);

namespace App\Http\Requests\AccionSustentabilidad;

use App\Enums\EstadoAccionEnum;
use App\Enums\RolSistemaEnum;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DictaminarPropuestaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->tieneRol(RolSistemaEnum::CoordinadoraSustentabilidad) ?? false;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'estado' => [
                'required',
                Rule::enum(EstadoAccionEnum::class)->only([
                    EstadoAccionEnum::Aprobada,
                    EstadoAccionEnum::CorreccionesSolicitadas,
                    EstadoAccionEnum::Rechazada,
                ]),
            ],
            'motivo' => ['required', 'string'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'estado.required' => 'Selecciona el dictamen de la propuesta.',
            'estado.enum' => 'El dictamen debe ser aprobar, solicitar correcciones o rechazar.',
            'motivo.required' => 'El comentario o motivo es obligatorio para dictaminar la propuesta.',
            'motivo.string' => 'El comentario o motivo debe ser texto.',
        ];
    }
}

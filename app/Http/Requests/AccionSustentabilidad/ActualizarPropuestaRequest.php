<?php

declare(strict_types=1);

namespace App\Http\Requests\AccionSustentabilidad;

use App\Models\AccionSustentabilidad;

class ActualizarPropuestaRequest extends RegistrarAccionRequest
{
    public function authorize(): bool
    {
        $accion = $this->route('accionSustentabilidad');

        return $accion instanceof AccionSustentabilidad
            && $accion->puedeSerEditadaPor($this->user());
    }
}

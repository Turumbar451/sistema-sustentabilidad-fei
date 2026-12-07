<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Auth\AutenticarConLdap;
use App\Models\UsuarioInstitucional;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;

class AccesoInstitucionalController
{
    public function mostrar(Request $request): View|RedirectResponse
    {
        abort_unless(config('services.uv_ldap.enabled'), 404);
        abort_unless($request->isSecure(), 403, 'El acceso institucional requiere HTTPS.');

        if (Auth::guard('web')->check()) {
            return redirect()->route('acciones.consultar');
        }

        return view('auth.acceso-institucional');
    }

    public function iniciar(Request $request, AutenticarConLdap $autenticar): RedirectResponse
    {
        abort_unless(config('services.uv_ldap.enabled'), 404);
        abort_unless($request->isSecure(), 403, 'El acceso institucional requiere HTTPS.');

        if (Auth::guard('web')->check()) {
            return redirect()->route('acciones.consultar');
        }

        if (is_string($request->input('correoInstitucional'))) {
            $request->merge(['correoInstitucional' => Str::lower(trim($request->input('correoInstitucional')))]);
        }

        $datos = $request->validate([
            'correoInstitucional' => [
                'bail', 'required', 'string', 'max:255', 'email:rfc',
                function (string $atributo, string $correo, Closure $fallar): void {
                    if (! in_array(Str::afterLast($correo, '@'), config('services.uv_ldap.domains'), true)) {
                        $fallar('Utiliza un correo institucional autorizado.');
                    }
                },
            ],
            'password' => ['bail', 'required', 'string', 'max:1024', 'not_regex:/\x00/'],
        ], [
            'correoInstitucional.required' => 'Escribe tu correo institucional.',
            'correoInstitucional.string' => 'El correo institucional debe ser texto.',
            'correoInstitucional.max' => 'El correo institucional no debe superar 255 caracteres.',
            'correoInstitucional.email' => 'Escribe un correo institucional válido.',
            'password.required' => 'Escribe tu contraseña institucional.',
            'password.string' => 'La contraseña debe ser texto.',
            'password.max' => 'La contraseña no debe superar 1024 caracteres.',
            'password.not_regex' => 'La contraseña contiene caracteres no admitidos.',
        ]);

        try {
            $autenticado = $autenticar->ejecutar($datos['correoInstitucional'], $datos['password']);
        } catch (RuntimeException) {
            Log::warning('El acceso LDAP de la UV no está disponible.');

            throw ValidationException::withMessages([
                'correoInstitucional' => 'El acceso institucional no está disponible. Intenta de nuevo más tarde.',
            ]);
        }

        $usuario = $autenticado
            ? UsuarioInstitucional::buscarPorCorreo($datos['correoInstitucional'])
            : null;

        if ($usuario === null) {
            throw ValidationException::withMessages([
                'correoInstitucional' => 'No fue posible iniciar sesión con estas credenciales.',
            ]);
        }

        Auth::guard('web')->login($usuario);
        $request->session()->regenerate();

        return redirect()->route('acciones.consultar')
            ->with('status', 'Sesión institucional iniciada.');
    }
}

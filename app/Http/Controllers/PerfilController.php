<?php

namespace App\Http\Controllers;

use App\Http\Requests\ActualizarPerfilRequest;
use App\Support\CuentaUsuario;
use App\Support\ResumenPerfil;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Pestaña Perfil: los datos de la cuenta, el plan de los próximos días y el
 * progreso (mes, mapa de 12 semanas, volumen por semana y mejores marcas).
 * También edita los datos de entrenamiento y permite borrar la cuenta.
 */
class PerfilController extends Controller
{
    /** Perfil, plan de entrenamiento y resumen de progreso de la cuenta. */
    public function __invoke(Request $request, ResumenPerfil $resumen): View
    {
        return view('perfil.show', [
            'user' => $request->user(),
            ...$resumen->para($request->user(), now()->toImmutable()),
        ]);
    }

    /** GET /perfil/editar: formulario con los datos de entrenamiento y la cuenta. */
    public function editar(Request $request): View
    {
        return view('perfil.editar', [
            'user' => $request->user(),
            'opciones' => config('gogym.rutina_ia'),
        ]);
    }

    /** PUT /perfil: guarda los datos. ActualizarPerfilRequest ya validó todo. */
    public function actualizar(ActualizarPerfilRequest $request, CuentaUsuario $cuenta): RedirectResponse
    {
        $cuenta->actualizar($request->user(), $request->validated());

        return redirect()->route('perfil')->with('estado', 'Guardamos tus datos. El coach ya los tiene en cuenta.');
    }

    /**
     * DELETE /perfil: borra la cuenta y todo lo suyo (CuentaUsuario::borrar).
     * Pide la contraseña.
     */
    public function eliminar(Request $request, CuentaUsuario $cuenta): RedirectResponse
    {
        if ($request->user()->esDemo()) {
            return back()->withErrors(
                ['password' => 'La cuenta demo es compartida y no se puede borrar.'],
                'eliminarCuenta',
            );
        }

        $request->validateWithBag('eliminarCuenta', [
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();

        // Primero se cierra la sesión: logout() guarda el remember_token en el
        // usuario y, si ya estuviera borrado, volvería a insertarlo.
        Auth::logout();

        $cuenta->borrar($user);

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status', 'Tu cuenta y tus datos fueron eliminados.');
    }
}

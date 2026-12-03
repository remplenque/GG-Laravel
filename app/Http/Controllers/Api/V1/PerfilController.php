<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\ActualizarPerfilRequest;
use App\Http\Resources\UsuarioResource;
use App\Models\EntrenamientoSerie;
use App\Support\CuentaUsuario;
use App\Support\ResumenPerfil;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

/**
 * La cuenta de quien hace la petición ("yo"): sus datos, su progreso y
 * borrarla.
 */
class PerfilController extends Controller
{
    /** GET /api/v1/yo */
    public function mostrar(Request $request): UsuarioResource
    {
        return new UsuarioResource($request->user());
    }

    /** PUT /api/v1/yo: los mismos campos y reglas que el formulario web. */
    public function actualizar(ActualizarPerfilRequest $request, CuentaUsuario $cuenta): UsuarioResource
    {
        return new UsuarioResource($cuenta->actualizar($request->user(), $request->validated()));
    }

    /**
     * DELETE /api/v1/yo: borra la cuenta y todos sus datos. Pide la
     * contraseña, igual que en la web. Google Play exige que se pueda
     * borrar la cuenta desde la app.
     */
    public function eliminar(Request $request, CuentaUsuario $cuenta): Response
    {
        if ($request->user()->esDemo()) {
            throw ValidationException::withMessages([
                'password' => 'La cuenta demo es compartida y no se puede borrar.',
            ]);
        }

        $request->validate(['password' => ['required', 'current_password:sanctum']]);

        $cuenta->borrar($request->user());

        return response()->noContent();
    }

    /**
     * GET /api/v1/yo/resumen: lo de la pestaña Perfil (plan de los próximos
     * días, mes, mapa de constancia, volumen semanal y mejores marcas).
     */
    public function resumen(Request $request, ResumenPerfil $resumen): JsonResponse
    {
        $datos = $resumen->para($request->user(), now()->toImmutable());

        return response()->json([
            'proximos' => collect($datos['proximos'])->map(fn (array $dia) => [
                'fecha' => $dia['fecha']->toDateString(),
                'rutina' => $dia['rutina'] === null ? null : [
                    'id' => $dia['rutina']->id,
                    'nombre' => $dia['rutina']->nombre,
                    'titulo' => $dia['rutina']->titulo,
                ],
            ]),
            'progreso' => $datos['progreso'],
            // 12 semanas × 7 días, de lunes a domingo.
            'mapa' => collect($datos['mapa'])->map(fn (array $semana) => collect($semana)->map(fn (array $dia) => [
                'fecha' => $dia['fecha']->toDateString(),
                'sesiones' => $dia['sesiones'],
                'futuro' => $dia['futuro'],
            ])),
            'volumen_semanal' => collect($datos['volumenSemanal'])->map(fn (array $semana) => [
                'desde' => $semana['desde']->toDateString(),
                'volumen' => $semana['volumen'],
            ]),
            'marcas' => $datos['marcas']->map(fn (EntrenamientoSerie $marca) => [
                'ejercicio' => $marca->ejercicio === null ? null : [
                    'id' => $marca->ejercicio->id,
                    'nombre' => $marca->ejercicio->nombre,
                    'grupo' => $marca->ejercicio->grupo,
                ],
                'kg' => (float) $marca->mejor,
            ]),
        ]);
    }
}

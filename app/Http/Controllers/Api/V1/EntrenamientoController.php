<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\GuardarEntrenamientoRequest;
use App\Http\Resources\EntrenamientoResource;
use App\Http\Resources\RutinaResource;
use App\Models\Ejercicio;
use App\Models\Entrenamiento;
use App\Support\RegistroEntrenamiento;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/** El historial de entrenamientos: listar, registrar, editar y borrar. */
class EntrenamientoController extends Controller
{
    /** GET /api/v1/entrenamientos?page=: del más reciente al más antiguo. */
    public function index(Request $request): AnonymousResourceCollection
    {
        return EntrenamientoResource::collection(
            $request->user()->entrenamientos()->with('series.ejercicio')->paginate(20)
        );
    }

    /**
     * GET /api/v1/entrenamientos/plantilla?rutina_id=&ejercicio_id=: con qué
     * arranca el formulario de Registrar. Con rutina_id, sus ejercicios y
     * series planificadas; con ejercicio_id, ese ejercicio con 3 series. En
     * "marcas_previas" va la última vez que hizo cada ejercicio, para
     * mostrarla como sugerencia.
     */
    public function plantilla(Request $request, RegistroEntrenamiento $registro): JsonResponse
    {
        $datos = $request->validate([
            'rutina_id' => ['nullable', 'integer'],
            'ejercicio_id' => ['nullable', 'string', 'max:120'],
        ]);

        $user = $request->user();
        $rutina = filled($datos['rutina_id'] ?? null)
            ? $user->rutinas()->with('ejercicios.ejercicio')->findOrFail($datos['rutina_id'])
            : null;
        $libre = $rutina === null && filled($datos['ejercicio_id'] ?? null)
            ? Ejercicio::findOrFail($datos['ejercicio_id'])
            : null;

        $ejercicios = $registro->plantilla($rutina, $libre);

        return response()->json([
            'rutina' => $rutina === null ? null : new RutinaResource($rutina),
            'nombre' => $rutina?->nombre ?? $libre?->nombre ?? '',
            'ejercicios' => $ejercicios,
            'marcas_previas' => (object) $registro->ultimasMarcas($user, array_column($ejercicios, 'id')),
        ]);
    }

    /**
     * POST /api/v1/entrenamientos: los mismos campos que el formulario web.
     * Devuelve la sesión, los récords que rompió y un resumen para mostrar.
     */
    public function store(GuardarEntrenamientoRequest $request, RegistroEntrenamiento $registro): JsonResponse
    {
        ['entrenamiento' => $entrenamiento, 'records' => $records] = $registro->registrar($request->user(), $request->validated());

        return (new EntrenamientoResource($entrenamiento))
            ->additional([
                'records' => $records,
                'resumen' => $registro->resumen($entrenamiento),
            ])
            ->response()
            ->setStatusCode(201);
    }

    /** GET /api/v1/entrenamientos/{entrenamiento} */
    public function show(Request $request, Entrenamiento $entrenamiento): EntrenamientoResource
    {
        $this->autorizar($request, $entrenamiento);

        return new EntrenamientoResource($entrenamiento->load('series.ejercicio'));
    }

    /** PUT /api/v1/entrenamientos/{entrenamiento}: reemplaza datos y series. */
    public function update(GuardarEntrenamientoRequest $request, Entrenamiento $entrenamiento, RegistroEntrenamiento $registro): EntrenamientoResource
    {
        $this->autorizar($request, $entrenamiento);

        return new EntrenamientoResource($registro->actualizar($request->user(), $entrenamiento, $request->validated()));
    }

    /** DELETE /api/v1/entrenamientos/{entrenamiento} */
    public function destroy(Request $request, Entrenamiento $entrenamiento): Response
    {
        $this->autorizar($request, $entrenamiento);

        $entrenamiento->delete();

        return response()->noContent();
    }

    private function autorizar(Request $request, Entrenamiento $entrenamiento): void
    {
        abort_unless($entrenamiento->user_id === $request->user()->id, 403);
    }
}

<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\GenerarRutinaRequest;
use App\Http\Requests\GuardarRutinaRequest;
use App\Http\Resources\EjercicioResource;
use App\Http\Resources\RutinaResource;
use App\Models\Ejercicio;
use App\Models\Rutina;
use App\Support\EdicionRutina;
use App\Support\PropuestaRutina;
use App\Support\Wger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Rutinas de la cuenta: listar, ver, crear, editar, borrar, agregar un
 * ejercicio y armarlas con el coach. Guarda con EdicionRutina, igual que
 * la web.
 */
class RutinaController extends Controller
{
    /**
     * GET /api/v1/rutinas: todas, en el orden de la rotación. "siguiente_id"
     * es la que toca hoy.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $user = $request->user();
        $rutinas = $user->rutinas()->with('ejercicios.ejercicio')->get();
        $siguiente = Rutina::siguiente($rutinas, $user->entrenamientos()->get(['id', 'rutina_id']));

        return RutinaResource::collection($rutinas)->additional([
            'siguiente_id' => $siguiente?->id,
        ]);
    }

    /** GET /api/v1/rutinas/{rutina} */
    public function show(Rutina $rutina): RutinaResource
    {
        Gate::authorize('view', $rutina);

        return new RutinaResource($rutina->load('ejercicios.ejercicio'));
    }

    /**
     * POST /api/v1/rutinas: crea una rutina a mano. Cada ejercicio viene con
     * ejercicio_id (biblioteca) o wger_id (se copia de wger al guardar).
     */
    public function store(GuardarRutinaRequest $request, EdicionRutina $edicion): JsonResponse
    {
        $rutina = $edicion->crear($request->user(), $request->validated());

        return (new RutinaResource($rutina->load('ejercicios.ejercicio')))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * PUT /api/v1/rutinas/{rutina}: deja la rutina igual a la lista enviada.
     * Las filas que ya existían se mandan con su "id"; las que no vienen se
     * borran.
     */
    public function update(GuardarRutinaRequest $request, Rutina $rutina, EdicionRutina $edicion): RutinaResource
    {
        $edicion->actualizar($rutina, $request->validated());

        return new RutinaResource($rutina->load('ejercicios.ejercicio'));
    }

    /** DELETE /api/v1/rutinas/{rutina}: el historial se conserva. */
    public function destroy(Rutina $rutina): Response
    {
        Gate::authorize('delete', $rutina);

        $rutina->delete();

        return response()->noContent();
    }

    /**
     * POST /api/v1/rutinas/{rutina}/ejercicios: agrega un ejercicio al final
     * (3 × 10, descanso 90 s). Lleva ejercicio_id o wger_id.
     */
    public function agregar(Request $request, Rutina $rutina, EdicionRutina $edicion, Wger $wger): RutinaResource
    {
        Gate::authorize('update', $rutina);

        $datos = $request->validate([
            'ejercicio_id' => ['required_without:wger_id', 'nullable', 'string', Rule::exists('ejercicios', 'id')],
            'wger_id' => ['required_without:ejercicio_id', 'nullable', 'integer', 'min:1'],
        ]);

        $ejercicio = filled($datos['ejercicio_id'] ?? null)
            ? Ejercicio::findOrFail($datos['ejercicio_id'])
            : $wger->importar((int) $datos['wger_id']);

        if ($ejercicio === null) {
            throw ValidationException::withMessages([
                'wger_id' => 'No encontramos ese ejercicio en wger. Intenta con otro.',
            ]);
        }

        return new RutinaResource($edicion->agregarAlFinal($rutina, $ejercicio));
    }

    /**
     * POST /api/v1/rutinas/propuesta: el coach arma una rotación con las
     * preferencias (los mismos campos que el formulario web). No guarda nada:
     * devuelve la propuesta para mostrarla. "variante" pide otra distinta con
     * las mismas preferencias (botón "Generar otra").
     */
    public function proponer(GenerarRutinaRequest $request, PropuestaRutina $propuestas): JsonResponse
    {
        $variante = (int) ($request->validate(['variante' => ['nullable', 'integer', 'between:0,20']])['variante'] ?? 0);
        $preferencias = $request->validated();

        try {
            $propuesta = $propuestas->armar($preferencias, $variante);
        } catch (Throwable $error) {
            report($error);

            return response()->json([
                'message' => 'El coach no pudo armar una rutina con esas opciones. Prueba con más equipamiento o vuelve a intentarlo.',
            ], 503);
        }

        $ids = collect($propuesta['dias'])->pluck('ejercicios.*.ejercicio_id')->flatten()->unique();

        return response()->json([
            'preferencias' => $preferencias,
            'variante' => $variante,
            'propuesta' => $propuesta,
            // Ficha corta de cada ejercicio de la propuesta, por id.
            'ejercicios' => Ejercicio::findMany($ids)
                ->mapWithKeys(fn (Ejercicio $e) => [$e->id => new EjercicioResource($e)]),
        ]);
    }

    /**
     * POST /api/v1/rutinas/propuesta/guardar: guarda la propuesta que mostró
     * la app. La API no tiene sesión donde recordarla, así que vuelve desde
     * la app y se valida OTRA VEZ con las mismas reglas: solo entran
     * ejercicios permitidos por esas preferencias.
     */
    public function guardarPropuesta(Request $request, PropuestaRutina $propuestas, EdicionRutina $edicion): JsonResponse
    {
        $reglas = collect((new GenerarRutinaRequest)->rules())
            ->mapWithKeys(fn ($regla, $campo) => ["preferencias.{$campo}" => $regla])
            ->all();

        $datos = $request->validate([
            'preferencias' => ['required', 'array'],
            ...$reglas,
            'propuesta' => ['required', 'array'],
            'reemplazar' => ['sometimes', 'boolean'],
        ]);

        $preferencias = $datos['preferencias'];
        $propuesta = $propuestas->validar(
            $request->input('propuesta'),
            $propuestas->permitidos($preferencias),
            (int) $preferencias['dias'],
        );

        $user = $request->user();
        $cantidad = $edicion->guardarPropuesta($user, $preferencias, $propuesta['dias'], (bool) ($datos['reemplazar'] ?? false));

        return RutinaResource::collection(
            $user->rutinas()->with('ejercicios.ejercicio')->get()->slice(-$cantidad)->values()
        )->response()->setStatusCode(201);
    }
}

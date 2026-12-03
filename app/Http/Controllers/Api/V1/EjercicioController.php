<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\EjercicioResource;
use App\Models\Ejercicio;
use App\Models\EntrenamientoSerie;
use App\Support\BuscadorEjercicios;
use App\Support\FichaEjercicio;
use App\Support\Wger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/** La biblioteca de ejercicios y el buscador para armar rutinas. */
class EjercicioController extends Controller
{
    /**
     * GET /api/v1/ejercicios?q=&grupo=&page=: la biblioteca paginada, sin
     * las copias de wger (como en la web).
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $datos = $request->validate([
            'q' => ['nullable', 'string', 'max:60'],
            'grupo' => ['nullable', 'string', 'max:40'],
        ]);

        $ejercicios = Ejercicio::catalogo()
            ->buscar($datos['q'] ?? null)
            ->when($datos['grupo'] ?? null, fn ($consulta, $grupo) => $consulta->where('grupo', $grupo))
            ->orderBy('nombre_orden')
            ->paginate(config('gogym.max_ejercicios'))
            ->withQueryString();

        return EjercicioResource::collection($ejercicios);
    }

    /**
     * GET /api/v1/ejercicios/grupos: los filtros del buscador. "biblioteca"
     * son los grupos musculares; "wger", las categorías de wger.
     */
    public function grupos(Wger $wger): JsonResponse
    {
        return response()->json([
            'biblioteca' => Ejercicio::catalogo()->distinct()->orderBy('grupo')->pluck('grupo'),
            'wger' => $wger->categorias(),
        ]);
    }

    /**
     * GET /api/v1/ejercicios/buscar?fuente=catalogo|wger&q=&grupo=: el
     * buscador del editor de rutinas (BuscadorEjercicios), hasta 40
     * resultados.
     */
    public function buscar(Request $request, BuscadorEjercicios $buscador): JsonResponse
    {
        $datos = $request->validate([
            'q' => ['nullable', 'string', 'max:60'],
            'grupo' => ['nullable', 'string', 'max:40'],
            'fuente' => ['nullable', Rule::in(BuscadorEjercicios::FUENTES)],
        ]);

        return response()->json($buscador->buscar($datos['q'] ?? null, $datos['grupo'] ?? null, $datos['fuente'] ?? 'catalogo'));
    }

    /**
     * GET /api/v1/ejercicios/{id}: la ficha completa y las marcas de la
     * cuenta en ese ejercicio (null si nunca lo ha hecho).
     */
    public function show(Request $request, Ejercicio $ejercicio, FichaEjercicio $ficha): JsonResponse
    {
        $marcas = $ficha->marcas($request->user(), $ejercicio);
        $serie = fn (?EntrenamientoSerie $s) => $s === null ? null : ['kg' => $s->kg, 'reps' => $s->reps];

        return response()->json([
            'data' => (new EjercicioResource($ejercicio))->completo(),
            'marcas' => [
                'ultima_vez' => $serie($marcas['ultimaVez']),
                'mejor' => $serie($marcas['mejorMarca']),
            ],
        ]);
    }
}

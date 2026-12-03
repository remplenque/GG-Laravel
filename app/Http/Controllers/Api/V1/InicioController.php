<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\EntrenamientoResource;
use App\Http\Resources\RutinaResource;
use App\Support\PanelInicio;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** GET /api/v1/inicio: los datos de la pantalla de Inicio (PanelInicio). */
class InicioController extends Controller
{
    public function __invoke(Request $request, PanelInicio $panel): JsonResponse
    {
        $datos = $panel->para($request->user(), now()->toImmutable());

        return response()->json([
            'hoy' => $datos['hoy']->toDateString(),
            'racha' => $datos['racha'],
            // Sesiones por semana que se propuso (los días elegidos en el perfil).
            'meta' => $datos['meta'],
            'perfil_incompleto' => $datos['perfilIncompleto'],
            'esta_semana' => $datos['estaSemana'],
            'siguiente' => $datos['siguiente'] === null ? null : new RutinaResource($datos['siguiente']),
            'sugerencia' => $datos['sugerencia'],
            'ultimas' => EntrenamientoResource::collection($datos['ultimas']),
        ]);
    }
}

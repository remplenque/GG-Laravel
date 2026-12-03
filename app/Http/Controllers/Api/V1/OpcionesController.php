<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\GuardarRutinaRequest;
use App\Support\Coach;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/v1/opciones: las listas fijas que la app necesita para armar sus
 * formularios (objetivos, niveles, equipamiento…), sacadas de la misma
 * configuración que valida el servidor. Así la app no las repite a mano.
 */
class OpcionesController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $ia = config('gogym.rutina_ia');

        return response()->json([
            'objetivos' => $ia['objetivos'],
            'niveles' => $ia['niveles'],
            'dias_por_semana' => $ia['dias'],
            'minutos_por_sesion' => $ia['minutos'],
            'equipamiento' => array_keys($ia['equipamiento']),
            'max_molestias' => $ia['max_molestias'],
            'max_ejercicios_rutina' => GuardarRutinaRequest::MAX_EJERCICIOS,
            'max_pregunta_coach' => Coach::MAX_PREGUNTA,
        ]);
    }
}

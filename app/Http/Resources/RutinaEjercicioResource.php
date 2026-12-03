<?php

namespace App\Http\Resources;

use App\Models\RutinaEjercicio;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Un ejercicio dentro de una rutina: cuántas series, repeticiones y
 * descanso. "id" es el de la fila (se manda de vuelta al editar la rutina);
 * "ejercicio" es la ficha corta del ejercicio.
 *
 * @mixin RutinaEjercicio
 */
class RutinaEjercicioResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'ejercicio_id' => $this->ejercicio_id,
            'orden' => $this->orden,
            'series' => $this->series,
            // 0 = al fallo o por tiempo.
            'repeticiones' => $this->repeticiones,
            'descanso_seg' => $this->descanso_seg,
            'carga' => $this->carga,
            'nota' => $this->nota,
            // "4 × 8 · RPE 7"
            'resumen' => $this->resumen,
            'ejercicio' => new EjercicioResource($this->whenLoaded('ejercicio')),
        ];
    }
}

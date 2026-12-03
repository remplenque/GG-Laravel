<?php

namespace App\Http\Resources;

use App\Models\Rutina;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Una rutina con sus ejercicios en orden (si vienen cargados).
 *
 * @mixin Rutina
 */
class RutinaResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nombre' => $this->nombre,
            // "Torso A · Pecho y espalda": el nombre con sus grupos.
            'titulo' => $this->titulo,
            'categoria' => $this->categoria,
            'nivel' => $this->nivel,
            'minutos' => $this->minutos,
            // "6 ejercicios · 55 min · Intermedio"
            'resumen' => $this->resumen,
            'grupos' => $this->whenLoaded('ejercicios', fn () => $this->grupos),
            'ejercicios' => RutinaEjercicioResource::collection($this->whenLoaded('ejercicios')),
            'creada' => $this->created_at?->toIso8601String(),
        ];
    }
}

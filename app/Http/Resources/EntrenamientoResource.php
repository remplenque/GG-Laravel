<?php

namespace App\Http\Resources;

use App\Models\Entrenamiento;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Una sesión registrada. Volumen, grupo y título necesitan las series: solo
 * salen cuando vienen cargadas.
 *
 * @mixin Entrenamiento
 */
class EntrenamientoResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $conSeries = $this->relationLoaded('series');

        return [
            'id' => $this->id,
            'rutina_id' => $this->rutina_id,
            'nombre' => $this->nombre,
            'inicio' => $this->inicio->toIso8601String(),
            'fin' => $this->fin?->toIso8601String(),
            'duracion_minutos' => $this->duracion_minutos,
            $this->mergeWhen($conSeries, fn () => [
                'titulo' => $this->titulo,
                'grupo_principal' => $this->grupo_principal,
                'volumen' => (float) $this->volumen,
            ]),
            'series' => SerieResource::collection($this->whenLoaded('series')),
        ];
    }
}

<?php

namespace App\Http\Resources;

use App\Models\EntrenamientoSerie;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Una serie hecha: kilos, repeticiones y esfuerzo (RPE).
 *
 * @mixin EntrenamientoSerie
 */
class SerieResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'ejercicio_id' => $this->ejercicio_id,
            'orden' => $this->orden,
            'numero' => $this->numero,
            'kg' => $this->kg,
            'reps' => $this->reps,
            'rpe' => $this->rpe,
            'volumen' => (float) $this->volumen,
            'ejercicio' => $this->whenLoaded('ejercicio', fn () => $this->ejercicio === null ? null : [
                'id' => $this->ejercicio->id,
                'nombre' => $this->ejercicio->nombre,
                'grupo' => $this->ejercicio->grupo,
            ]),
        ];
    }
}

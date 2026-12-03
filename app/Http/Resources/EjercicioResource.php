<?php

namespace App\Http\Resources;

use App\Models\Ejercicio;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Un ejercicio de la biblioteca (o copiado de wger). En las listas va lo
 * justo para una tarjeta; con ->completo() trae también la ficha entera
 * (descripción, pasos, consejos y músculos).
 *
 * @mixin Ejercicio
 */
class EjercicioResource extends JsonResource
{
    private bool $completo = false;

    public function completo(): static
    {
        $this->completo = true;

        return $this;
    }

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nombre' => $this->nombre,
            'grupo' => $this->grupo,
            'categoria' => $this->categoria,
            'equipo' => $this->equipo,
            'nivel' => $this->nivel,
            'peso_corporal' => $this->peso_corporal,
            'imagen' => $this->url_imagen,
            'es_wger' => $this->es_wger,
            $this->mergeWhen($this->completo, fn () => [
                'imagen_final' => $this->url_imagen_final,
                'descripcion' => $this->descripcion,
                'instrucciones' => $this->instrucciones ?? [],
                'consejos' => $this->consejos ?? [],
                'musculos' => $this->musculos ?? [],
                'musculos_secundarios' => $this->musculos_secundarios ?? [],
                'met' => $this->met,
            ]),
        ];
    }
}

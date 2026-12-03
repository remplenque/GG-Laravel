<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * La cuenta, como la ve la propia persona (GET /api/v1/yo). Los campos se
 * llaman igual que en PUT /api/v1/yo, así la app puede devolverlos tal cual.
 *
 * @mixin User
 */
class UsuarioResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'apellido' => $this->apellido,
            'email' => $this->email,
            'iniciales' => $this->iniciales,
            'objetivo' => $this->objetivo,
            'nivel' => $this->nivel,
            'peso_kg' => $this->peso_kg,
            // 0 = lunes … 6 = domingo.
            'dias_entrenamiento' => $this->dias_entrenamiento ?? [],
            'hora_entrenamiento' => $this->hora_entrenamiento ? substr($this->hora_entrenamiento, 0, 5) : null,
            'es_demo' => $this->esDemo(),
            'creado' => $this->created_at?->toIso8601String(),
        ];
    }
}

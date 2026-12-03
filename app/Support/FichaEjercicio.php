<?php

namespace App\Support;

use App\Models\Ejercicio;
use App\Models\EntrenamientoSerie;
use App\Models\User;

/**
 * Las marcas de una cuenta en un ejercicio, para su ficha (vista 06 y
 * GET /api/v1/ejercicios/{id}). Las dos son una EntrenamientoSerie (o null
 * si nunca lo ha hecho), así se leen ->kg y ->reps de la misma forma:
 *   - Última vez: la mejor serie de su sesión más reciente con este ejercicio.
 *   - Mejor marca: su serie con más kg de todas (si empatan, la de más reps).
 */
class FichaEjercicio
{
    /** @return array{ultimaVez: ?EntrenamientoSerie, mejorMarca: ?EntrenamientoSerie} */
    public function marcas(User $user, Ejercicio $ejercicio): array
    {
        // La sesión más reciente en que hizo este ejercicio. entrenamientos()
        // ya viene de la más nueva a la más antigua (latest('inicio') en User);
        // whereHas deja solo las que tienen alguna serie de este ejercicio.
        // Queda en null si nunca lo ha hecho.
        $ultimaSesion = $user->entrenamientos()
            ->whereHas('series', fn ($consulta) => $consulta->where('ejercicio_id', $ejercicio->id))
            ->first();

        // Su mejor serie de este ejercicio en esa sesión. reorder() borra el
        // orden por 'orden' y 'numero' que trae la relación series(), para
        // ordenar por kg y, si empatan, por reps.
        if ($ultimaSesion) {
            $ultimaVez = $ultimaSesion->series()
                ->where('ejercicio_id', $ejercicio->id)
                ->reorder()
                ->orderByDesc('kg')
                ->orderByDesc('reps')
                ->first();
        } else {
            $ultimaVez = null;
        }

        // Su mejor marca: la serie con más kg entre TODAS sus sesiones. Las
        // series no tienen user_id, por eso whereHas('entrenamiento') filtra
        // por el dueño de la sesión; sin él aparecerían las marcas de otras
        // cuentas (lo revisa test_no_muestra_marcas_de_otra_cuenta).
        $mejorMarca = EntrenamientoSerie::query()
            ->where('ejercicio_id', $ejercicio->id)
            ->whereHas('entrenamiento', fn ($consulta) => $consulta->where('user_id', $user->id))
            ->orderByDesc('kg')
            ->orderByDesc('reps')
            ->first();

        return ['ultimaVez' => $ultimaVez, 'mejorMarca' => $mejorMarca];
    }
}

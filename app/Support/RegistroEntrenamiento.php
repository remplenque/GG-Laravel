<?php

namespace App\Support;

use App\Models\Ejercicio;
use App\Models\Entrenamiento;
use App\Models\EntrenamientoSerie;
use App\Models\Rutina;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Registrar y editar entrenamientos: lo que arma el formulario (plantilla y
 * últimas marcas) y lo que se guarda (la sesión, sus series y los récords).
 *
 * La usan la web (EntrenamientoController) y la API
 * (Api\V1\EntrenamientoController). Los datos ya llegan validados por
 * GuardarEntrenamientoRequest.
 */
class RegistroEntrenamiento
{
    /**
     * Guarda una sesión nueva y devuelve también los récords que rompió.
     *
     * @return array{entrenamiento: Entrenamiento, records: list<string>}
     */
    public function registrar(User $user, array $datos): array
    {
        $rutina = $this->rutinaDeLaCuenta($user, $datos['rutina_id'] ?? null);
        $this->validarEjerciciosDeRutina($rutina, $datos['ejercicios']);

        // Las mejores cargas ANTES de guardar, para detectar récords nuevos.
        $ids = collect($datos['ejercicios'])->pluck('ejercicio_id')->all();
        $mejoresAntes = $this->mejoresCargas($user, $ids);

        $entrenamiento = DB::transaction(function () use ($user, $datos, $rutina): Entrenamiento {
            $entrenamiento = $user->entrenamientos()->create($this->cabecera($datos, $rutina));
            $this->guardarSeries($entrenamiento, $datos['ejercicios']);

            return $entrenamiento;
        });

        $entrenamiento->load('series.ejercicio');

        return [
            'entrenamiento' => $entrenamiento,
            'records' => $this->recordsNuevos($entrenamiento, $mejoresAntes),
        ];
    }

    /** Reemplaza los datos y las series de una sesión ya guardada. */
    public function actualizar(User $user, Entrenamiento $entrenamiento, array $datos): Entrenamiento
    {
        $rutina = $this->rutinaDeLaCuenta($user, $datos['rutina_id'] ?? null);
        $this->validarEjerciciosDeRutina($rutina, $datos['ejercicios']);

        DB::transaction(function () use ($datos, $entrenamiento, $rutina): void {
            $entrenamiento->update($this->cabecera($datos, $rutina));
            $entrenamiento->series()->delete();
            $this->guardarSeries($entrenamiento, $datos['ejercicios']);
        });

        return $entrenamiento->load('series.ejercicio');
    }

    /**
     * "4 series · 1.250 kg de volumen": el resumen que se muestra al guardar.
     */
    public function resumen(Entrenamiento $entrenamiento): string
    {
        $cantidad = $entrenamiento->series->count();

        return collect([
            $cantidad.' '.($cantidad === 1 ? 'serie' : 'series'),
            $entrenamiento->volumen > 0 ? Formato::miles($entrenamiento->volumen).' kg de volumen' : null,
        ])->filter()->join(' · ');
    }

    /**
     * Las filas del formulario de una sesión ya guardada (para editarla):
     * una por ejercicio, con sus series en orden.
     *
     * @return list<array{id:string,nombre:string,grupo:?string,series:list<array{kg:mixed,reps:mixed,rpe:mixed}>}>
     */
    public function formularioDe(Entrenamiento $entrenamiento): array
    {
        return $entrenamiento->series
            ->groupBy('ejercicio_id')
            ->map(fn ($series) => [
                'id' => $series->first()->ejercicio_id,
                'nombre' => $series->first()->ejercicio?->nombre ?? 'Ejercicio',
                'grupo' => $series->first()->ejercicio?->grupo,
                'series' => $series->map(fn ($serie) => [
                    'kg' => $serie->kg,
                    'reps' => $serie->reps,
                    'rpe' => $serie->rpe,
                ])->values()->all(),
            ])->values()->all();
    }

    /** Nombre, inicio y fin de la sesión a partir del formulario. */
    private function cabecera(array $datos, ?Rutina $rutina): array
    {
        $inicio = CarbonImmutable::parse($datos['inicio'], config('app.timezone'));

        return [
            'rutina_id' => $rutina?->id,
            'nombre' => $datos['nombre'],
            'inicio' => $inicio,
            'fin' => $inicio->addMinutes((int) $datos['duracion']),
        ];
    }

    /**
     * Las filas con que arranca el formulario de Registrar: los ejercicios de
     * la rutina con sus series y repeticiones planificadas, o un ejercicio
     * suelto (botón "Registrar" de la ficha) con 3 series vacías.
     *
     * @return list<array{id:string,nombre:string,grupo:?string,series:list<array{kg:mixed,reps:mixed,rpe:mixed}>}>
     */
    public function plantilla(?Rutina $rutina, ?Ejercicio $libre): array
    {
        if ($rutina !== null) {
            return $rutina->ejercicios->map(fn ($plan) => [
                'id' => $plan->ejercicio_id,
                'nombre' => $plan->ejercicio?->nombre ?? 'Ejercicio',
                'grupo' => $plan->ejercicio?->grupo,
                'series' => array_fill(0, max(1, min(8, $plan->series)), [
                    'kg' => null,
                    'reps' => $plan->repeticiones ?: null,
                    'rpe' => null,
                ]),
            ])->values()->all();
        }

        return $libre === null ? [] : [[
            'id' => $libre->id,
            'nombre' => $libre->nombre,
            'grupo' => $libre->grupo,
            'series' => array_fill(0, 3, ['kg' => null, 'reps' => null, 'rpe' => null]),
        ]];
    }

    /**
     * La última vez que la cuenta hizo cada ejercicio: la fecha y sus series
     * en orden. El formulario las muestra como sugerencia (placeholder) en
     * cada fila, así se ve al tiro qué peso usar.
     *
     * @param  list<string>  $ids
     * @return array<string, array{fecha: string, series: list<array{kg: ?float, reps: ?int}>}>
     */
    public function ultimasMarcas(User $user, array $ids, ?Entrenamiento $excluir = null): array
    {
        if ($ids === []) {
            return [];
        }

        $series = EntrenamientoSerie::query()
            ->join('entrenamientos', 'entrenamientos.id', '=', 'entrenamiento_series.entrenamiento_id')
            ->where('entrenamientos.user_id', $user->id)
            ->whereIn('entrenamiento_series.ejercicio_id', $ids)
            ->when($excluir, fn ($consulta) => $consulta->where('entrenamientos.id', '!=', $excluir->id))
            ->orderByDesc('entrenamientos.inicio')
            ->orderBy('entrenamiento_series.numero')
            ->get([
                'entrenamiento_series.ejercicio_id',
                'entrenamiento_series.entrenamiento_id',
                'entrenamiento_series.kg',
                'entrenamiento_series.reps',
                'entrenamientos.inicio',
            ]);

        return $series->groupBy('ejercicio_id')->map(function ($grupo): array {
            $sesion = $grupo->first()->entrenamiento_id;

            return [
                'fecha' => Formato::diaRelativo(CarbonImmutable::parse($grupo->first()->inicio), now()),
                'series' => $grupo->where('entrenamiento_id', $sesion)
                    ->map(fn ($serie) => ['kg' => $serie->kg, 'reps' => $serie->reps])
                    ->values()
                    ->all(),
            ];
        })->all();
    }

    /**
     * La carga más alta de la cuenta en cada ejercicio, como [id => kg].
     *
     * @param  list<string>  $ids
     * @return array<string, float>
     */
    private function mejoresCargas(User $user, array $ids): array
    {
        return EntrenamientoSerie::query()
            ->whereIn('ejercicio_id', $ids)
            ->whereNotNull('kg')
            ->whereHas('entrenamiento', fn ($consulta) => $consulta->where('user_id', $user->id))
            ->groupBy('ejercicio_id')
            ->selectRaw('ejercicio_id, MAX(kg) as mejor')
            ->get()
            ->mapWithKeys(fn ($fila) => [$fila->ejercicio_id => (float) $fila->mejor])
            ->all();
    }

    /**
     * Nombres de los ejercicios donde esta sesión superó la mejor carga
     * anterior. La primera vez que se hace un ejercicio no cuenta como
     * récord (no hay con qué comparar).
     *
     * @param  array<string, float>  $mejoresAntes
     * @return list<string>
     */
    private function recordsNuevos(Entrenamiento $entrenamiento, array $mejoresAntes): array
    {
        return $entrenamiento->series
            ->whereNotNull('kg')
            ->groupBy('ejercicio_id')
            ->filter(fn ($series, $id) => isset($mejoresAntes[$id]) && $series->max('kg') > $mejoresAntes[$id])
            ->map(fn ($series) => $series->first()->ejercicio?->nombre)
            ->filter()
            ->values()
            ->all();
    }

    /** Guarda las series con repeticiones; las vacías se saltan. */
    private function guardarSeries(Entrenamiento $entrenamiento, array $ejercicios): void
    {
        foreach ($ejercicios as $orden => $ejercicio) {
            $numero = 0;
            foreach ($ejercicio['series'] as $serie) {
                if (! filled($serie['reps'] ?? null)) {
                    continue;
                }

                $entrenamiento->series()->create([
                    'ejercicio_id' => $ejercicio['ejercicio_id'],
                    'orden' => $orden,
                    'numero' => ++$numero,
                    'kg' => filled($serie['kg'] ?? null) ? $serie['kg'] : null,
                    'reps' => $serie['reps'],
                    'rpe' => filled($serie['rpe'] ?? null) ? $serie['rpe'] : null,
                ]);
            }
        }
    }

    /** La rutina elegida, solo si es de esta cuenta (si no, 404). */
    private function rutinaDeLaCuenta(User $user, mixed $id): ?Rutina
    {
        if (! filled($id)) {
            return null;
        }

        return $user->rutinas()->with('ejercicios')->findOrFail($id);
    }

    /**
     * Una sesión de una rutina trae exactamente los ejercicios de la rutina
     * (el formulario no deja agregar ni quitar). Si no calzan, alguien armó
     * la petición a mano.
     */
    private function validarEjerciciosDeRutina(?Rutina $rutina, array $ejercicios): void
    {
        if ($rutina === null) {
            return;
        }

        $enviados = collect($ejercicios)->pluck('ejercicio_id')->sort()->values();
        $planificados = $rutina->ejercicios->pluck('ejercicio_id')->sort()->values();
        if ($enviados->all() !== $planificados->all()) {
            throw ValidationException::withMessages([
                'ejercicios' => 'Los ejercicios no coinciden con los de la rutina elegida.',
            ]);
        }
    }
}

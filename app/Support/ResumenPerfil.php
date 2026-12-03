<?php

namespace App\Support;

use App\Models\Entrenamiento;
use App\Models\EntrenamientoSerie;
use App\Models\Rutina;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;

/**
 * El progreso de la cuenta para la pestaña Perfil: el plan de los próximos
 * días, los totales del mes, el mapa de constancia de 12 semanas, el volumen
 * por semana y las mejores marcas.
 *
 * Lo usan la web (PerfilController) y la API (Api\V1\PerfilController).
 */
class ResumenPerfil
{
    /** Semanas del mapa de constancia (12 = un trimestre). */
    private const SEMANAS_MAPA = 12;

    /** Semanas del gráfico de volumen. */
    private const SEMANAS_VOLUMEN = 8;

    /**
     * @return array{hoy: CarbonImmutable, proximos: list<array{fecha: CarbonInterface, rutina: ?Rutina}>, progreso: array{sesiones: int, minutos: int, racha: int, total: int}, mapa: list<list<array{fecha: CarbonImmutable, sesiones: int, futuro: bool}>>, volumenSemanal: list<array{desde: CarbonImmutable, volumen: float}>, marcas: \Illuminate\Support\Collection<int, EntrenamientoSerie>}
     */
    public function para(User $user, CarbonImmutable $hoy): array
    {
        $entrenamientos = $user->entrenamientos()->get();
        $rutinas = $user->rutinas()->with('ejercicios.ejercicio')->get();
        $historial = new Historial($entrenamientos);
        $entrenamientosDelMes = $entrenamientos->filter(
            fn ($entrenamiento) => $entrenamiento->inicio->isSameMonth($hoy)
        );

        return [
            'hoy' => $hoy,
            'proximos' => $this->proximosEntrenamientos($user, $rutinas, $entrenamientos, $hoy),
            'progreso' => [
                'sesiones' => $entrenamientosDelMes->count(),
                'minutos' => $entrenamientosDelMes->sum('duracion_minutos'),
                'racha' => $historial->rachaActual($hoy),
                'total' => $entrenamientos->count(),
            ],
            'mapa' => $this->mapaConstancia($entrenamientos, $hoy),
            'volumenSemanal' => $this->volumenSemanal($entrenamientos, $hoy),
            'marcas' => $this->mejoresMarcas($user),
        ];
    }

    /**
     * Arma las tres próximas fechas del plan y rota las rutinas disponibles.
     * Si hoy ya se entrenó, el calendario parte desde el siguiente día elegido.
     *
     * @param  Collection<int, Rutina>  $rutinas
     * @param  Collection<int, Entrenamiento>  $entrenamientos
     * @return list<array{fecha: CarbonInterface, rutina: ?Rutina}>
     */
    private function proximosEntrenamientos(
        User $user,
        Collection $rutinas,
        Collection $entrenamientos,
        CarbonInterface $hoy,
    ): array {
        $disponibles = $rutinas
            ->filter(fn (Rutina $rutina) => $rutina->ejercicios->isNotEmpty())
            ->values();
        $siguiente = Rutina::siguiente($rutinas, $entrenamientos);
        $indiceInicial = $siguiente === null
            ? 0
            : $disponibles->search(fn (Rutina $rutina) => $rutina->is($siguiente));
        $indiceInicial = $indiceInicial === false ? 0 : $indiceInicial;
        $entrenoHoy = $entrenamientos->contains(
            fn ($entrenamiento) => $entrenamiento->inicio->isSameDay($hoy)
        );

        $proximos = [];
        for ($desplazamiento = 0; $desplazamiento <= 21 && count($proximos) < 3; $desplazamiento++) {
            $fecha = $hoy->toImmutable()->startOfDay()->addDays($desplazamiento);
            if (! $user->esDiaEntrenamiento($fecha) || ($desplazamiento === 0 && $entrenoHoy)) {
                continue;
            }

            $proximos[] = [
                'fecha' => $fecha,
                'rutina' => $disponibles->isEmpty()
                    ? null
                    : $disponibles[($indiceInicial + count($proximos)) % $disponibles->count()],
            ];
        }

        return $proximos;
    }

    /**
     * Mapa de constancia: las últimas 12 semanas, de lunes a domingo, con
     * cuántas sesiones hubo cada día (0, 1, 2+) para pintar la intensidad.
     *
     * @param  Collection<int, Entrenamiento>  $entrenamientos
     * @return list<list<array{fecha: CarbonImmutable, sesiones: int, futuro: bool}>>
     */
    private function mapaConstancia(Collection $entrenamientos, CarbonImmutable $hoy): array
    {
        $porDia = $entrenamientos->countBy(fn (Entrenamiento $e) => $e->inicio->toDateString());
        $inicio = $hoy->startOfWeek(CarbonInterface::MONDAY)->subWeeks(self::SEMANAS_MAPA - 1);

        $semanas = [];
        for ($s = 0; $s < self::SEMANAS_MAPA; $s++) {
            $semana = [];
            for ($d = 0; $d < 7; $d++) {
                $fecha = $inicio->addDays($s * 7 + $d);
                $semana[] = [
                    'fecha' => $fecha,
                    'sesiones' => $porDia[$fecha->toDateString()] ?? 0,
                    'futuro' => $fecha->gt($hoy->endOfDay()),
                ];
            }
            $semanas[] = $semana;
        }

        return $semanas;
    }

    /**
     * Volumen (kg × reps) de cada una de las últimas 8 semanas, de la más
     * antigua a la actual. Solo se cargan las series de esas semanas.
     *
     * @param  Collection<int, Entrenamiento>  $entrenamientos
     * @return list<array{desde: CarbonImmutable, volumen: float}>
     */
    private function volumenSemanal(Collection $entrenamientos, CarbonImmutable $hoy): array
    {
        $lunesActual = $hoy->startOfWeek(CarbonInterface::MONDAY);
        $desde = $lunesActual->subWeeks(self::SEMANAS_VOLUMEN - 1);
        $recientes = $entrenamientos->filter(fn (Entrenamiento $e) => $e->inicio->gte($desde))->values();
        $recientes->load('series');

        return collect(range(0, self::SEMANAS_VOLUMEN - 1))->map(function (int $i) use ($desde, $recientes) {
            $lunes = $desde->addWeeks($i);
            $volumen = $recientes
                ->filter(fn (Entrenamiento $e) => $e->inicio->gte($lunes) && $e->inicio->lt($lunes->addWeek()))
                ->sum('volumen');

            return ['desde' => $lunes, 'volumen' => (float) $volumen];
        })->all();
    }

    /**
     * Las 4 mejores marcas de la cuenta: la carga más alta en cada ejercicio,
     * ordenadas de mayor a menor. Una sola consulta agrupada.
     *
     * @return \Illuminate\Support\Collection<int, EntrenamientoSerie>
     */
    private function mejoresMarcas(User $user): \Illuminate\Support\Collection
    {
        return EntrenamientoSerie::query()
            ->select('ejercicio_id')
            ->selectRaw('MAX(kg) as mejor')
            ->whereNotNull('kg')
            ->where('kg', '>', 0)
            ->whereHas('entrenamiento', fn ($consulta) => $consulta->where('user_id', $user->id))
            ->groupBy('ejercicio_id')
            ->orderByDesc('mejor')
            ->limit(4)
            ->with('ejercicio:id,nombre,grupo')
            ->get();
    }
}

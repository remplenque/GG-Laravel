<?php

namespace App\Support;

use App\Http\Requests\GuardarRutinaRequest;
use App\Models\Ejercicio;
use App\Models\Rutina;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Crear, editar y completar rutinas: lo que se guarda desde el editor, desde
 * "Agregar a una rutina" y desde la propuesta del coach.
 *
 * La usan la web (RutinaController) y la API (Api\V1\RutinaController). Los
 * datos ya llegan validados (GuardarRutinaRequest); aquí solo se guardan.
 */
class EdicionRutina
{
    /** Valores con que entra un ejercicio nuevo; después se ajustan en el editor. */
    public const PREDETERMINADO = ['series' => 3, 'repeticiones' => 10, 'descanso_seg' => 90, 'carga' => '', 'nota' => ''];

    public function __construct(private Wger $wger) {}

    /**
     * Guarda una rutina nueva. Entra al final de la rotación (las rutinas
     * rotan en el orden en que se crearon).
     *
     * @param  array{nombre: string, ejercicios?: array<int, array<string, mixed>>}  $datos
     */
    public function crear(User $user, array $datos): Rutina
    {
        $filas = $this->copiarDeWger($this->enOrden($datos));

        return DB::transaction(function () use ($user, $datos, $filas) {
            $rutina = $user->rutinas()->create(['nombre' => $datos['nombre']]);
            $this->sincronizar($rutina, $filas);

            // La categoría (y con ella el ícono de la portada) es la que más
            // se repite entre sus ejercicios: "Fuerza" o "Cardio".
            $rutina->update([
                'categoria' => $rutina->ejercicios->pluck('ejercicio.categoria')->filter()->countBy()->sortDesc()->keys()->first() ?? '',
            ]);

            return $rutina;
        });
    }

    /**
     * Guarda la edición: sincronizar() deja la rutina igual a la lista que
     * llegó (actualiza, reordena, agrega y quita).
     *
     * @param  array{nombre: string, ejercicios?: array<int, array<string, mixed>>|null}  $datos
     */
    public function actualizar(Rutina $rutina, array $datos): Rutina
    {
        $filas = $this->copiarDeWger($this->enOrden($datos));

        DB::transaction(function () use ($rutina, $datos, $filas) {
            $rutina->update(['nombre' => $datos['nombre']]);
            $this->sincronizar($rutina, $filas);
        });

        return $rutina;
    }

    /**
     * Agrega el ejercicio al final de la rutina con valores generales
     * (3 × 10, descanso 90 s), que después se ajustan en Editar.
     *
     * @throws ValidationException si la rutina ya tiene el máximo de ejercicios
     */
    public function agregarAlFinal(Rutina $rutina, Ejercicio $ejercicio): Rutina
    {
        if ($rutina->ejercicios()->count() >= GuardarRutinaRequest::MAX_EJERCICIOS) {
            throw ValidationException::withMessages([
                'rutina_id' => 'Esa rutina ya tiene '.GuardarRutinaRequest::MAX_EJERCICIOS.' ejercicios. Quita alguno antes de agregar otro.',
            ]);
        }

        $rutina->ejercicios()->create([
            'ejercicio_id' => $ejercicio->id,
            // max('orden') + 1: queda después del último. Si la rutina está
            // vacía, max() da null y (null ?? -1) + 1 = 0.
            'orden' => ($rutina->ejercicios()->max('orden') ?? -1) + 1,
            ...array_intersect_key(self::PREDETERMINADO, array_flip(['series', 'repeticiones', 'descanso_seg'])),
        ]);
        $rutina->load('ejercicios.ejercicio');
        $rutina->update(['minutos' => $rutina->estimarMinutos()]);

        return $rutina;
    }

    /**
     * Guarda la propuesta del coach: cada día como una Rutina ("Torso A",
     * "Pierna A"…) y cada ejercicio como un RutinaEjercicio. Así entran solas
     * a la rotación de Rutina::siguiente(): Inicio, Perfil y Registrar las
     * toman sin cambiar nada.
     *
     * La propuesta tiene que haber pasado por PropuestaRutina::validar().
     *
     * @param  list<array{nombre: string, ejercicios: list<array<string, mixed>>}>  $dias
     * @return int cuántas rutinas se guardaron
     */
    public function guardarPropuesta(User $user, array $preferencias, array $dias, bool $reemplazar): int
    {
        // DB::transaction: o se guarda todo, o nada. Si algo falla a mitad de
        // camino (p. ej. en el tercer día), se deshacen también los dos
        // primeros y no queda una rutina a medias.
        DB::transaction(function () use ($user, $preferencias, $dias, $reemplazar) {
            // "Reemplazar mis rutinas actuales": borra las anteriores. El
            // historial no se pierde: entrenamientos.rutina_id es
            // nullOnDelete, así que esas sesiones quedan como "libres".
            if ($reemplazar) {
                $user->rutinas()->delete();
            }

            foreach ($dias as $dia) {
                // create() desde la relación llena user_id solo.
                $rutina = $user->rutinas()->create([
                    'nombre' => $dia['nombre'],
                    'categoria' => 'Fuerza',
                    'nivel' => $preferencias['nivel'],
                    'minutos' => $preferencias['minutos'],
                ]);

                // createMany() inserta todos los ejercicios del día de una
                // vez, con rutina_id puesto. El RPE va en "carga" ("RPE 7"):
                // RutinaEjercicio::resumen ya lo muestra como "4 × 8 · RPE 7".
                $rutina->ejercicios()->createMany(collect($dia['ejercicios'])->map(fn (array $item, int $orden) => [
                    'ejercicio_id' => $item['ejercicio_id'],
                    'orden' => $orden,
                    'series' => $item['series'],
                    'repeticiones' => $item['repeticiones'],
                    'carga' => 'RPE '.$item['rpe'],
                    'descanso_seg' => $item['descanso_seg'],
                    'nota' => $item['nota'] ?? null,
                ])->all());
            }
        });

        return count($dias);
    }

    /**
     * Los ejercicios validados en el orden del formulario (ejercicios[0],
     * ejercicios[1]…). Hace falta ordenarlos: validated() arma la lista regla
     * por regla, así que las filas de wger (wger_id) quedarían después de las
     * de la biblioteca (ejercicio_id) aunque estuvieran antes en la rutina.
     */
    private function enOrden(array $datos): array
    {
        $filas = $datos['ejercicios'] ?? [];
        ksort($filas);

        return $filas;
    }

    /**
     * Copia a la tabla `ejercicios` los de wger que vienen en la lista
     * (Wger::importar) y les pone su ejercicio_id ("wger-123"). Va ANTES de
     * la transacción: son llamadas a internet y no conviene tener la base de
     * datos esperando. Si uno ya no existe en wger, devuelve el error en esa
     * fila.
     */
    private function copiarDeWger(array $filas): array
    {
        foreach ($filas as $i => $fila) {
            if (! empty($fila['id']) || ! empty($fila['ejercicio_id']) || empty($fila['wger_id'])) {
                continue;
            }

            $ejercicio = $this->wger->importar((int) $fila['wger_id']);
            if ($ejercicio === null) {
                throw ValidationException::withMessages([
                    "ejercicios.{$i}.wger_id" => 'No encontramos este ejercicio en wger. Quítalo y elige otro.',
                ]);
            }
            $filas[$i]['ejercicio_id'] = $ejercicio->id;
        }

        return $filas;
    }

    /**
     * Deja los ejercicios de la rutina iguales a la lista: el orden de la
     * lista es el de la rutina, las filas con id se actualizan, las nuevas se
     * crean y las que estaban y no vinieron se borran.
     *
     * Solo se buscan ids entre los ejercicios de ESTA rutina: si mandaran el
     * id de una fila de otra rutina, no se encuentra y se ignora.
     */
    private function sincronizar(Rutina $rutina, array $filas): void
    {
        $guardadas = $rutina->ejercicios()->get()->keyBy('id');
        $conservar = [];

        foreach (array_values($filas) as $orden => $fila) {
            $valores = [
                'orden' => $orden,
                'series' => $fila['series'],
                'repeticiones' => $fila['repeticiones'],
                'descanso_seg' => $fila['descanso_seg'],
                'carga' => trim((string) ($fila['carga'] ?? '')),
                'nota' => filled($fila['nota'] ?? null) ? trim($fila['nota']) : null,
            ];

            if (! empty($fila['id'])) {
                $item = $guardadas->get((int) $fila['id']);
                if ($item !== null) {
                    $item->update($valores);
                    $conservar[] = $item->id;
                }
            } else {
                $conservar[] = $rutina->ejercicios()->create(['ejercicio_id' => $fila['ejercicio_id']] + $valores)->id;
            }
        }

        // whereNotIn con la lista vacía borra todos: se quitaron todos.
        $rutina->ejercicios()->whereNotIn('id', $conservar)->delete();

        // Los minutos se recalculan con lo que quedó (Rutina::estimarMinutos).
        $rutina->load('ejercicios.ejercicio');
        $rutina->update(['minutos' => $rutina->estimarMinutos()]);
    }
}

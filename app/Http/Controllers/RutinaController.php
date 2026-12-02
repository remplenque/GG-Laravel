<?php

namespace App\Http\Controllers;

use App\Http\Requests\GenerarRutinaRequest;
use App\Http\Requests\GuardarRutinaRequest;
use App\Models\Ejercicio;
use App\Models\Rutina;
use App\Models\RutinaEjercicio;
use App\Support\PropuestaRutina;
use App\Support\Wger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

/**
 * Pestaña "Rutinas": la lista de rutinas de la cuenta, el detalle de cada una,
 * el flujo con IA (formulario 03 → propuesta 04 → guardar), el editor (crear
 * desde cero o editar, con el buscador de ejercicios) y borrar.
 *
 * Como en el resto de la app, el controlador consigue los datos (con los
 * modelos de Eloquent) y elige qué vista mostrar; el HTML vive en
 * resources/views/rutinas/.
 */
class RutinaController extends Controller
{
    /** Llave de la sesión donde vive la propuesta de la IA hasta guardarla. */
    private const SESION = 'rutina_ia';

    /**
     * GET /rutinas (rutinas.index): las rutinas de la cuenta. La que toca
     * según la rotación va destacada y cada una muestra su lugar en la rotación.
     */
    public function index(Request $request): View
    {
        $user = $request->user();

        // with('ejercicios.ejercicio') trae de una vez los ejercicios de cada
        // rutina y la ficha de cada ejercicio (eager loading), en vez de hacer
        // una consulta por rutina dentro de la vista.
        $rutinas = $user->rutinas()->with('ejercicios.ejercicio')->get();

        // La rutina que sigue a la última entrenada. Para eso solo hace falta
        // saber qué rutina usó cada entrenamiento, así que se piden 2 columnas.
        $siguiente = Rutina::siguiente($rutinas, $user->entrenamientos()->get(['id', 'rutina_id']));

        // Lugar de cada rutina en la rotación, como [id de la rutina => 1, 2, 3…].
        // Solo cuentan las que tienen ejercicios (una vacía no se puede empezar).
        $orden = $rutinas
            ->filter(fn (Rutina $r) => $r->ejercicios->isNotEmpty())
            ->values()
            ->mapWithKeys(fn (Rutina $r, int $i) => [$r->id => $i + 1]);

        return view('rutinas.index', [
            'rutinas' => $rutinas,
            'siguiente' => $siguiente,
            'orden' => $orden,
        ]);
    }

    /**
     * GET /rutinas/{rutina} (rutinas.show): el detalle de una rutina.
     *
     * "Rutina $rutina" activa el route model binding: Laravel ve el {rutina}
     * de la ruta, busca esa fila y entrega el objeto completo (o responde 404
     * si el id no existe), sin que haya que escribir Rutina::find().
     */
    public function show(Rutina $rutina): View
    {
        // Gate::authorize revisa RutinaPolicy@view: solo el dueño puede ver
        // su rutina. Si es de otra cuenta, Laravel responde 403 y corta aquí.
        Gate::authorize('view', $rutina);

        return view('rutinas.show', [
            // load() trae los ejercicios (en su orden) y la ficha de cada uno.
            'rutina' => $rutina->load('ejercicios.ejercicio'),
        ]);
    }

    /**
     * GET /rutinas/generar (rutinas.generar): vista 03 · formulario "Arma tu rutina".
     *
     * Le pasa a la vista las opciones de config/gogym.php y la cuenta, para
     * precargar el objetivo, el nivel y los días que ya tiene en su perfil.
     */
    public function generar(Request $request): View
    {
        return view('rutinas.generar', [
            'opciones' => config('gogym.rutina_ia'),
            'user' => $request->user(),
        ]);
    }

    /**
     * POST /rutinas/generar (rutinas.proponer): recibe el formulario y arma
     * la propuesta.
     *
     * Recibir GenerarRutinaRequest en vez de Request hace que Laravel valide
     * ANTES de entrar aquí: si llega a esta línea, los datos ya son válidos y
     * $request->validated() trae solo los campos revisados.
     *
     * PropuestaRutina $propuestas lo crea Laravel solo (inyección de
     * dependencias): basta con pedirlo como parámetro.
     */
    public function proponer(GenerarRutinaRequest $request, PropuestaRutina $propuestas): RedirectResponse
    {
        return $this->armarPropuesta($request->validated(), $propuestas);
    }

    /**
     * GET /rutinas/propuesta (rutinas.propuesta): vista 04 · Rutina generada.
     *
     * Lee la propuesta de la sesión. Si no hay (se entró directo por la URL o
     * ya se guardó), vuelve al formulario.
     */
    public function propuesta(Request $request): View|RedirectResponse
    {
        $datos = $request->session()->get(self::SESION);
        if ($datos === null) {
            return redirect()->route('rutinas.generar');
        }

        // La propuesta solo trae ids: se buscan los ejercicios de una vez
        // (findMany) y keyBy('id') deja la colección como [id => Ejercicio],
        // para que la vista los encuentre con $ejercicios[$id].
        $ids = collect($datos['propuesta']['dias'])->pluck('ejercicios.*.ejercicio_id')->flatten();

        return view('rutinas.propuesta', [
            'propuesta' => $datos['propuesta'],
            'preferencias' => $datos['preferencias'],
            'ejercicios' => Ejercicio::findMany($ids)->keyBy('id'),
        ]);
    }

    /**
     * POST /rutinas/propuesta/regenerar (rutinas.regenerar): otra propuesta
     * con las mismas preferencias, sin volver a llenar el formulario.
     */
    public function regenerar(Request $request, PropuestaRutina $propuestas): RedirectResponse
    {
        $datos = $request->session()->get(self::SESION);
        if ($datos === null) {
            return redirect()->route('rutinas.generar');
        }

        return $this->armarPropuesta($datos['preferencias'], $propuestas, $datos['variante'] + 1);
    }

    /**
     * Arma, valida y guarda la propuesta en la sesión, y redirige a la vista 04.
     *
     * Post/Redirect/Get: el POST nunca muestra una página, siempre redirige a
     * un GET. Así recargar la vista 04 no vuelve a gastar una llamada a la IA,
     * y no hacen falta tablas de "borradores": la propuesta vive en la sesión
     * hasta que se guarda o se descarta.
     */
    private function armarPropuesta(array $preferencias, PropuestaRutina $propuestas, int $variante = 0): RedirectResponse
    {
        $permitidos = $propuestas->permitidos($preferencias);

        try {
            $propuesta = null;
            for ($intento = 0; $intento < 2; $intento++) {
                try {
                    $propuesta = $propuestas->validar(
                        $propuestas->generar($preferencias, $permitidos, $variante + $intento),
                        $permitidos,
                        (int) $preferencias['dias'],
                    );
                    break;
                } catch (ValidationException $error) {
                    if ($intento === 1) {
                        throw $error;
                    }
                }
            }
        } catch (Throwable $error) {
            report($error);

            // La propuesta no tiene la forma acordada (con la IA: un ejercicio
            // inventado, un día de menos…). Se avisa en vez de mostrar algo roto.
            return redirect()->route('rutinas.generar')
                ->withInput($preferencias)
                ->with('error', 'El coach no pudo armar una rutina con esas opciones. Prueba con más equipamiento o vuelve a intentarlo.');
        }

        session()->put(self::SESION, [
            'preferencias' => $preferencias,
            'propuesta' => $propuesta,
            'variante' => $variante,
        ]);

        return redirect()->route('rutinas.propuesta');
    }

    /**
     * POST /rutinas/propuesta (rutinas.guardar): "Guardar en mis rutinas".
     *
     * La propuesta se lee de la SESIÓN, nunca del formulario: así nadie puede
     * mandar a mano ejercicios que no pasaron por validar(). Del formulario
     * solo llega la casilla "reemplazar".
     *
     * Cada día de la propuesta se guarda como una Rutina ("Torso A",
     * "Pierna A"…) y cada ejercicio como un RutinaEjercicio. Así entran solas
     * a la rotación de Rutina::siguiente(): Inicio, Perfil y Registrar las
     * toman sin cambiar nada.
     */
    public function guardar(Request $request): RedirectResponse
    {
        $datos = $request->session()->get(self::SESION);
        if ($datos === null) {
            return redirect()->route('rutinas.generar');
        }

        $user = $request->user();
        $preferencias = $datos['preferencias'];
        $dias = $datos['propuesta']['dias'];

        // DB::transaction: o se guarda todo, o nada. Si algo falla a mitad de
        // camino (p. ej. en el tercer día), se deshacen también los dos
        // primeros y no queda una rutina a medias.
        DB::transaction(function () use ($request, $user, $preferencias, $dias) {
            // "Reemplazar mis rutinas actuales": borra las anteriores. El
            // historial no se pierde: entrenamientos.rutina_id es
            // nullOnDelete, así que esas sesiones quedan como "libres".
            if ($request->boolean('reemplazar')) {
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

        // Ya se guardó: se borra de la sesión para no guardarla dos veces.
        $request->session()->forget(self::SESION);

        $cantidad = count($dias);

        return redirect()->route('rutinas.index')
            ->with('estado', "Guardamos {$cantidad} ".($cantidad === 1 ? 'rutina' : 'rutinas').' en tu rotación.');
    }

    // ===================== Editor: crear y editar =====================

    /** Valores con que entra un ejercicio nuevo; después se ajustan en el editor. */
    private const PREDETERMINADO = ['series' => 3, 'repeticiones' => 10, 'descanso_seg' => 90, 'carga' => '', 'nota' => ''];

    /**
     * GET /rutinas/nueva (rutinas.nueva): el editor vacío, para armar una
     * rutina a mano. ?ejercicio=ID (ficha de un ejercicio) o ?wger=ID
     * (Explorar en wger) la empiezan con ese ejercicio.
     */
    public function nueva(Request $request, Wger $wger): View
    {
        return $this->editor($request, null, $wger);
    }

    /**
     * POST /rutinas (rutinas.crear): guarda la rutina nueva. Entra al final
     * de la rotación (las rutinas rotan en el orden en que se crearon).
     */
    public function crear(GuardarRutinaRequest $request, Wger $wger): RedirectResponse
    {
        $datos = $request->validated();
        $filas = $this->copiarDeWger($this->enOrden($datos), $wger);

        $rutina = DB::transaction(function () use ($request, $datos, $filas) {
            $rutina = $request->user()->rutinas()->create(['nombre' => $datos['nombre']]);
            $this->sincronizar($rutina, $filas);

            // La categoría (y con ella el ícono de la portada) es la que más
            // se repite entre sus ejercicios: "Fuerza" o "Cardio".
            $rutina->update([
                'categoria' => $rutina->ejercicios->pluck('ejercicio.categoria')->filter()->countBy()->sortDesc()->keys()->first() ?? '',
            ]);

            return $rutina;
        });

        return redirect()->route('rutinas.show', $rutina)
            ->with('estado', "Creamos {$rutina->nombre}. Ya está en tu rotación.");
    }

    /**
     * GET /rutinas/{rutina}/editar (rutinas.editar): el editor con lo que ya
     * tiene la rutina. ?agregar=1 lo abre con el buscador de ejercicios
     * desplegado (botón "Agregar ejercicio" del detalle).
     */
    public function editar(Request $request, Rutina $rutina, Wger $wger): View
    {
        Gate::authorize('update', $rutina);

        return $this->editor($request, $rutina->load('ejercicios.ejercicio'), $wger);
    }

    /**
     * PUT /rutinas/{rutina} (rutinas.actualizar): guarda la edición.
     *
     * GuardarRutinaRequest ya revisó que sea el dueño y que los números estén
     * en rango. sincronizar() deja la rutina igual a la lista que llegó:
     * actualiza, reordena, agrega y quita.
     */
    public function actualizar(GuardarRutinaRequest $request, Rutina $rutina, Wger $wger): RedirectResponse
    {
        $datos = $request->validated();
        $filas = $this->copiarDeWger($this->enOrden($datos), $wger);

        DB::transaction(function () use ($rutina, $datos, $filas) {
            $rutina->update(['nombre' => $datos['nombre']]);
            $this->sincronizar($rutina, $filas);
        });

        return redirect()->route('rutinas.show', $rutina)->with('estado', 'Guardamos los cambios de la rutina.');
    }

    /**
     * La vista del editor (crear y editar usan la misma).
     *
     * El editor es un componente de Alpine (resources/js/modulos/editor-rutina.js)
     * que recibe la lista de ejercicios como datos: así puede reordenar,
     * quitar (con deshacer) y agregar sin recargar la página.
     */
    private function editor(Request $request, ?Rutina $rutina, Wger $wger): View
    {
        $filas = $this->filasEditor($request, $rutina, $wger);

        return view('rutinas.editar', [
            'rutina' => $rutina,
            'filas' => $filas,
            // ?agregar=1 (botón "Agregar ejercicio" del detalle) abre el
            // buscador al entrar.
            'abrirBuscador' => $request->boolean('agregar'),
            'grupos' => Ejercicio::catalogo()->distinct()->orderBy('grupo')->pluck('grupo'),
            'categoriasWger' => $wger->categorias(),
            'totales' => ['catalogo' => Ejercicio::catalogo()->count(), 'wger' => $wger->indice()->count()],
            'maxEjercicios' => GuardarRutinaRequest::MAX_EJERCICIOS,
        ]);
    }

    /**
     * Las filas con que arranca el editor.
     *
     * Si se envió y la validación falló, vuelven las que se enviaron (en el
     * mismo orden y con lo escrito), cada una con sus errores. Si no, las de
     * la rutina guardada (o, al crear, el ejercicio de ?ejercicio=).
     *
     * @return list<array<string, mixed>>
     */
    private function filasEditor(Request $request, ?Rutina $rutina, Wger $wger): array
    {
        // hasOldInput(): volvió de un envío con errores. Si en ese envío no
        // venía ningún ejercicio (se quitaron todos), la lista queda vacía.
        $enviadas = $request->session()->hasOldInput() ? $request->old('ejercicios', []) : null;

        if (! is_array($enviadas)) {
            if ($rutina !== null) {
                return $rutina->ejercicios->map(fn (RutinaEjercicio $item) => [
                    ...$this->ficha($item->ejercicio),
                    'id' => $item->id,
                    'series' => $item->series,
                    'repeticiones' => $item->repeticiones,
                    'descanso_seg' => $item->descanso_seg,
                    'carga' => $item->carga,
                    'nota' => (string) $item->nota,
                    'errores' => [],
                ])->all();
            }

            // Rutina nueva desde la ficha de un ejercicio (?ejercicio=) o
            // desde Explorar en wger (?wger=): empieza con ese ejercicio.
            $ficha = match (true) {
                $request->filled('ejercicio') => ($e = Ejercicio::find($request->query('ejercicio'))) ? $this->ficha($e) : null,
                $request->filled('wger') => $this->fichaWger($wger, $request->integer('wger')),
                default => null,
            };

            return $ficha ? [[...$ficha, ...self::PREDETERMINADO, 'errores' => []]] : [];
        }

        $errores = $request->session()->get('errors')?->getBag('default');
        $guardadas = $rutina?->ejercicios->keyBy('id') ?? collect();
        $biblioteca = Ejercicio::findMany(array_filter(array_column($enviadas, 'ejercicio_id'), 'is_string'))->keyBy('id');

        return collect($enviadas)->map(function ($fila, $i) use ($errores, $guardadas, $biblioteca, $wger) {
            if (! is_array($fila)) {
                return null;
            }

            $ficha = match (true) {
                ! empty($fila['id']) => ($item = $guardadas->get($fila['id'])) ? [...$this->ficha($item->ejercicio), 'id' => $item->id] : null,
                ! empty($fila['ejercicio_id']) => ($e = $biblioteca->get($fila['ejercicio_id'])) ? $this->ficha($e) : null,
                ! empty($fila['wger_id']) => $this->fichaWger($wger, (int) $fila['wger_id']),
                default => null,
            };
            if ($ficha === null) {
                return null;
            }

            return [
                ...$ficha,
                'series' => $fila['series'] ?? '',
                'repeticiones' => $fila['repeticiones'] ?? '',
                'descanso_seg' => $fila['descanso_seg'] ?? '',
                'carga' => (string) ($fila['carga'] ?? ''),
                'nota' => (string) ($fila['nota'] ?? ''),
                // get('ejercicios.3.*') junta los errores de todos los campos de esa fila.
                'errores' => collect($errores?->get("ejercicios.{$i}.*") ?? [])->flatten()->unique()->values()->all(),
            ];
        })->filter()->values()->all();
    }

    /** Lo que el editor muestra de un ejercicio: nombre, grupo y equipo, foto. */
    private function ficha(Ejercicio $ejercicio): array
    {
        return [
            'id' => null,
            'ejercicio_id' => $ejercicio->id,
            'wger_id' => null,
            'nombre' => $ejercicio->nombre,
            'detalle' => collect([$ejercicio->grupo, $ejercicio->equipo])->filter()->join(' · '),
            'imagen' => $ejercicio->url_imagen,
        ];
    }

    /** Lo mismo para un ejercicio de wger que aún no se copia (desde el índice). */
    private function fichaWger(Wger $wger, int $id): ?array
    {
        $entrada = $wger->indice()->firstWhere('id', $id);

        return $entrada === null ? null : [
            'id' => null,
            'ejercicio_id' => null,
            'wger_id' => $id,
            'nombre' => $entrada['nombre'],
            'detalle' => collect([$entrada['categoria'], $entrada['equipo']])->filter()->join(' · '),
            'imagen' => $entrada['imagen'],
        ];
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
     * datos esperando. Si uno ya no existe en wger, vuelve al editor con el
     * error en esa fila.
     */
    private function copiarDeWger(array $filas, Wger $wger): array
    {
        foreach ($filas as $i => $fila) {
            if (! empty($fila['id']) || ! empty($fila['ejercicio_id']) || empty($fila['wger_id'])) {
                continue;
            }

            $ejercicio = $wger->importar((int) $fila['wger_id']);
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

    /**
     * DELETE /rutinas/{rutina} (rutinas.eliminar): borra la rutina y sus
     * ejercicios (cascadeOnDelete en rutina_ejercicios). Los entrenamientos
     * que salieron de ella se conservan como sesiones libres (nullOnDelete).
     */
    public function eliminar(Rutina $rutina): RedirectResponse
    {
        Gate::authorize('delete', $rutina);

        $rutina->delete();

        return redirect()->route('rutinas.index')->with('estado', "Borramos {$rutina->nombre}.");
    }

    /**
     * POST /ejercicios/{ejercicio}/agregar (ejercicios.agregar): "Agregar a
     * una rutina" desde el detalle del ejercicio (vista 06).
     */
    public function agregarEjercicio(Request $request, Ejercicio $ejercicio): RedirectResponse
    {
        return $this->agregarAlFinal($this->rutinaElegida($request), $ejercicio);
    }

    /**
     * POST /ejercicios/wger/{wger}/agregar (ejercicios.wger.agregar):
     * "Agregar a una rutina" desde Explorar en wger. Copia el ejercicio a la
     * tabla `ejercicios` (Wger::importar) y lo agrega igual que uno de la
     * biblioteca.
     */
    public function agregarWger(Request $request, int $wger, Wger $cliente): RedirectResponse
    {
        $rutina = $this->rutinaElegida($request);

        $ejercicio = $cliente->importar($wger);
        if ($ejercicio === null) {
            return back()->with('error', 'No encontramos ese ejercicio en wger. Intenta con otro.');
        }

        return $this->agregarAlFinal($rutina, $ejercicio);
    }

    /**
     * La rutina elegida en el <select> (rutina_id). La regla exists con
     * where(user_id) hace que solo se acepten rutinas de ESTA cuenta: el id
     * de una rutina ajena da error de validación, igual que uno que no existe.
     */
    private function rutinaElegida(Request $request): Rutina
    {
        $datos = $request->validate([
            'rutina_id' => ['required', Rule::exists('rutinas', 'id')->where('user_id', $request->user()->id)],
        ], [], ['rutina_id' => 'rutina']);

        return $request->user()->rutinas()->findOrFail($datos['rutina_id']);
    }

    /**
     * Agrega el ejercicio al final de la rutina con valores generales
     * (3 × 10, descanso 90 s), que después se ajustan en Editar.
     */
    private function agregarAlFinal(Rutina $rutina, Ejercicio $ejercicio): RedirectResponse
    {
        $rutina->ejercicios()->create([
            'ejercicio_id' => $ejercicio->id,
            // max('orden') + 1: queda después del último. Si la rutina está
            // vacía, max() da null y (null ?? -1) + 1 = 0.
            'orden' => ($rutina->ejercicios()->max('orden') ?? -1) + 1,
            ...array_intersect_key(self::PREDETERMINADO, array_flip(['series', 'repeticiones', 'descanso_seg'])),
        ]);
        $rutina->load('ejercicios.ejercicio');
        $rutina->update(['minutos' => $rutina->estimarMinutos()]);

        return redirect()->route('rutinas.show', $rutina)
            ->with('estado', "Agregamos {$ejercicio->nombre} a {$rutina->nombre}.");
    }
}

<?php

namespace Tests\Feature;

use App\Models\Ejercicio;
use App\Models\Rutina;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Database\Seeders\EjercicioSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Tests del editor de rutinas (crear, editar, ordenar, agregar ejercicios de
 * la biblioteca o de wger) y del buscador que usa (GET /ejercicios/buscar).
 *
 * El índice de wger se reemplaza por uno chico escrito en cada test y las
 * llamadas a la API, por Http::fake(): no dependen de internet.
 */
class EditorRutinaTest extends TestCase
{
    use RefreshDatabase;

    private string $indice;

    protected function setUp(): void
    {
        parent::setUp();

        $this->indice = tempnam(sys_get_temp_dir(), 'wger');
        file_put_contents($this->indice, json_encode([
            ['id' => 73, 'nombre' => 'Press de banca', 'nombre_en' => 'Bench Press', 'categoria' => 'Pecho', 'equipo' => 'Barra · Banco', 'imagen' => 'https://wger.de/media/banca.png.200x200_q85.png', 'en_espanol' => true],
            ['id' => 91, 'nombre' => 'Crunches', 'nombre_en' => null, 'categoria' => 'Abdominales', 'equipo' => 'Peso corporal', 'imagen' => null, 'en_espanol' => false],
        ]));
        config(['gogym.wger.indice' => $this->indice]);
    }

    protected function tearDown(): void
    {
        @unlink($this->indice);
        parent::tearDown();
    }

    /** Ficha de wger en la forma real de /exerciseinfo/{id}/. */
    private function fichaWger(): array
    {
        return [
            'id' => 73,
            'category' => ['name' => 'Chest'],
            'muscles' => [['name' => 'Pectoralis major', 'name_en' => 'Chest']],
            'muscles_secondary' => [['name' => 'Triceps brachii', 'name_en' => 'Triceps']],
            'equipment' => [['name' => 'Barbell'], ['name' => 'Bench']],
            'images' => [
                ['image' => 'https://wger.de/media/banca-2.png', 'is_main' => false],
                ['image' => 'https://wger.de/media/banca-1.png', 'is_main' => true],
            ],
            'translations' => [
                ['language' => 2, 'name' => 'Bench Press', 'description' => ''],
                ['language' => 4, 'name' => 'Press de banca', 'description' => '<p>Clásico de pecho.</p><ol><li>Acuéstate en el banco</li><li>Baja la barra al pecho</li></ol>'],
            ],
        ];
    }

    /** Una fila del formulario con los valores por defecto. */
    private function fila(array $datos): array
    {
        return $datos + ['series' => 3, 'repeticiones' => 10, 'descanso_seg' => 90];
    }

    // ===================== Crear =====================

    public function test_nueva_abre_el_editor_vacio(): void
    {
        $this->actingAs(User::factory()->create())->get(route('rutinas.nueva'))
            ->assertOk()
            ->assertSee('Nueva rutina')
            ->assertSee('Crear rutina')
            ->assertViewHas('filas', []);
    }

    public function test_nueva_con_ejercicio_empieza_con_ese_ejercicio(): void
    {
        $this->seed(EjercicioSeeder::class);

        $this->actingAs(User::factory()->create())->get(route('rutinas.nueva', ['ejercicio' => 'plank']))
            ->assertOk()
            ->assertViewHas('filas', fn (array $filas) => count($filas) === 1 && $filas[0]['ejercicio_id'] === 'plank' && $filas[0]['series'] === 3);
    }

    public function test_nueva_con_wger_empieza_con_ese_ejercicio(): void
    {
        $this->actingAs(User::factory()->create())->get(route('rutinas.nueva', ['wger' => 73]))
            ->assertOk()
            ->assertViewHas('filas', fn (array $filas) => $filas[0]['wger_id'] === 73 && $filas[0]['nombre'] === 'Press de banca');
    }

    public function test_crear_guarda_la_rutina_con_sus_ejercicios_en_orden(): void
    {
        $this->seed(EjercicioSeeder::class);
        $user = User::factory()->create();

        $respuesta = $this->actingAs($user)->post(route('rutinas.crear'), [
            'nombre' => 'Mi full body',
            'ejercicios' => [
                $this->fila(['ejercicio_id' => 'plank', 'repeticiones' => 0, 'carga' => '45 s']),
                $this->fila(['ejercicio_id' => 'lateral-raise', 'series' => 4, 'repeticiones' => 12]),
            ],
        ]);

        $rutina = $user->rutinas()->with('ejercicios')->sole();
        $respuesta->assertRedirect(route('rutinas.show', $rutina))
            ->assertSessionHas('estado', 'Creamos Mi full body. Ya está en tu rotación.');

        $this->assertSame(['plank', 'lateral-raise'], $rutina->ejercicios->pluck('ejercicio_id')->all());
        $this->assertSame('3 series · 45 s', $rutina->ejercicios[0]->resumen);
        $this->assertSame('4 × 12', $rutina->ejercicios[1]->resumen);
        $this->assertSame('Fuerza', $rutina->categoria);
        // Los minutos salen de las series, repeticiones y descansos.
        $this->assertSame($rutina->estimarMinutos(), $rutina->minutos);
        $this->assertGreaterThan(0, $rutina->minutos);
    }

    public function test_crear_respeta_el_orden_aunque_mezcle_wger_y_biblioteca(): void
    {
        $this->seed(EjercicioSeeder::class);
        $user = User::factory()->create();
        Http::fake(['wger.de/api/v2/exerciseinfo/73/' => Http::response($this->fichaWger())]);

        $this->actingAs($user)->post(route('rutinas.crear'), [
            'nombre' => 'Mezcla',
            'ejercicios' => [
                $this->fila(['wger_id' => 73]),
                $this->fila(['ejercicio_id' => 'plank']),
                $this->fila(['wger_id' => 73, 'series' => 5]),
                $this->fila(['ejercicio_id' => 'lateral-raise']),
            ],
        ])->assertSessionHasNoErrors();

        $rutina = $user->rutinas()->with('ejercicios')->sole();
        $this->assertSame(['wger-73', 'plank', 'wger-73', 'lateral-raise'], $rutina->ejercicios->pluck('ejercicio_id')->all());
        $this->assertSame(5, $rutina->ejercicios[2]->series);
    }

    public function test_crear_pide_al_menos_un_ejercicio(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('rutinas.crear'), ['nombre' => 'Vacía'])
            ->assertSessionHasErrors(['ejercicios' => 'Agrega al menos un ejercicio a la rutina.']);

        $this->assertSame(0, $user->rutinas()->count());
    }

    public function test_crear_rechaza_un_ejercicio_que_no_existe(): void
    {
        $this->seed(EjercicioSeeder::class);

        $this->actingAs(User::factory()->create())->post(route('rutinas.crear'), [
            'nombre' => 'Rara',
            'ejercicios' => [$this->fila(['ejercicio_id' => 'no-existe'])],
        ])->assertSessionHasErrors('ejercicios.0.ejercicio_id');
    }

    public function test_con_errores_el_editor_vuelve_con_lo_enviado(): void
    {
        $this->seed(EjercicioSeeder::class);
        $user = User::factory()->create();

        $this->actingAs($user)
            ->from(route('rutinas.nueva'))
            ->post(route('rutinas.crear'), [
                'nombre' => 'Pierna',
                'ejercicios' => [
                    $this->fila(['ejercicio_id' => 'plank']),
                    $this->fila(['wger_id' => 73, 'series' => 99]),
                ],
            ])
            ->assertRedirect(route('rutinas.nueva'));

        // Al volver, las dos filas siguen (en orden) y la segunda trae su error.
        $this->actingAs($user)->get(route('rutinas.nueva'))
            ->assertViewHas('filas', fn (array $filas) => count($filas) === 2
                && $filas[0]['ejercicio_id'] === 'plank' && $filas[0]['errores'] === []
                && $filas[1]['wger_id'] === 73 && (int) $filas[1]['series'] === 99
                && count($filas[1]['errores']) === 1);
    }

    // ===================== Editar =====================

    public function test_si_se_quitaron_todos_y_falla_otra_cosa_vuelve_vacia(): void
    {
        $this->seed(DemoSeeder::class);
        $rutina = Rutina::where('nombre', 'Push A')->firstOrFail();

        $this->actingAs($rutina->user)
            ->from(route('rutinas.editar', $rutina))
            ->put(route('rutinas.actualizar', $rutina), ['nombre' => ''])
            ->assertSessionHasErrors('nombre');

        $this->actingAs($rutina->user)->get(route('rutinas.editar', $rutina))->assertViewHas('filas', []);
        // Y nada se borró: el envío falló.
        $this->assertGreaterThan(0, $rutina->ejercicios()->count());
    }

    public function test_editar_reordena_y_agrega_de_la_biblioteca(): void
    {
        $this->seed(DemoSeeder::class);
        $rutina = Rutina::where('nombre', 'Push A')->with('ejercicios')->firstOrFail();
        $ids = $rutina->ejercicios->pluck('id')->all();

        $filas = $rutina->ejercicios->reverse()->map(fn ($e) => $this->fila(['id' => $e->id]))->values()->all();
        $filas[] = $this->fila(['ejercicio_id' => 'plank']);

        $this->actingAs($rutina->user)
            ->put(route('rutinas.actualizar', $rutina), ['nombre' => 'Push A', 'ejercicios' => $filas])
            ->assertRedirect(route('rutinas.show', $rutina));

        $ahora = $rutina->ejercicios()->get();
        $this->assertSame([...array_reverse($ids)], $ahora->take(count($ids))->pluck('id')->all());
        $this->assertSame('plank', $ahora->last()->ejercicio_id);
        $this->assertSame(range(0, count($ids)), $ahora->pluck('orden')->all());
    }

    public function test_editar_agrega_de_wger_y_lo_copia_a_la_app(): void
    {
        $this->seed(DemoSeeder::class);
        $rutina = Rutina::where('nombre', 'Push A')->with('ejercicios')->firstOrFail();
        Http::fake(['wger.de/api/v2/exerciseinfo/73/' => Http::response($this->fichaWger())]);

        $filas = $rutina->ejercicios->map(fn ($e) => $this->fila(['id' => $e->id]))->all();
        $filas[] = $this->fila(['wger_id' => 73]);

        $this->actingAs($rutina->user)
            ->put(route('rutinas.actualizar', $rutina), ['nombre' => 'Push A', 'ejercicios' => $filas])
            ->assertRedirect(route('rutinas.show', $rutina));

        $copiado = Ejercicio::findOrFail('wger-73');
        $this->assertSame('Press de banca', $copiado->nombre);
        $this->assertSame('Pecho', $copiado->grupo);
        $this->assertSame('Barra', $copiado->equipo);
        $this->assertSame(['Acuéstate en el banco', 'Baja la barra al pecho'], $copiado->instrucciones);
        $this->assertSame('Clásico de pecho.', $copiado->descripcion);
        $this->assertSame(['Tríceps'], $copiado->musculos_secundarios);
        $this->assertSame('https://wger.de/media/banca-1.png', $copiado->url_imagen);
        $this->assertSame('https://wger.de/media/banca-2.png', $copiado->url_imagen_final);
        $this->assertTrue($copiado->es_wger);
        $this->assertSame('wger-73', $rutina->ejercicios()->get()->last()->ejercicio_id);

        // La segunda vez no vuelve a llamar a wger: ya está copiado.
        $this->actingAs($rutina->user)->post(route('ejercicios.wger.agregar', 73), ['rutina_id' => $rutina->id]);
        Http::assertSentCount(1);
    }

    public function test_si_wger_no_responde_usa_el_indice_local(): void
    {
        $this->seed(DemoSeeder::class);
        $rutina = Rutina::where('nombre', 'Push A')->firstOrFail();
        Http::fake(['wger.de/*' => Http::response('', 503)]);

        $this->actingAs($rutina->user)
            ->put(route('rutinas.actualizar', $rutina), ['nombre' => 'Push A', 'ejercicios' => [$this->fila(['wger_id' => 91])]])
            ->assertRedirect(route('rutinas.show', $rutina));

        $copiado = Ejercicio::findOrFail('wger-91');
        $this->assertSame('Crunches', $copiado->nombre);
        $this->assertSame('Core', $copiado->grupo);
        $this->assertSame('Sin equipo', $copiado->equipo);
        $this->assertSame(['wger-91'], $rutina->ejercicios()->pluck('ejercicio_id')->all());
    }

    public function test_un_ejercicio_de_wger_que_no_existe_da_error_en_su_fila(): void
    {
        $this->seed(DemoSeeder::class);
        $rutina = Rutina::where('nombre', 'Push A')->firstOrFail();
        $antes = $rutina->ejercicios()->count();
        Http::fake(['wger.de/*' => Http::response(['detail' => 'Not found.'], 404)]);

        $this->actingAs($rutina->user)
            ->put(route('rutinas.actualizar', $rutina), ['nombre' => 'Push A', 'ejercicios' => [$this->fila(['wger_id' => 999999])]])
            ->assertSessionHasErrors('ejercicios.0.wger_id');

        // No se guardó nada: la rutina sigue como estaba.
        $this->assertSame($antes, $rutina->ejercicios()->count());
    }

    public function test_el_id_de_una_fila_de_otra_rutina_se_ignora(): void
    {
        $this->seed(DemoSeeder::class);
        $push = Rutina::where('nombre', 'Push A')->with('ejercicios')->firstOrFail();
        $ajena = User::factory()->create()->rutinas()->create(['nombre' => 'Ajena']);
        $filaAjena = $ajena->ejercicios()->create(['ejercicio_id' => 'plank', 'series' => 3, 'repeticiones' => 10, 'descanso_seg' => 60]);

        $this->actingAs($push->user)->put(route('rutinas.actualizar', $push), [
            'nombre' => 'Push A',
            'ejercicios' => [$this->fila(['id' => $filaAjena->id, 'series' => 9])],
        ]);

        // La fila ajena no se tocó ni pasó a esta rutina.
        $this->assertSame(3, $filaAjena->fresh()->series);
        $this->assertSame($ajena->id, $filaAjena->fresh()->rutina_id);
    }

    public function test_editar_con_agregar_abre_el_buscador(): void
    {
        $this->seed(DemoSeeder::class);
        $rutina = Rutina::where('nombre', 'Push A')->firstOrFail();

        $this->actingAs($rutina->user)->get(route('rutinas.editar', ['rutina' => $rutina, 'agregar' => 1]))
            ->assertOk()
            ->assertViewHas('abrirBuscador', true)
            ->assertSee('Agregar ejercicios');
    }

    public function test_el_detalle_enlaza_a_agregar_ejercicio(): void
    {
        $this->seed(DemoSeeder::class);
        $rutina = Rutina::where('nombre', 'Push A')->firstOrFail();

        $this->actingAs($rutina->user)->get(route('rutinas.show', $rutina))
            ->assertSee(route('rutinas.editar', ['rutina' => $rutina, 'agregar' => 1]), false);
    }

    // ===================== Agregar desde Explorar en wger =====================

    public function test_agregar_desde_wger_copia_y_suma_al_final(): void
    {
        $this->seed(DemoSeeder::class);
        $rutina = Rutina::where('nombre', 'Push A')->firstOrFail();
        Http::fake(['wger.de/api/v2/exerciseinfo/73/' => Http::response($this->fichaWger())]);

        $this->actingAs($rutina->user)
            ->post(route('ejercicios.wger.agregar', 73), ['rutina_id' => $rutina->id])
            ->assertRedirect(route('rutinas.show', $rutina))
            ->assertSessionHas('estado', 'Agregamos Press de banca a Push A.');

        $this->assertSame('wger-73', $rutina->ejercicios()->get()->last()->ejercicio_id);
    }

    public function test_agregar_desde_wger_a_rutina_ajena_falla(): void
    {
        $this->seed(DemoSeeder::class);
        $rutina = Rutina::firstOrFail();
        Http::fake();

        $this->actingAs(User::factory()->create())
            ->post(route('ejercicios.wger.agregar', 73), ['rutina_id' => $rutina->id])
            ->assertSessionHasErrors('rutina_id');

        Http::assertNothingSent();
        $this->assertNull(Ejercicio::find('wger-73'));
    }

    // ===================== Buscador (JSON) =====================

    public function test_buscar_en_la_biblioteca_por_palabras(): void
    {
        $this->seed(EjercicioSeeder::class);

        $resultados = $this->actingAs(User::factory()->create())
            ->getJson(route('ejercicios.buscar', ['q' => 'lateral elevacion']))
            ->assertOk()
            ->json('resultados');

        $this->assertContains('lateral-raise', array_column($resultados, 'clave'));
        foreach ($resultados as $r) {
            $this->assertStringContainsString('lateral', Ejercicio::normalizar($r['nombre']));
        }
    }

    public function test_buscar_en_la_biblioteca_filtra_por_grupo_y_no_muestra_copias_de_wger(): void
    {
        $this->seed(EjercicioSeeder::class);
        Ejercicio::create(['id' => 'wger-5', 'nombre' => 'Plancha wger', 'nombre_orden' => 'plancha wger', 'grupo' => 'Core', 'categoria' => 'Fuerza', 'nivel' => 'Todos los niveles', 'equipo' => 'Sin equipo', 'musculos' => [], 'musculos_secundarios' => [], 'met' => 5, 'instrucciones' => [], 'consejos' => []]);

        $resultados = $this->actingAs(User::factory()->create())
            ->getJson(route('ejercicios.buscar', ['q' => 'plancha', 'grupo' => 'Core']))
            ->json('resultados');

        $this->assertNotEmpty($resultados);
        $this->assertNotContains('wger-5', array_column($resultados, 'clave'));
        $this->assertTrue(collect($resultados)->every(fn ($r) => str_starts_with($r['detalle'], 'Core')));
    }

    public function test_buscar_en_wger_usa_el_indice_y_encuentra_en_ingles(): void
    {
        Http::fake();

        $this->actingAs(User::factory()->create())
            ->getJson(route('ejercicios.buscar', ['fuente' => 'wger', 'q' => 'bench']))
            ->assertOk()
            ->assertJsonPath('resultados.0.clave', 'wger-73')
            ->assertJsonPath('resultados.0.wger_id', 73)
            ->assertJsonPath('resultados.0.nombre', 'Press de banca')
            ->assertJsonPath('resultados.0.detalle', 'Pecho · Barra · Banco')
            ->assertJsonCount(1, 'resultados');

        $this->actingAs(User::factory()->create())
            ->getJson(route('ejercicios.buscar', ['fuente' => 'wger', 'grupo' => 'Abdominales']))
            ->assertJsonPath('resultados.0.nombre', 'Crunches')
            ->assertJsonPath('resultados.0.ingles', true);

        // Buscar no llama a la API: todo sale del índice local.
        Http::assertNothingSent();
    }

    public function test_la_biblioteca_no_lista_las_copias_de_wger(): void
    {
        $this->seed(EjercicioSeeder::class);
        Ejercicio::create(['id' => 'wger-5', 'nombre' => 'Zz de wger', 'nombre_orden' => 'zz de wger', 'grupo' => 'Core', 'categoria' => 'Fuerza', 'nivel' => 'Todos los niveles', 'equipo' => 'Sin equipo', 'musculos' => [], 'musculos_secundarios' => [], 'met' => 5, 'instrucciones' => [], 'consejos' => []]);

        $this->actingAs(User::factory()->create())->get(route('ejercicios.index', ['q' => 'zz de wger']))
            ->assertOk()
            ->assertDontSee('Zz de wger');

        // Pero su ficha sí existe, con la atribución a wger.
        $this->get(route('ejercicios.show', 'wger-5'))->assertOk()->assertSee('wger.de');
    }
}

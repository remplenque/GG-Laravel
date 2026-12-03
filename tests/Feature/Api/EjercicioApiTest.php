<?php

namespace Tests\Feature\Api;

use App\Models\Ejercicio;
use App\Models\User;
use Database\Seeders\EjercicioSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** API v1: biblioteca, buscador y ficha de ejercicios. */
class EjercicioApiTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(EjercicioSeeder::class);
        Sanctum::actingAs($this->user = User::factory()->create());
    }

    public function test_la_biblioteca_viene_paginada_y_sin_copias_de_wger(): void
    {
        Ejercicio::create([
            'id' => 'wger-73', 'nombre' => 'Aaa copia de wger', 'grupo' => 'Pecho', 'categoria' => 'Fuerza',
            'nivel' => 'Todos los niveles', 'equipo' => 'Barra', 'musculos' => [], 'musculos_secundarios' => [],
            'met' => 5, 'instrucciones' => [], 'consejos' => [], 'nombre_orden' => 'aaa copia de wger',
        ]);

        $respuesta = $this->getJson('/api/v1/ejercicios')
            ->assertOk()
            ->assertJsonStructure(['data' => [['id', 'nombre', 'grupo', 'imagen']], 'links', 'meta' => ['current_page', 'last_page', 'total']]);

        $this->assertSame(Ejercicio::catalogo()->count(), $respuesta->json('meta.total'));
        $this->assertNotContains('wger-73', array_column($respuesta->json('data'), 'id'));
    }

    public function test_filtra_por_texto_y_grupo(): void
    {
        $respuesta = $this->getJson('/api/v1/ejercicios?q=plancha&grupo=Core')->assertOk();

        $this->assertNotEmpty($respuesta->json('data'));
        foreach ($respuesta->json('data') as $ejercicio) {
            $this->assertSame('Core', $ejercicio['grupo']);
            $this->assertStringContainsStringIgnoringCase('plancha', $ejercicio['nombre']);
        }
    }

    public function test_grupos_para_los_filtros(): void
    {
        $this->getJson('/api/v1/ejercicios/grupos')
            ->assertOk()
            ->assertJsonFragment(['Core'])
            ->assertJsonStructure(['biblioteca', 'wger']);
    }

    public function test_el_buscador_del_editor(): void
    {
        $this->getJson('/api/v1/ejercicios/buscar?q=press+banca')
            ->assertOk()
            ->assertJsonStructure(['resultados' => [['clave', 'ejercicio_id', 'wger_id', 'nombre', 'detalle', 'imagen', 'ingles']], 'hay_mas']);

        $this->getJson('/api/v1/ejercicios/buscar?fuente=otra')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('fuente');
    }

    public function test_la_ficha_trae_los_pasos_y_las_marcas_de_la_cuenta(): void
    {
        $otra = User::factory()->create();
        $sesion = $otra->entrenamientos()->create(['nombre' => 'Ajena', 'inicio' => now(), 'fin' => now()->addHour()]);
        $sesion->series()->create(['ejercicio_id' => 'bench-press', 'orden' => 0, 'numero' => 1, 'kg' => 200, 'reps' => 1]);

        $this->getJson('/api/v1/ejercicios/bench-press')
            ->assertOk()
            ->assertJsonPath('data.id', 'bench-press')
            ->assertJsonStructure(['data' => ['instrucciones', 'consejos', 'musculos', 'descripcion']])
            ->assertJsonPath('marcas.mejor', null);

        $mia = $this->user->entrenamientos()->create(['nombre' => 'Mía', 'inicio' => now(), 'fin' => now()->addHour()]);
        $mia->series()->create(['ejercicio_id' => 'bench-press', 'orden' => 0, 'numero' => 1, 'kg' => 60, 'reps' => 8]);

        $this->getJson('/api/v1/ejercicios/bench-press')
            ->assertJsonPath('marcas.mejor', ['kg' => 60, 'reps' => 8])
            ->assertJsonPath('marcas.ultima_vez', ['kg' => 60, 'reps' => 8]);
    }

    public function test_un_ejercicio_que_no_existe_da_404(): void
    {
        $this->getJson('/api/v1/ejercicios/no-existe')->assertNotFound();
    }
}

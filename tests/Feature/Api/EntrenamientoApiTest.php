<?php

namespace Tests\Feature\Api;

use App\Models\Entrenamiento;
use App\Models\Rutina;
use App\Models\User;
use Database\Seeders\EjercicioSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** API v1: historial de entrenamientos, registrar, editar y borrar. */
class EntrenamientoApiTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Rutina $rutina;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(EjercicioSeeder::class);
        Sanctum::actingAs($this->user = User::factory()->create());

        $this->rutina = $this->user->rutinas()->create(['nombre' => 'Torso']);
        $this->rutina->ejercicios()->create(['ejercicio_id' => 'bench-press', 'orden' => 0, 'series' => 2, 'repeticiones' => 8, 'descanso_seg' => 90]);
        $this->rutina->ejercicios()->create(['ejercicio_id' => 'plank', 'orden' => 1, 'series' => 3, 'repeticiones' => 0, 'descanso_seg' => 60]);
    }

    private function datos(array $cambios = []): array
    {
        return array_merge([
            'rutina_id' => $this->rutina->id,
            'nombre' => 'Torso',
            'inicio' => '2026-12-01 18:00',
            'duracion' => 50,
            'ejercicios' => [
                ['ejercicio_id' => 'bench-press', 'series' => [['kg' => 60, 'reps' => 8], ['kg' => 60, 'reps' => 7]]],
                ['ejercicio_id' => 'plank', 'series' => [['reps' => 45], ['kg' => '', 'reps' => '']]],
            ],
        ], $cambios);
    }

    public function test_plantilla_desde_una_rutina(): void
    {
        $this->getJson("/api/v1/entrenamientos/plantilla?rutina_id={$this->rutina->id}")
            ->assertOk()
            ->assertJsonPath('nombre', 'Torso')
            ->assertJsonPath('rutina.id', $this->rutina->id)
            ->assertJsonCount(2, 'ejercicios')
            ->assertJsonCount(2, 'ejercicios.0.series')
            ->assertJsonPath('ejercicios.0.series.0.reps', 8)
            ->assertJsonPath('marcas_previas', []);
    }

    public function test_plantilla_de_una_rutina_ajena_da_404(): void
    {
        $ajena = User::factory()->create()->rutinas()->create(['nombre' => 'Ajena']);

        $this->getJson("/api/v1/entrenamientos/plantilla?rutina_id={$ajena->id}")->assertNotFound();
    }

    public function test_registrar_guarda_las_series_con_reps_y_avisa_los_records(): void
    {
        $this->postJson('/api/v1/entrenamientos', $this->datos())
            ->assertCreated()
            ->assertJsonPath('data.duracion_minutos', 50)
            ->assertJsonCount(3, 'data.series')
            ->assertJsonPath('records', [])
            ->assertJsonPath('resumen', '3 series · 900 kg de volumen');

        $datos = $this->datos(['inicio' => '2026-12-03 18:00']);
        $datos['ejercicios'][0]['series'][0]['kg'] = 65;

        $this->postJson('/api/v1/entrenamientos', $datos)
            ->assertCreated()
            ->assertJsonCount(1, 'records');

        $this->getJson("/api/v1/entrenamientos/plantilla?rutina_id={$this->rutina->id}")
            ->assertJsonPath('marcas_previas.bench-press.series.0.kg', 65);
    }

    public function test_registrar_con_ejercicios_que_no_son_de_la_rutina_no_pasa(): void
    {
        $datos = $this->datos();
        $datos['ejercicios'][1]['ejercicio_id'] = 'push-up';

        $this->postJson('/api/v1/entrenamientos', $datos)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('ejercicios');
    }

    public function test_listar_ver_editar_y_borrar(): void
    {
        $id = $this->postJson('/api/v1/entrenamientos', $this->datos())->json('data.id');

        $this->getJson('/api/v1/entrenamientos')
            ->assertOk()
            ->assertJsonPath('data.0.id', $id)
            ->assertJsonPath('meta.total', 1);

        $this->getJson("/api/v1/entrenamientos/{$id}")->assertOk()->assertJsonPath('data.nombre', 'Torso');

        $this->putJson("/api/v1/entrenamientos/{$id}", $this->datos(['nombre' => 'Torso pesado', 'duracion' => 70]))
            ->assertOk()
            ->assertJsonPath('data.nombre', 'Torso pesado')
            ->assertJsonPath('data.duracion_minutos', 70);

        $this->deleteJson("/api/v1/entrenamientos/{$id}")->assertNoContent();
        $this->assertSame(0, Entrenamiento::count());
    }

    public function test_no_se_toca_una_sesion_ajena(): void
    {
        $ajena = User::factory()->create()->entrenamientos()->create(['nombre' => 'Ajena', 'inicio' => now(), 'fin' => now()]);

        $this->getJson("/api/v1/entrenamientos/{$ajena->id}")->assertForbidden();
        $this->putJson("/api/v1/entrenamientos/{$ajena->id}", $this->datos(['rutina_id' => null]))->assertForbidden();
        $this->deleteJson("/api/v1/entrenamientos/{$ajena->id}")->assertForbidden();
        $this->assertModelExists($ajena);
    }
}

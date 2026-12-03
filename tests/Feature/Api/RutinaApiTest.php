<?php

namespace Tests\Feature\Api;

use App\Models\Rutina;
use App\Models\User;
use Database\Seeders\EjercicioSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * API v1: rutinas (CRUD, agregar ejercicio y propuesta del coach). La
 * lógica es la misma de la web (EdicionRutina); aquí se revisa el contrato
 * JSON y los permisos.
 */
class RutinaApiTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private string $indice;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(EjercicioSeeder::class);
        Sanctum::actingAs($this->user = User::factory()->create());

        $this->indice = tempnam(sys_get_temp_dir(), 'wger');
        file_put_contents($this->indice, json_encode([
            ['id' => 73, 'nombre' => 'Press de banca', 'nombre_en' => 'Bench Press', 'categoria' => 'Pecho', 'equipo' => 'Barra', 'imagen' => null, 'en_espanol' => true],
        ]));
        config(['gogym.wger.indice' => $this->indice]);
    }

    protected function tearDown(): void
    {
        @unlink($this->indice);
        parent::tearDown();
    }

    private function fila(array $datos): array
    {
        return $datos + ['series' => 3, 'repeticiones' => 10, 'descanso_seg' => 90];
    }

    private function rutina(string $nombre = 'Torso', array $ejercicios = ['plank', 'push-up'], ?User $de = null): Rutina
    {
        $rutina = ($de ?? $this->user)->rutinas()->create(['nombre' => $nombre]);
        foreach ($ejercicios as $orden => $id) {
            $rutina->ejercicios()->create(['ejercicio_id' => $id, 'orden' => $orden, 'series' => 3, 'repeticiones' => 10, 'descanso_seg' => 60]);
        }

        return $rutina;
    }

    public function test_lista_las_rutinas_con_la_que_toca(): void
    {
        $torso = $this->rutina('Torso');
        $this->rutina('Pierna', ['lateral-raise']);
        $this->rutina('Ajena', ['plank'], User::factory()->create());

        $this->getJson('/api/v1/rutinas')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('siguiente_id', $torso->id)
            ->assertJsonPath('data.0.ejercicios.0.ejercicio.id', 'plank')
            ->assertJsonPath('data.0.ejercicios.1.resumen', '3 × 10');
    }

    public function test_crear_con_ejercicios_de_la_biblioteca_y_de_wger(): void
    {
        Http::fake(['wger.de/*' => Http::response([], 500)]);

        $this->postJson('/api/v1/rutinas', [
            'nombre' => 'Empuje',
            'ejercicios' => [
                $this->fila(['wger_id' => 73]),
                $this->fila(['ejercicio_id' => 'push-up', 'carga' => '20 kg']),
            ],
        ])->assertCreated()
            ->assertJsonPath('data.nombre', 'Empuje')
            ->assertJsonPath('data.ejercicios.0.ejercicio_id', 'wger-73')
            ->assertJsonPath('data.ejercicios.0.ejercicio.es_wger', true)
            ->assertJsonPath('data.ejercicios.1.carga', '20 kg');
    }

    public function test_crear_sin_ejercicios_responde_422_con_el_mensaje(): void
    {
        $this->postJson('/api/v1/rutinas', ['nombre' => 'Vacía', 'ejercicios' => []])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('ejercicios');
    }

    public function test_actualizar_reordena_cambia_y_quita(): void
    {
        $rutina = $this->rutina('Torso', ['plank', 'push-up', 'lateral-raise']);
        [$plank, $flexion] = $rutina->ejercicios->all();

        $this->putJson("/api/v1/rutinas/{$rutina->id}", [
            'nombre' => 'Torso B',
            'ejercicios' => [
                $this->fila(['id' => $flexion->id, 'series' => 5]),
                $this->fila(['id' => $plank->id, 'repeticiones' => 0]),
            ],
        ])->assertOk()
            ->assertJsonPath('data.nombre', 'Torso B')
            ->assertJsonCount(2, 'data.ejercicios')
            ->assertJsonPath('data.ejercicios.0.ejercicio_id', 'push-up')
            ->assertJsonPath('data.ejercicios.0.series', 5)
            ->assertJsonPath('data.ejercicios.1.resumen', '3 series');
    }

    public function test_no_se_puede_ver_editar_ni_borrar_una_rutina_ajena(): void
    {
        $ajena = $this->rutina('Ajena', ['plank'], User::factory()->create());

        $this->getJson("/api/v1/rutinas/{$ajena->id}")
            ->assertForbidden()
            ->assertExactJson(['message' => 'No tienes permiso para hacer esto.']);
        $this->putJson("/api/v1/rutinas/{$ajena->id}", ['nombre' => 'Mía', 'ejercicios' => [$this->fila(['ejercicio_id' => 'plank'])]])
            ->assertForbidden();
        $this->deleteJson("/api/v1/rutinas/{$ajena->id}")->assertForbidden();
        $this->postJson("/api/v1/rutinas/{$ajena->id}/ejercicios", ['ejercicio_id' => 'plank'])->assertForbidden();

        $this->assertModelExists($ajena);
    }

    public function test_una_rutina_que_no_existe_da_404_sin_nombres_internos(): void
    {
        $this->getJson('/api/v1/rutinas/999')
            ->assertNotFound()
            ->assertExactJson(['message' => 'No encontramos lo que buscas.']);
    }

    public function test_borrar(): void
    {
        $rutina = $this->rutina();

        $this->deleteJson("/api/v1/rutinas/{$rutina->id}")->assertNoContent();

        $this->assertModelMissing($rutina);
    }

    public function test_agregar_un_ejercicio_al_final(): void
    {
        $rutina = $this->rutina('Torso', ['plank']);

        $this->postJson("/api/v1/rutinas/{$rutina->id}/ejercicios", ['ejercicio_id' => 'push-up'])
            ->assertOk()
            ->assertJsonCount(2, 'data.ejercicios')
            ->assertJsonPath('data.ejercicios.1.ejercicio_id', 'push-up')
            ->assertJsonPath('data.ejercicios.1.series', 3);

        $this->postJson("/api/v1/rutinas/{$rutina->id}/ejercicios", [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['ejercicio_id', 'wger_id']);
    }

    public function test_agregar_a_una_rutina_llena_avisa(): void
    {
        $rutina = $this->rutina('Larga', array_fill(0, 30, 'plank'));

        $this->postJson("/api/v1/rutinas/{$rutina->id}/ejercicios", ['ejercicio_id' => 'push-up'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('rutina_id');

        $this->assertSame(30, $rutina->ejercicios()->count());
    }

    public function test_el_coach_propone_y_se_guarda_la_propuesta(): void
    {
        $preferencias = [
            'objetivo' => 'Ganar músculo',
            'nivel' => 'Intermedio',
            'dias' => 3,
            'minutos' => 60,
            'equipamiento' => ['Barra', 'Mancuernas'],
        ];

        $respuesta = $this->postJson('/api/v1/rutinas/propuesta', $preferencias)
            ->assertOk()
            ->assertJsonCount(3, 'propuesta.dias')
            ->assertJsonPath('variante', 0);

        $primero = $respuesta->json('propuesta.dias.0.ejercicios.0.ejercicio_id');
        $this->assertSame($primero, $respuesta->json("ejercicios.{$primero}.id"));

        $this->postJson('/api/v1/rutinas/propuesta/guardar', [
            'preferencias' => $respuesta->json('preferencias'),
            'propuesta' => $respuesta->json('propuesta'),
        ])->assertCreated()->assertJsonCount(3, 'data');

        $this->assertSame(3, $this->user->rutinas()->count());
    }

    public function test_guardar_una_propuesta_alterada_no_pasa(): void
    {
        $preferencias = [
            'objetivo' => 'Ganar músculo',
            'nivel' => 'Principiante',
            'dias' => 2,
            'minutos' => 45,
            'equipamiento' => ['Solo peso corporal'],
        ];
        $propuesta = $this->postJson('/api/v1/rutinas/propuesta', $preferencias)->json('propuesta');

        // Un ejercicio con barra no está permitido para "Solo peso corporal".
        $propuesta['dias'][0]['ejercicios'][0]['ejercicio_id'] = 'bench-press';

        $this->postJson('/api/v1/rutinas/propuesta/guardar', [
            'preferencias' => $preferencias,
            'propuesta' => $propuesta,
        ])->assertUnprocessable()->assertJsonValidationErrors('dias.0.ejercicios.0.ejercicio_id');

        $this->assertSame(0, $this->user->rutinas()->count());
    }

    public function test_la_propuesta_valida_las_preferencias(): void
    {
        $this->postJson('/api/v1/rutinas/propuesta', ['objetivo' => 'Volar'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['objetivo', 'nivel', 'dias', 'minutos', 'equipamiento']);
    }
}

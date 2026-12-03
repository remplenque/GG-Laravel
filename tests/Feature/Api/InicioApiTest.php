<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Database\Seeders\EjercicioSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** API v1: la pantalla de Inicio. */
class InicioApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_cuenta_nueva(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/v1/inicio')
            ->assertOk()
            ->assertJsonPath('siguiente', null)
            ->assertJsonPath('sugerencia', null)
            ->assertJsonPath('perfil_incompleto', true)
            ->assertJsonPath('meta', 3)
            ->assertJsonCount(7, 'racha.dias')
            ->assertJsonPath('esta_semana.sesiones', 0);
    }

    public function test_con_rutinas_y_sesiones(): void
    {
        $this->seed(EjercicioSeeder::class);
        $user = User::factory()->create(['dias_entrenamiento' => [0, 2, 4], 'peso_kg' => 70]);
        $torso = $user->rutinas()->create(['nombre' => 'Torso']);
        $torso->ejercicios()->create(['ejercicio_id' => 'bench-press', 'orden' => 0, 'series' => 3, 'repeticiones' => 8, 'descanso_seg' => 90]);
        $pierna = $user->rutinas()->create(['nombre' => 'Pierna']);
        $pierna->ejercicios()->create(['ejercicio_id' => 'plank', 'orden' => 0, 'series' => 3, 'repeticiones' => 0, 'descanso_seg' => 60]);
        $sesion = $user->entrenamientos()->create(['rutina_id' => $torso->id, 'nombre' => 'Torso', 'inicio' => now()->subHour(), 'fin' => now()]);
        $sesion->series()->create(['ejercicio_id' => 'bench-press', 'orden' => 0, 'numero' => 1, 'kg' => 50, 'reps' => 10]);

        Sanctum::actingAs($user);

        $this->getJson('/api/v1/inicio')
            ->assertOk()
            ->assertJsonPath('siguiente.id', $pierna->id)
            ->assertJsonPath('esta_semana.sesiones', 1)
            ->assertJsonPath('esta_semana.volumen', 500)
            ->assertJsonPath('ultimas.0.volumen', 500)
            ->assertJsonPath('racha.actual', 1);

        $this->assertIsString($this->getJson('/api/v1/inicio')->json('sugerencia'));
    }
}

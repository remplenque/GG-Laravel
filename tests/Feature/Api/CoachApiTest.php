<?php

namespace Tests\Feature\Api;

use App\Ai\Agents\CoachAgent;
use App\Models\User;
use Database\Seeders\EjercicioSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** API v1: el chat con el coach, sin IA (reglas) y con IA (agente falso). */
class CoachApiTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(EjercicioSeeder::class);
        Sanctum::actingAs($this->user = User::factory()->create());
    }

    public function test_sin_ia_responde_y_recuerda_la_conversacion(): void
    {
        $this->getJson('/api/v1/coach')
            ->assertOk()
            ->assertJsonPath('mensajes', [])
            ->assertJsonStructure(['sugerencias']);

        $this->postJson('/api/v1/coach', ['pregunta' => '¿Cómo calentar antes de entrenar?'])
            ->assertOk()
            ->assertJsonCount(2, 'mensajes')
            ->assertJsonPath('mensajes.0.rol', 'usuario')
            ->assertJsonPath('mensajes.1.rol', 'coach');

        $this->getJson('/api/v1/coach')->assertJsonCount(2, 'mensajes');

        $this->deleteJson('/api/v1/coach')->assertNoContent();
        $this->getJson('/api/v1/coach')->assertJsonPath('mensajes', []);
    }

    public function test_la_pregunta_es_obligatoria_y_tiene_tope(): void
    {
        $this->postJson('/api/v1/coach', ['pregunta' => ''])->assertJsonValidationErrors('pregunta');
        $this->postJson('/api/v1/coach', ['pregunta' => str_repeat('a', 501)])->assertJsonValidationErrors('pregunta');
    }

    public function test_con_ia_guarda_la_conversacion_en_la_cuenta(): void
    {
        config(['ai.providers.groq.key' => 'clave-de-prueba']);
        CoachAgent::fake(['Primera respuesta.', 'Segunda respuesta.']);

        $this->postJson('/api/v1/coach', ['pregunta' => '¿Cuándo subo el peso?'])
            ->assertOk()
            ->assertJsonPath('mensajes.1.texto', 'Primera respuesta.');
        $this->postJson('/api/v1/coach', ['pregunta' => '¿Y el descanso?'])->assertOk();

        // Las dos preguntas siguen la misma conversación.
        $this->assertDatabaseCount('agent_conversations', 1);
        $this->getJson('/api/v1/coach')
            ->assertJsonCount(4, 'mensajes')
            ->assertJsonPath('mensajes.3.texto', 'Segunda respuesta.');

        $this->deleteJson('/api/v1/coach')->assertNoContent();
        $this->assertDatabaseCount('agent_conversations', 0);
        $this->assertDatabaseCount('agent_conversation_messages', 0);
    }

    public function test_no_ve_la_conversacion_de_otra_cuenta(): void
    {
        config(['ai.providers.groq.key' => 'clave-de-prueba']);
        CoachAgent::fake(['Respuesta privada.']);
        $this->postJson('/api/v1/coach', ['pregunta' => 'Hola'])->assertOk();

        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/v1/coach')->assertJsonPath('mensajes', []);
        $this->deleteJson('/api/v1/coach')->assertNoContent();
        $this->assertDatabaseCount('agent_conversations', 1);
    }
}

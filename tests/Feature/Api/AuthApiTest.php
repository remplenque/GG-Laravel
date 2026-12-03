<?php

namespace Tests\Feature\Api;

use App\Models\Rutina;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * API v1: registro, login con token, logout y la cuenta ("yo").
 */
class AuthApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_registro_crea_la_cuenta_y_entrega_un_token(): void
    {
        $respuesta = $this->postJson('/api/v1/auth/registro', [
            'name' => 'Ana',
            'email' => 'ana@example.com',
            'password' => 'una-clave-larga',
            'password_confirmation' => 'una-clave-larga',
            'dispositivo' => 'Pixel 9',
        ]);

        $respuesta->assertCreated()
            ->assertJsonPath('tipo', 'Bearer')
            ->assertJsonPath('usuario.email', 'ana@example.com')
            ->assertJsonPath('usuario.dias_entrenamiento', []);

        // Sanctum arma el token como "{id}|{prefijo}{secreto}".
        $this->assertMatchesRegularExpression('/^\d+\|gogym_\w{40}/', $respuesta->json('token'));
        $this->assertSame('Pixel 9', PersonalAccessToken::sole()->name);
    }

    public function test_registro_valida_los_campos(): void
    {
        User::factory()->create(['email' => 'ana@example.com']);

        $this->postJson('/api/v1/auth/registro', [
            'name' => '',
            'email' => 'ana@example.com',
            'password' => 'corta',
            'password_confirmation' => 'otra',
        ])->assertUnprocessable()->assertJsonValidationErrors(['name', 'email', 'password']);
    }

    public function test_login_con_el_token_se_usa_la_api(): void
    {
        User::factory()->create(['email' => 'ana@example.com', 'password' => 'una-clave-larga']);

        $token = $this->postJson('/api/v1/auth/login', [
            'email' => 'ana@example.com',
            'password' => 'una-clave-larga',
        ])->assertOk()->json('token');

        $this->withToken($token)->getJson('/api/v1/yo')
            ->assertOk()
            ->assertJsonPath('data.email', 'ana@example.com');
    }

    public function test_login_con_clave_incorrecta_no_dice_si_el_correo_existe(): void
    {
        User::factory()->create(['email' => 'ana@example.com', 'password' => 'una-clave-larga']);

        $existe = $this->postJson('/api/v1/auth/login', ['email' => 'ana@example.com', 'password' => 'mala'])
            ->assertUnprocessable()
            ->json('errors.email');
        $noExiste = $this->postJson('/api/v1/auth/login', ['email' => 'nadie@example.com', 'password' => 'mala'])
            ->assertUnprocessable()
            ->json('errors.email');

        $this->assertSame($existe, $noExiste);
    }

    public function test_login_limita_los_intentos_por_correo(): void
    {
        User::factory()->create(['email' => 'ana@example.com']);

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/login', ['email' => 'ana@example.com', 'password' => 'mala'])
                ->assertUnprocessable();
        }

        $this->postJson('/api/v1/auth/login', ['email' => 'ana@example.com', 'password' => 'mala'])
            ->assertTooManyRequests();
    }

    public function test_logout_anula_solo_ese_token(): void
    {
        $user = User::factory()->create();
        $celular = $user->createToken('celular')->plainTextToken;
        $notebook = $user->createToken('notebook')->plainTextToken;

        $this->withToken($celular)->postJson('/api/v1/auth/logout')->assertNoContent();

        $this->assertSame(['notebook'], $user->tokens()->pluck('name')->all());
        $this->app['auth']->forgetGuards();
        $this->withToken($celular)->getJson('/api/v1/yo')->assertUnauthorized();
        $this->withToken($notebook)->getJson('/api/v1/yo')->assertOk();
    }

    public function test_sin_token_responde_401_en_json(): void
    {
        $this->getJson('/api/v1/rutinas')
            ->assertUnauthorized()
            ->assertExactJson(['message' => 'Inicia sesión para continuar.']);

        // Aunque el cliente no pida JSON, la API no redirige al login.
        $this->get('/api/v1/rutinas')->assertUnauthorized();
    }

    public function test_un_token_vencido_no_sirve(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('viejo');
        $token->accessToken->forceFill(['created_at' => now()->subDays(91)])->save();

        $this->withToken($token->plainTextToken)->getJson('/api/v1/yo')->assertUnauthorized();
    }

    public function test_actualizar_los_datos_del_perfil(): void
    {
        Sanctum::actingAs($user = User::factory()->create());

        $this->putJson('/api/v1/yo', [
            'name' => 'Ana',
            'objetivo' => 'Ganar músculo',
            'nivel' => 'Intermedio',
            'peso_kg' => 62.5,
            'dias_entrenamiento' => ['4', 0, 2, 2],
            'hora_entrenamiento' => '07:30',
        ])->assertOk()
            ->assertJsonPath('data.dias_entrenamiento', [0, 2, 4])
            ->assertJsonPath('data.hora_entrenamiento', '07:30');

        $this->assertSame('Intermedio', $user->fresh()->nivel);

        $this->putJson('/api/v1/yo', ['name' => 'Ana', 'nivel' => 'Experto'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('nivel');
    }

    public function test_borrar_la_cuenta_pide_la_clave_y_borra_todo(): void
    {
        $user = User::factory()->create(['password' => 'una-clave-larga']);
        $user->rutinas()->create(['nombre' => 'Torso']);
        $token = $user->createToken('app')->plainTextToken;

        $this->withToken($token)->deleteJson('/api/v1/yo', ['password' => 'mala'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('password');

        $this->withToken($token)->deleteJson('/api/v1/yo', ['password' => 'una-clave-larga'])
            ->assertNoContent();

        $this->assertModelMissing($user);
        $this->assertSame(0, Rutina::count());
        $this->assertSame(0, PersonalAccessToken::count());
    }

    public function test_resumen_del_perfil(): void
    {
        Sanctum::actingAs(User::factory()->create(['dias_entrenamiento' => [0, 2, 4]]));

        $this->getJson('/api/v1/yo/resumen')
            ->assertOk()
            ->assertJsonCount(12, 'mapa')
            ->assertJsonCount(7, 'mapa.0')
            ->assertJsonCount(8, 'volumen_semanal')
            ->assertJsonCount(3, 'proximos')
            ->assertJsonPath('progreso.total', 0)
            ->assertJsonStructure(['proximos' => [['fecha', 'rutina']], 'marcas']);
    }

    public function test_opciones_de_los_formularios(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/v1/opciones')
            ->assertOk()
            ->assertJsonPath('max_ejercicios_rutina', 30)
            ->assertJsonFragment(['equipamiento' => array_keys(config('gogym.rutina_ia.equipamiento'))]);
    }

    public function test_cors_deja_pedir_la_api_desde_otro_origen(): void
    {
        $this->call('OPTIONS', '/api/v1/auth/login', server: [
            'HTTP_ORIGIN' => 'http://localhost:5173',
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
        ])->assertNoContent()->assertHeader('Access-Control-Allow-Origin', '*');
    }
}

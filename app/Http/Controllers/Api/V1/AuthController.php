<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\UsuarioResource;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/**
 * Entrar y salir desde la app (web en React o móvil).
 *
 * La API no usa cookies de sesión: al registrarse o entrar se entrega un
 * token de Sanctum, y la app lo manda en cada petición con la cabecera
 * "Authorization: Bearer <token>". Cada dispositivo tiene su propio token,
 * así cerrar sesión en uno no cierra los demás.
 */
class AuthController extends Controller
{
    /** POST /api/v1/auth/registro: crea la cuenta y entrega un token. */
    public function registro(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'apellido' => ['nullable', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class],
            'password' => ['required', 'confirmed', Password::defaults()],
            'dispositivo' => ['nullable', 'string', 'max:100'],
        ]);

        $user = User::create([
            'name' => $datos['name'],
            'apellido' => $datos['apellido'] ?? '',
            'email' => $datos['email'],
            'password' => Hash::make($datos['password']),
        ]);

        event(new Registered($user));

        return $this->conToken($user, $datos['dispositivo'] ?? null, 201);
    }

    /**
     * POST /api/v1/auth/login: revisa el correo y la contraseña y entrega un
     * token. El límite de intentos lo pone la ruta (throttle:api-auth).
     */
    public function login(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
            'dispositivo' => ['nullable', 'string', 'max:100'],
        ]);

        $user = User::query()->where('email', $datos['email'])->first();

        // El mismo mensaje si el correo no existe o si la contraseña no
        // calza: así no se puede averiguar qué correos tienen cuenta.
        if ($user === null || ! Hash::check($datos['password'], $user->password)) {
            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }

        return $this->conToken($user, $datos['dispositivo'] ?? null);
    }

    /** POST /api/v1/auth/logout: anula el token con que se hizo la petición. */
    public function logout(Request $request): Response
    {
        $request->user()->currentAccessToken()->delete();

        return response()->noContent();
    }

    private function conToken(User $user, ?string $dispositivo, int $estado = 200): JsonResponse
    {
        return response()->json([
            'token' => $user->createToken($dispositivo ?: 'app')->plainTextToken,
            'tipo' => 'Bearer',
            'usuario' => new UsuarioResource($user),
        ], $estado);
    }
}

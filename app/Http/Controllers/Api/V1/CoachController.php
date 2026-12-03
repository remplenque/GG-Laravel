<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Coach;
use App\Support\ProveedoresIa;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * El chat con el coach.
 *
 * Con IA configurada, la conversación la guarda laravel/ai en la base de
 * datos y la API siempre usa la más reciente de la cuenta. Sin IA (respuestas
 * por reglas, para desarrollo) el historial se guarda en la caché por cuenta,
 * porque la API no tiene sesión.
 */
class CoachController extends Controller
{
    /** Cuánto dura el historial del modo sin IA. */
    private const DIAS_HISTORIAL_LOCAL = 7;

    public function __construct(private Coach $coach, private ProveedoresIa $proveedores) {}

    /** GET /api/v1/coach: la conversación y las preguntas sugeridas. */
    public function index(Request $request): JsonResponse
    {
        return response()->json([
            'mensajes' => $this->mensajes($request->user()),
            'sugerencias' => $this->coach->sugerencias(),
        ]);
    }

    /**
     * POST /api/v1/coach {pregunta}: responde y devuelve los dos mensajes
     * nuevos (la pregunta y la respuesta). Si el proveedor de IA falla,
     * responde 503 y no se guarda nada.
     */
    public function preguntar(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'pregunta' => ['required', 'string', 'max:'.Coach::MAX_PREGUNTA],
        ]);

        $user = $request->user();
        $pregunta = trim($datos['pregunta']);
        $ejercicio = $this->coach->ejercicioMencionado($pregunta);
        $conIa = $this->proveedores->configurada();
        $historial = $conIa ? [] : $this->historialLocal($user);

        try {
            $respuesta = $this->coach->responder(
                $user,
                array_slice($historial, -Coach::MAX_HISTORIAL),
                $pregunta,
                $ejercicio,
                $conIa ? $this->coach->conversacionReciente($user) : null,
            );
        } catch (Throwable $error) {
            report($error);

            return response()->json([
                'message' => 'El coach no pudo responder ahora. Espera un momento y vuelve a intentarlo.',
            ], 503);
        }

        $nuevos = [
            ['rol' => 'usuario', 'texto' => $pregunta, 'ejercicio_id' => null],
            ['rol' => 'coach', 'texto' => $respuesta, 'ejercicio_id' => $ejercicio?->id],
        ];

        if (! $conIa) {
            Cache::put(
                $this->llave($user),
                array_slice([...$historial, ...$nuevos], -40),
                now()->addDays(self::DIAS_HISTORIAL_LOCAL),
            );
        }

        return response()->json(['mensajes' => $nuevos]);
    }

    /** DELETE /api/v1/coach: empieza una conversación nueva (borra la actual). */
    public function nueva(Request $request): Response
    {
        $user = $request->user();

        // Se borran todas: si quedara una más antigua, volvería a aparecer
        // como "la más reciente".
        while (($id = $this->coach->conversacionReciente($user)) !== null) {
            $this->coach->borrarConversacion($user, $id);
        }
        Cache::forget($this->llave($user));

        return response()->noContent();
    }

    /** @return list<array{rol: string, texto: string, ejercicio_id: ?string}> */
    private function mensajes(User $user): array
    {
        if (! $this->proveedores->configurada()) {
            return $this->historialLocal($user);
        }

        $id = $this->coach->conversacionReciente($user);

        return $id === null ? [] : ($this->coach->mensajesDe($user, $id) ?? []);
    }

    private function historialLocal(User $user): array
    {
        return Cache::get($this->llave($user), []);
    }

    private function llave(User $user): string
    {
        return "coach.api.{$user->id}";
    }
}

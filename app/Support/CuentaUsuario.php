<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Ai\Models\Conversation;

/**
 * Cambios a la cuenta que hacen igual la web (PerfilController) y la API
 * (Api\V1\PerfilController): guardar los datos del perfil y borrar la cuenta.
 */
class CuentaUsuario
{
    /** Guarda los datos del perfil. Ya vienen validados (ActualizarPerfilRequest). */
    public function actualizar(User $user, array $datos): User
    {
        $datos['apellido'] ??= '';

        // Los días llegan como texto desde los checkboxes ("0", "3"…): se
        // guardan como números, sin repetir y en orden de lunes a domingo.
        if (array_key_exists('dias_entrenamiento', $datos) || ! $user->exists) {
            $datos['dias_entrenamiento'] = collect($datos['dias_entrenamiento'] ?? [])
                ->map(fn ($dia) => (int) $dia)
                ->unique()
                ->sort()
                ->values()
                ->all();
        }

        $user->update($datos);

        return $user;
    }

    /**
     * Borra la cuenta y todo lo suyo: rutinas y entrenamientos caen en
     * cascada; las conversaciones del coach y los tokens de la API se borran
     * a mano porque laravel/ai y Sanctum no usan clave foránea.
     *
     * Google Play exige que la cuenta se pueda borrar desde la app y desde la
     * web: las dos llegan aquí.
     */
    public function borrar(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $conversaciones = Conversation::query()
                ->where('participant_type', Conversation::participantType($user))
                ->where('participant_id', Conversation::participantKey($user));

            DB::table(config('ai.conversations.tables.messages', 'agent_conversation_messages'))
                ->whereIn('conversation_id', (clone $conversaciones)->select('id'))
                ->delete();
            $conversaciones->delete();

            $user->tokens()->delete();
            $user->delete();
        });
    }
}

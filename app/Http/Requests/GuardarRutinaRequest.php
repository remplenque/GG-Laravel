<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Valida el editor de rutinas: "Nueva rutina" (POST /rutinas) y "Editar
 * rutina" (PUT /rutinas/{rutina}).
 *
 * Los ejercicios llegan como una lista EN ORDEN (el orden de la lista es el
 * de la rutina). Cada fila trae UNA de estas tres llaves:
 *   - id:           una fila que ya estaba en la rutina (rutina_ejercicios.id);
 *   - ejercicio_id: un ejercicio nuevo de la biblioteca ("barbell-bench-press");
 *   - wger_id:      un ejercicio nuevo de wger (se copia al guardar).
 * y sus valores: series, repeticiones, descanso_seg, carga y nota.
 *
 * Las filas que estaban y ya no vienen se quitan (RutinaController@actualizar).
 */
class GuardarRutinaRequest extends FormRequest
{
    /** Máximo de ejercicios por rutina (la sesión ya sería eterna). */
    public const MAX_EJERCICIOS = 30;

    /**
     * Crear: cualquier cuenta. Editar: solo el dueño (RutinaPolicy@update).
     * $this->route('rutina') es la rutina que Laravel buscó por la URL.
     */
    public function authorize(): bool
    {
        $rutina = $this->route('rutina');

        return $rutina === null || Gate::allows('update', $rutina);
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        $creando = $this->route('rutina') === null;

        return [
            'nombre' => ['required', 'string', 'max:40'],
            // Al crear hace falta al menos uno; al editar se puede dejar vacía.
            'ejercicios' => [$creando ? 'required' : 'nullable', 'array', 'max:'.self::MAX_EJERCICIOS],
            'ejercicios.*.id' => ['nullable', 'integer'],
            // required_without_all: si la fila no es una que ya estaba (id) ni
            // de wger (wger_id), tiene que traer un ejercicio de la biblioteca.
            'ejercicios.*.ejercicio_id' => [
                'nullable', 'string', 'required_without_all:ejercicios.*.id,ejercicios.*.wger_id',
                Rule::exists('ejercicios', 'id'),
            ],
            'ejercicios.*.wger_id' => ['nullable', 'integer', 'min:1'],
            'ejercicios.*.series' => ['required', 'integer', 'between:1,10'],
            // 0 = el ejercicio va por tiempo (la carga dice cuánto, p. ej. "60 s").
            'ejercicios.*.repeticiones' => ['required', 'integer', 'between:0,50'],
            'ejercicios.*.descanso_seg' => ['required', 'integer', 'between:0,600'],
            'ejercicios.*.carga' => ['nullable', 'string', 'max:20'],
            'ejercicios.*.nota' => ['nullable', 'string', 'max:200'],
        ];
    }

    /** Mensajes propios donde el genérico no se entiende. */
    public function messages(): array
    {
        return [
            'ejercicios.required' => 'Agrega al menos un ejercicio a la rutina.',
            'ejercicios.max' => 'Una rutina puede tener hasta :max ejercicios.',
            'ejercicios.*.ejercicio_id.required_without_all' => 'Elige un ejercicio.',
            'ejercicios.*.ejercicio_id.exists' => 'Ese ejercicio ya no está en la biblioteca.',
        ];
    }

    /** Nombres en español para los mensajes de error. */
    public function attributes(): array
    {
        return [
            'ejercicios.*.series' => 'series',
            'ejercicios.*.repeticiones' => 'repeticiones',
            'ejercicios.*.descanso_seg' => 'descanso',
            'ejercicios.*.carga' => 'carga',
            'ejercicios.*.nota' => 'nota',
        ];
    }
}

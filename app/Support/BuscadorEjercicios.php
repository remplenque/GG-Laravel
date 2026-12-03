<?php

namespace App\Support;

use App\Models\Ejercicio;

/**
 * El buscador de ejercicios para armar rutinas: la biblioteca (tabla
 * `ejercicios`, sin las copias de wger) o el índice local de wger.
 *
 * Lo usan el editor web (GET /ejercicios/buscar) y la API
 * (GET /api/v1/ejercicios/buscar), con la misma respuesta.
 *
 * Cada resultado trae "clave": el id que tendrá en la tabla `ejercicios`
 * ("barbell-bench-press" o "wger-73"), para saber cuáles ya están en la
 * rutina.
 */
class BuscadorEjercicios
{
    public const FUENTES = ['catalogo', 'wger'];

    public const LIMITE = 40;

    public function __construct(private Wger $wger) {}

    /**
     * @param  'catalogo'|'wger'  $fuente
     * @return array{resultados: list<array{clave: string, ejercicio_id: ?string, wger_id: ?int, nombre: string, detalle: string, imagen: ?string, ingles: bool}>, hay_mas: bool}
     */
    public function buscar(?string $texto, ?string $grupo, string $fuente = 'catalogo'): array
    {
        $limite = self::LIMITE;

        if (($fuente) === 'wger') {
            $resultados = $this->wger->buscar($texto ?? '', $grupo, $limite + 1)
                ->map(fn (array $e) => [
                    'clave' => Ejercicio::PREFIJO_WGER.$e['id'],
                    'ejercicio_id' => null,
                    'wger_id' => $e['id'],
                    'nombre' => $e['nombre'],
                    'detalle' => collect([$e['categoria'], $e['equipo']])->filter()->join(' · '),
                    'imagen' => $e['imagen'],
                    'ingles' => ! $e['en_espanol'],
                ]);
        } else {
            $resultados = Ejercicio::catalogo()
                ->buscar($texto)
                ->when($grupo, fn ($consulta, $grupo) => $consulta->where('grupo', $grupo))
                ->orderBy('nombre_orden')
                ->limit($limite + 1)
                ->get(['id', 'nombre', 'grupo', 'equipo', 'imagen'])
                ->map(fn (Ejercicio $e) => [
                    'clave' => $e->id,
                    'ejercicio_id' => $e->id,
                    'wger_id' => null,
                    'nombre' => $e->nombre,
                    'detalle' => collect([$e->grupo, $e->equipo])->filter()->join(' · '),
                    'imagen' => $e->url_imagen,
                    'ingles' => false,
                ]);
        }

        // Se pide uno de más solo para saber si hay más de los que se muestran.
        return [
            'resultados' => $resultados->take($limite)->values()->all(),
            'hay_mas' => $resultados->count() > $limite,
        ];
    }
}

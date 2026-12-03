<?php

namespace App\Http\Controllers;

use App\Models\Ejercicio;
use App\Support\BuscadorEjercicios;
use App\Support\FichaEjercicio;
use App\Support\Wger;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Biblioteca de ejercicios: el catálogo RepDB (601 ejercicios) y el detalle
 * de cada uno. El catálogo vive en la tabla `ejercicios` (lo carga
 * EjercicioSeeder desde database/data/ejercicios.json). Aparte, la sección
 * "Explorar en wger" lee la API pública de wger (App\Support\Wger).
 */
class EjercicioController extends Controller
{
    /**
     * GET /ejercicios (ejercicios.index): la lista del catálogo, con buscador
     * y filtro por grupo muscular. Los filtros llegan en la URL, por ejemplo
     * /ejercicios?q=press&grupo=Pecho.
     */
    public function index(Request $request): View
    {
        // Empieza una consulta sobre la tabla `ejercicios` (aún no va a la base de datos).
        // catalogo() deja fuera los ejercicios copiados de wger (Ejercicio::catalogo).
        $ejercicios = Ejercicio::catalogo()
            // Si viene ?q=, busca ese texto en el nombre: "press" encuentra
            // "Press de banca" y "Press militar", y "press banca" también
            // encuentra "Press de banca" (cada palabra, en cualquier orden).
            // Busca en nombre_orden (sin tildes ni mayúsculas), así "biceps",
            // "Bíceps" y "BICEPS" encuentran lo mismo (Ejercicio::buscar).
            ->buscar($request->query('q'))
            // Si viene ?grupo=, deja solo los de ese grupo muscular (Pecho, Espalda…).
            // Osea que si el usuario hace click en un chip de filtro, se queda solo con ese grupo.
            ->when($request->query('grupo'), fn ($consulta, $grupo) => $consulta->where('grupo', $grupo))
            // Ordena de la A a la Z sin importar mayúsculas ni tildes: usa
            // nombre_orden, que es el nombre en minúsculas y sin tildes.
            ->orderBy('nombre_orden')
            // Trae solo una página en vez de los 601; Laravel lee solo el ?page= de la URL.
            // Cuántos por página se define en config/gogym.php → 'max_ejercicios'.
            ->paginate(config('gogym.max_ejercicios'))
            // Mantiene q y grupo en los enlaces de las páginas, para no perder el filtro.
            ->withQueryString();

        // Abre resources/views/ejercicios/index.blade.php. Cada llave llega
        // a la vista como variable: 'ejercicios' se lee como $ejercicios, etc.
        return view('ejercicios.index', [
            // La página de ejercicios ya filtrada.
            'ejercicios' => $ejercicios,
            // Los grupos que existen en el catálogo, sin repetir (distinct),
            // para dibujar los chips del filtro.
            // pluck sirve para traer solo la columna 'grupo' de cada fila, en vez de todo el registro.
            'grupos' => Ejercicio::catalogo()->distinct()->orderBy('grupo')->pluck('grupo'),
            // Lo que escribió el usuario, para dejarlo en el buscador.
            'q' => $request->query('q'),
            // El grupo elegido, para marcar su chip como activo.
            'grupo' => $request->query('grupo'),
        ]);
    }

    /**
     * GET /ejercicios/wger (ejercicios.wger): "Explorar en wger".
     *
     * Wger $wger lo crea Laravel solo (inyección de dependencias). Si la API
     * no responde o responde con error, la vista muestra un aviso en vez de
     * caerse: la biblioteca principal (RepDB) sigue funcionando igual.
     * report() deja el error en storage/logs para poder revisarlo.
     */
    public function wger(Request $request, Wger $wger): View
    {
        try {
            $ejercicios = $wger->ejercicios();
            $error = false;
        } catch (ConnectionException|RequestException $e) {
            report($e);
            $ejercicios = collect();
            $error = true;
        }

        // ?categoria=Pecho filtra por categoría, como los chips de la biblioteca.
        $categoria = $request->query('categoria');

        return view('ejercicios.wger', [
            'ejercicios' => $categoria ? $ejercicios->where('categoria', $categoria)->values() : $ejercicios,
            // Las categorías que vinieron, sin repetir y en orden, para los chips.
            'categorias' => $ejercicios->pluck('categoria')->filter()->unique()->sort()->values(),
            'categoria' => $categoria,
            'error' => $error,
            // Para "Agregar a una rutina" en cada ejercicio: solo id y nombre.
            'rutinas' => $request->user()->rutinas()->get(['id', 'nombre']),
        ]);
    }

    /**
     * GET /ejercicios/buscar (ejercicios.buscar): el buscador del editor de
     * rutinas. Responde JSON (lo lee resources/js/modulos/editor-rutina.js):
     *
     *   ?fuente=catalogo (o sin fuente): la biblioteca RepDB, de la base de datos.
     *   ?fuente=wger: el índice local de wger (App\Support\Wger::buscar).
     *   ?q=press banca  cada palabra tiene que estar en el nombre.
     *   ?grupo=Pecho    el grupo muscular (o la categoría, en wger).
     *
     * La búsqueda la hace BuscadorEjercicios (la misma de la API).
     */
    public function buscar(Request $request, BuscadorEjercicios $buscador): JsonResponse
    {
        $datos = $request->validate([
            'q' => ['nullable', 'string', 'max:60'],
            'grupo' => ['nullable', 'string', 'max:40'],
            'fuente' => ['nullable', Rule::in(BuscadorEjercicios::FUENTES)],
        ]);

        return response()->json($buscador->buscar($datos['q'] ?? null, $datos['grupo'] ?? null, $datos['fuente'] ?? 'catalogo'));
    }

    /**
     * GET /ejercicios/{ejercicio} (ejercicios.show): vista 06 · Detalle de ejercicio.
     *
     * Además de la ficha del catálogo, muestra dos marcas del usuario con
     * sesión en este ejercicio (FichaEjercicio::marcas): la última vez y la
     * mejor marca.
     */
    public function show(Request $request, Ejercicio $ejercicio, FichaEjercicio $ficha): View
    {
        $user = $request->user();

        return view('ejercicios.show', [
            'ejercicio' => $ejercicio,
            ...$ficha->marcas($user, $ejercicio),
            // Para el selector "Agregar a una rutina": solo id y nombre.
            'rutinas' => $user->rutinas()->get(['id', 'nombre']),
        ]);
    }
}

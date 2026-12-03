<?php

namespace App\Http\Controllers;

use App\Http\Requests\GuardarEntrenamientoRequest;
use App\Models\Ejercicio;
use App\Models\Entrenamiento;
use App\Support\RegistroEntrenamiento;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class EntrenamientoController extends Controller
{
    /** Historial paginado de la cuenta, con acciones de edición y borrado. */
    public function index(Request $request): View
    {
        $entrenamientos = $request->user()->entrenamientos()
            ->with('series.ejercicio')
            ->paginate(10);

        return view('entrenamientos.index', compact('entrenamientos'));
    }

    /** Vista 05 · Registrar entrenamiento. */
    public function create(Request $request, RegistroEntrenamiento $registro): View
    {
        $rutinas = $request->user()->rutinas()->with('ejercicios.ejercicio')->get();
        $rutina = $rutinas->firstWhere('id', $request->integer('rutina'));
        $ejercicioLibre = $rutina === null
            ? Ejercicio::find($request->string('ejercicio')->toString())
            : null;

        $ejerciciosFormulario = $registro->plantilla($rutina, $ejercicioLibre);

        return view('entrenamientos.create', [
            'rutinas' => $rutinas,
            'rutina' => $rutina,
            'catalogo' => Ejercicio::query()->orderBy('nombre_orden')->get(['id', 'nombre', 'grupo']),
            'ejerciciosFormulario' => $ejerciciosFormulario,
            'marcasPrevias' => $registro->ultimasMarcas($request->user(), array_column($ejerciciosFormulario, 'id')),
            'entrenamiento' => null,
        ]);
    }

    public function store(GuardarEntrenamientoRequest $request, RegistroEntrenamiento $registro): RedirectResponse
    {
        ['entrenamiento' => $entrenamiento, 'records' => $records] = $registro->registrar($request->user(), $request->validated());
        $resumen = $registro->resumen($entrenamiento);

        $mensaje = $records === []
            ? "¡Entrenamiento guardado! {$resumen}."
            : '¡Nuevo récord en '.collect($records)->join(', ', ' y ')."! {$resumen}.";

        return redirect()->route('entrenamientos.index')
            ->with('estado', $mensaje)
            ->with('celebrar', true)
            ->with('destacar', $entrenamiento->id);
    }

    public function edit(Request $request, Entrenamiento $entrenamiento, RegistroEntrenamiento $registro): View
    {
        $this->autorizar($request, $entrenamiento);
        $entrenamiento->load('series.ejercicio', 'rutina');

        return view('entrenamientos.edit', [
            'rutinas' => $request->user()->rutinas()->with('ejercicios.ejercicio')->get(),
            'rutina' => $entrenamiento->rutina,
            'catalogo' => collect(),
            'ejerciciosFormulario' => $registro->formularioDe($entrenamiento),
            'marcasPrevias' => $registro->ultimasMarcas(
                $request->user(),
                $entrenamiento->series->pluck('ejercicio_id')->unique()->values()->all(),
                $entrenamiento,
            ),
            'entrenamiento' => $entrenamiento,
        ]);
    }

    public function update(
        GuardarEntrenamientoRequest $request,
        Entrenamiento $entrenamiento,
        RegistroEntrenamiento $registro,
    ): RedirectResponse {
        $this->autorizar($request, $entrenamiento);
        $registro->actualizar($request->user(), $entrenamiento, $request->validated());

        return redirect()->route('entrenamientos.index')
            ->with('estado', 'Entrenamiento actualizado.');
    }

    public function destroy(Request $request, Entrenamiento $entrenamiento): RedirectResponse
    {
        $this->autorizar($request, $entrenamiento);
        $entrenamiento->delete();

        return redirect()->route('entrenamientos.index')
            ->with('estado', 'Entrenamiento eliminado del historial.');
    }

    private function autorizar(Request $request, Entrenamiento $entrenamiento): void
    {
        abort_unless($entrenamiento->user_id === $request->user()->id, 403);
    }
}

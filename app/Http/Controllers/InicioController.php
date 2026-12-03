<?php

namespace App\Http\Controllers;

use App\Support\PanelInicio;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Vista 01 · Inicio (dashboard).
 *
 * El trabajo del controlador es conseguir los datos y elegir la vista: no arma
 * HTML ni escribe SQL. PanelInicio junta la racha, los totales de la semana, la
 * rutina que toca con su sugerencia del día y las últimas sesiones de la cuenta
 * con sesión; aquí solo se le pasan a resources/views/inicio.blade.php.
 *
 * Tiene un solo método (__invoke), por eso en routes/web.php la ruta se
 * declara con la clase sola: Route::get('/', InicioController::class).
 */
class InicioController extends Controller
{
    public function __invoke(Request $request, PanelInicio $panel): View
    {
        // Todo lo que va dentro de este arreglo llega a la vista como variable:
        // la llave 'racha' se lee en Blade como $racha, 'ultimas' como $ultimas…
        return view('inicio', [
            'user' => $request->user(),
            // "Hoy" inmutable: cada cálculo con fechas devuelve una copia y no
            // cambia esta variable por accidente.
            ...$panel->para($request->user(), now()->toImmutable()),
        ]);
    }
}

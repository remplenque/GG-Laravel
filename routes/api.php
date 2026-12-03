<?php

/*
|--------------------------------------------------------------------------
| API REST de Go Gym (v1)
|--------------------------------------------------------------------------
|
| La usan la app web en React (web/) y, más adelante, la app móvil. Todo
| responde JSON y vive bajo /api/v1 (Laravel agrega el /api solo). Si un día
| hay que cambiar algo de forma incompatible, se arma /api/v2 y la v1 sigue
| funcionando para las apps que no se han actualizado.
|
| Autenticación: POST /auth/login (o /auth/registro) entrega un token de
| Sanctum; las demás rutas lo piden en la cabecera
| "Authorization: Bearer <token>". Sin token o con uno vencido: 401.
|
| Documentación de cada ruta: docs/API.md. Para ver el mapa:
| php artisan route:list --path=api
|
*/

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CoachController;
use App\Http\Controllers\Api\V1\EjercicioController;
use App\Http\Controllers\Api\V1\EntrenamientoController;
use App\Http\Controllers\Api\V1\InicioController;
use App\Http\Controllers\Api\V1\OpcionesController;
use App\Http\Controllers\Api\V1\PerfilController;
use App\Http\Controllers\Api\V1\RutinaController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.v1.')->group(function () {

    // Sin token: crear cuenta y entrar. Pocos intentos por minuto (ver
    // AppServiceProvider) para frenar a quien prueba contraseñas.
    Route::middleware('throttle:api-auth')->group(function () {
        Route::post('auth/registro', [AuthController::class, 'registro'])->name('auth.registro');
        Route::post('auth/login', [AuthController::class, 'login'])->name('auth.login');
    });

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('auth/logout', [AuthController::class, 'logout'])->name('auth.logout');

        Route::get('yo', [PerfilController::class, 'mostrar'])->name('yo');
        Route::put('yo', [PerfilController::class, 'actualizar'])->name('yo.actualizar');
        Route::delete('yo', [PerfilController::class, 'eliminar'])->name('yo.eliminar');
        Route::get('yo/resumen', [PerfilController::class, 'resumen'])->name('yo.resumen');

        Route::get('opciones', OpcionesController::class)->name('opciones');
        Route::get('inicio', InicioController::class)->name('inicio');

        Route::post('rutinas/propuesta', [RutinaController::class, 'proponer'])
            ->middleware('throttle:ia-rutinas')
            ->name('rutinas.proponer');
        Route::post('rutinas/propuesta/guardar', [RutinaController::class, 'guardarPropuesta'])
            ->name('rutinas.guardar-propuesta');
        Route::apiResource('rutinas', RutinaController::class)->whereNumber('rutina');
        Route::post('rutinas/{rutina}/ejercicios', [RutinaController::class, 'agregar'])
            ->whereNumber('rutina')
            ->name('rutinas.agregar');

        // buscar y grupos van antes que {ejercicio}: si no, "buscar" se
        // tomaría como el id de un ejercicio.
        Route::get('ejercicios', [EjercicioController::class, 'index'])->name('ejercicios.index');
        Route::get('ejercicios/grupos', [EjercicioController::class, 'grupos'])->name('ejercicios.grupos');
        Route::get('ejercicios/buscar', [EjercicioController::class, 'buscar'])->name('ejercicios.buscar');
        Route::get('ejercicios/{ejercicio}', [EjercicioController::class, 'show'])->name('ejercicios.show');

        Route::get('entrenamientos/plantilla', [EntrenamientoController::class, 'plantilla'])->name('entrenamientos.plantilla');
        Route::apiResource('entrenamientos', EntrenamientoController::class)->whereNumber('entrenamiento');

        Route::get('coach', [CoachController::class, 'index'])->name('coach');
        Route::post('coach', [CoachController::class, 'preguntar'])
            ->middleware('throttle:ia')
            ->name('coach.preguntar');
        Route::delete('coach', [CoachController::class, 'nueva'])->name('coach.nueva');
    });
});

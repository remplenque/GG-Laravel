<?php

/*
|--------------------------------------------------------------------------
| Entrada de Go Gym en Vercel
|--------------------------------------------------------------------------
|
| Vercel corre PHP como función (runtime vercel-php) y manda aquí todas las
| peticiones que no son archivos estáticos de public/ (ver vercel.json).
| Es lo mismo que public/index.php, con una diferencia: en Vercel el disco
| es de solo lectura salvo /tmp, así que las vistas compiladas y los
| archivos de caché de Laravel se escriben allí (variables en vercel.json).
|
*/

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

@mkdir('/tmp/views', 0755, true);

// Este archivo vive en api/, así que PHP lo ve como /api/index.php.
// Symfony toma esa carpeta como la base de la app y se la quita a la
// ruta: /api/v1/yo llegaba a Laravel como /v1/yo y daba 404. Con el
// script en la raíz, la ruta llega completa.
$_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = '/index.php';

require __DIR__.'/../vendor/autoload.php';

/** @var Application $app */
$app = require_once __DIR__.'/../bootstrap/app.php';

$app->handleRequest(Request::capture());

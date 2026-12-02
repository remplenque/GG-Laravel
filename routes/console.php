<?php

use App\Support\Wger;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
 * Crea el schema de Postgres de la app (DB_SCHEMA) si no existe. Corre antes
 * de migrar en Vercel (script "vercel" de composer.json): migrate guarda su
 * tabla "migrations" en ese schema, así que tiene que existir antes.
 * Con SQLite o con el schema "public" no hace nada.
 */
Artisan::command('gogym:esquema', function () {
    $conexion = DB::connection();
    $esquema = config('database.connections.pgsql.search_path', 'public');

    if ($conexion->getDriverName() !== 'pgsql' || $esquema === 'public') {
        $this->info('Nada que crear.');

        return;
    }

    if (! preg_match('/^[a-z_][a-z0-9_]*$/', $esquema)) {
        $this->error("Nombre de schema no válido: {$esquema}");

        return 1;
    }

    // Si ya existe no se intenta crear: el rol de la app (gogym_app en
    // Supabase) puede usar su schema pero no crear schemas nuevos.
    $existe = $conexion->selectOne('select 1 as existe from pg_namespace where nspname = ?', [$esquema]);
    if ($existe === null) {
        $conexion->statement("CREATE SCHEMA \"{$esquema}\"");
    }

    $this->info("Schema {$esquema} listo.");
})->purpose('Crea el schema de Postgres de Go Gym (DB_SCHEMA) si no existe');

/*
 * Arma database/data/wger.json: el índice de los ejercicios de wger que se
 * usa para buscar al editar una rutina (App\Support\Wger::buscar). La API de
 * wger no busca por nombre, así que se baja todo una vez y se guarda en el
 * repositorio. Correrlo de vez en cuando trae los ejercicios nuevos de wger.
 */
Artisan::command('gogym:wger-indice', function (Wger $wger) {
    $this->info('Bajando los ejercicios de wger (tarda cerca de un minuto)…');

    $indice = $wger->construirIndice();

    // Un ejercicio por línea: el archivo pesa poco y los cambios se leen bien en git.
    $lineas = array_map(fn (array $e) => json_encode($e, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $indice);
    file_put_contents(config('gogym.wger.indice'), "[\n".implode(",\n", $lineas)."\n]\n");

    $espanol = count(array_filter($indice, fn (array $e) => $e['en_espanol']));
    $this->info(count($indice)." ejercicios guardados ({$espanol} en español).");
})->purpose('Actualiza el índice local de ejercicios de wger');

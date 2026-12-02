<?php

namespace App\Database;

use Illuminate\Database\Connectors\PostgresConnector;

/**
 * Conector de Postgres que le dice a Neon a qué base conectarse.
 *
 * Neon enruta cada conexión por el nombre del host, que llega por SNI (TLS).
 * El runtime PHP de Vercel trae una libpq sin SNI, y sin él Neon responde
 * "Endpoint ID is not specified". Neon acepta el endpoint como opción de
 * arranque (options='endpoint=ep-…'), así que se agrega al DSN solo cuando el
 * host es de Neon: cualquier otro Postgres (o SQLite en local) queda igual.
 * https://neon.com/docs/connect/connection-errors#the-endpoint-id-is-not-specified
 */
class NeonPostgresConnector extends PostgresConnector
{
    /**
     * @param  array<string, mixed>  $config
     */
    protected function getDsn(array $config)
    {
        $dsn = parent::getDsn($config);
        $endpoint = self::endpoint($config['host'] ?? null);

        // Si ya hay un options (server_options de Laravel), no se pisa.
        if ($endpoint === null || str_contains($dsn, ';options=')) {
            return $dsn;
        }

        return $dsn.";options='endpoint={$endpoint}'";
    }

    /**
     * El endpoint es la primera parte del host, con "-pooler" incluido para
     * seguir pasando por el pooler: "ep-abc-123-pooler.c-2.sa-east-1.aws.neon.tech"
     * → "ep-abc-123-pooler". Null si el host no es de Neon.
     */
    public static function endpoint(mixed $host): ?string
    {
        if (! is_string($host) || ! preg_match('/^(ep-[a-z0-9-]+)\.(?:[a-z0-9-]+\.)*neon\.tech$/i', $host, $coincidencia)) {
            return null;
        }

        return $coincidencia[1];
    }
}

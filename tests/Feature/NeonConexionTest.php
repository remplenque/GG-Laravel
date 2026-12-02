<?php

namespace Tests\Feature;

use App\Database\NeonPostgresConnector;
use Tests\TestCase;

/**
 * El conector de Postgres agrega el endpoint de Neon al DSN (Vercel no tiene
 * SNI) y deja igual cualquier otro host.
 */
class NeonConexionTest extends TestCase
{
    public function test_laravel_usa_el_conector_de_neon_para_postgres(): void
    {
        $this->assertInstanceOf(NeonPostgresConnector::class, $this->app->make('db.connector.pgsql'));
    }

    public function test_saca_el_endpoint_del_host_de_neon(): void
    {
        $this->assertSame('ep-silent-cloud-123-pooler', NeonPostgresConnector::endpoint('ep-silent-cloud-123-pooler.c-2.sa-east-1.aws.neon.tech'));
        $this->assertSame('ep-silent-cloud-123', NeonPostgresConnector::endpoint('ep-silent-cloud-123.sa-east-1.aws.neon.tech'));
        $this->assertNull(NeonPostgresConnector::endpoint('aws-0-sa-east-1.pooler.supabase.com'));
        $this->assertNull(NeonPostgresConnector::endpoint('127.0.0.1'));
        $this->assertNull(NeonPostgresConnector::endpoint(null));
    }

    public function test_el_dsn_lleva_el_endpoint_solo_para_neon(): void
    {
        $conector = new class extends NeonPostgresConnector
        {
            /** @param  array<string, mixed>  $config */
            public function dsn(array $config): string
            {
                return $this->getDsn($config);
            }
        };

        $neon = $conector->dsn(['host' => 'ep-abc-1-pooler.c-2.sa-east-1.aws.neon.tech', 'database' => 'neondb', 'port' => 5432, 'sslmode' => 'require']);
        $this->assertStringEndsWith(";options='endpoint=ep-abc-1-pooler'", $neon);
        $this->assertStringContainsString('sslmode=require', $neon);

        $otro = $conector->dsn(['host' => '127.0.0.1', 'database' => 'gogym', 'port' => 5432]);
        $this->assertStringNotContainsString('options=', $otro);

        // Con server_options de Laravel no se agrega un segundo options.
        $conOpciones = $conector->dsn([
            'host' => 'ep-abc-1.sa-east-1.aws.neon.tech', 'database' => 'neondb', 'port' => 5432,
            'server_options' => ['statement_timeout' => '5000'],
        ]);
        $this->assertSame(1, substr_count($conOpciones, 'options='));
    }
}

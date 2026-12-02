<?php

namespace Tests\Feature;

use Tests\TestCase;

/*
 * Go Gym se instala como app (PWA). Si el manifest se rompe o apunta a un
 * ícono que no existe, Chrome deja de ofrecer "Instalar" sin avisar: estos
 * tests lo detectan antes del deploy.
 */
class PwaTest extends TestCase
{
    /** @return array<string, mixed> */
    private function manifest(): array
    {
        return json_decode(file_get_contents(public_path('manifest.webmanifest')), true, flags: JSON_THROW_ON_ERROR);
    }

    public function test_el_manifest_cumple_lo_que_pide_chrome_para_instalar(): void
    {
        $manifest = $this->manifest();

        $this->assertSame('Go Gym', $manifest['name']);
        $this->assertSame('standalone', $manifest['display']);
        $this->assertSame('/', $manifest['start_url']);

        $tamanos = collect($manifest['icons'])->where('type', 'image/png')->pluck('sizes');
        $this->assertContains('192x192', $tamanos);
        $this->assertContains('512x512', $tamanos);

        $this->assertTrue(
            collect($manifest['icons'])->contains(fn ($icono) => ($icono['purpose'] ?? 'any') === 'maskable'),
            'Falta un ícono maskable: Android lo recortaría mal.',
        );
    }

    public function test_los_iconos_del_manifest_existen(): void
    {
        $manifest = $this->manifest();

        $rutas = collect($manifest['icons'])->pluck('src')
            ->merge(collect($manifest['shortcuts'] ?? [])->flatMap(fn ($atajo) => collect($atajo['icons'] ?? [])->pluck('src')));

        foreach ($rutas->unique() as $ruta) {
            $this->assertFileExists(public_path(ltrim($ruta, '/')), "No existe {$ruta}.");
        }
    }

    public function test_cada_png_mide_lo_que_dice_el_manifest(): void
    {
        foreach ($this->manifest()['icons'] as $icono) {
            if ($icono['type'] !== 'image/png') {
                continue;
            }

            [$ancho, $alto] = getimagesize(public_path(ltrim($icono['src'], '/')));
            $this->assertSame($icono['sizes'], "{$ancho}x{$alto}", "{$icono['src']} no mide {$icono['sizes']}.");
        }

        $this->assertSame([180, 180], array_slice(getimagesize(public_path('apple-touch-icon.png')), 0, 2));
    }

    public function test_los_atajos_apuntan_a_rutas_que_existen(): void
    {
        foreach ($this->manifest()['shortcuts'] ?? [] as $atajo) {
            $this->get($atajo['url'])->assertRedirect(route('login'));
        }
    }

    public function test_el_service_worker_y_la_pagina_sin_conexion_existen(): void
    {
        $this->assertFileExists(public_path('sw.js'));
        $this->assertFileExists(public_path('offline.html'));
        $this->assertStringContainsString("'/offline.html'", file_get_contents(public_path('sw.js')));
    }

    public function test_cada_pagina_enlaza_el_manifest_y_el_icono_de_iphone(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('<link rel="manifest"', false)
            ->assertSee('apple-touch-icon.png', false)
            ->assertSee('logo.svg', false)
            ->assertSee('apple-mobile-web-app-capable', false);
    }
}

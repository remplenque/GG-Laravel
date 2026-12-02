{{-- "Instalar Go Gym" como app (PWA). La lógica vive en resources/js/modulos/pwa.js.
     Solo aparece cuando se puede instalar (Android, Chrome, Edge) o en iPhone/iPad,
     donde se muestran los pasos de Safari. Abierta ya como app, no se muestra.

     Aparece después del primer pintado (cuando el navegador avisa que se puede
     instalar), así que no debe empujar lo que ya está en pantalla:
       - flotante (Inicio, al final de la página): tarjeta fija sobre la barra
         inferior; el bloque en el flujo es solo un hueco para que no tape lo
         último de la página. La X la oculta para siempre en ese teléfono.
       - normal (Perfil): tarjeta al final de la página, fuera de la vista al
         cargar. --}}
@props(['flotante' => false])

<div x-data="instalarApp(@js($flotante))" x-show="visible" x-cloak
     @if ($flotante) :class="pasosIos ? 'h-64' : 'h-36'" @endif
     {{ $attributes }}>
    {{-- La transición va aquí y no en el bloque de arriba: un transform en un
         ancestro rompería el position: fixed. --}}
    <div @if ($flotante)
             x-show="visible" role="region" aria-label="Instalar Go Gym"
             x-transition:enter="transition duration-300 ease-out" x-transition:enter-start="translate-y-4 opacity-0"
             x-transition:leave="transition duration-200 ease-in" x-transition:leave-end="translate-y-4 opacity-0"
         @endif
         @class(['fixed inset-x-0 bottom-[calc(5.5rem_+_env(safe-area-inset-bottom))] z-30 px-4 lg:bottom-6 lg:left-64' => $flotante])>
        <div @class([
            'rounded-2xl border border-primario/40 p-3.5',
            'mx-auto max-w-md bg-tarjeta-alta shadow-[0_18px_40px_-12px_rgb(0_0_0/0.7)] lg:max-w-2xl' => $flotante,
            'bg-primario/[0.07]' => ! $flotante,
        ])>
            <div class="flex items-center gap-3">
                <img src="{{ asset('icono-192.png') }}" alt="" class="size-11 shrink-0 rounded-xl" width="44" height="44">
                <div class="min-w-0 flex-1">
                    <p class="font-display text-sm font-bold">Instala Go Gym</p>
                    <p class="text-xs text-tenue">Ábrela desde tu pantalla de inicio, a pantalla completa, como cualquier app.</p>
                </div>
                @if ($flotante)
                    <button type="button" @click="descartar()" class="presionable -m-1 grid size-10 shrink-0 place-items-center rounded-full text-tenue hover:text-texto" aria-label="No mostrar más">
                        <x-icono nombre="cerrar" class="size-4" />
                    </button>
                @endif
            </div>

            <button type="button" @click="instalar()" :aria-expanded="ios ? pasosIos : null"
                    class="presionable mt-3 flex h-11 w-full items-center justify-center gap-2 rounded-xl bg-[#2c66f8] text-sm font-semibold text-white transition hover:brightness-110">
                <x-icono nombre="descargar" class="size-4" />
                <span x-text="ios ? 'Cómo instalarla' : 'Instalar app'">Instalar app</span>
            </button>

            {{-- iPhone / iPad: Safari no tiene botón de instalar, se hace a mano. --}}
            <ol x-show="ios && pasosIos" x-cloak x-transition.opacity class="mt-3 space-y-2 text-sm text-texto">
                <li class="flex items-start gap-2.5">
                    <span class="grid size-6 shrink-0 place-items-center rounded-full bg-tarjeta text-xs font-bold" aria-hidden="true">1</span>
                    <span class="pt-0.5">En Safari, toca <x-icono nombre="compartir" class="inline size-4 align-[-3px] text-primario" /> <strong>Compartir</strong>.</span>
                </li>
                <li class="flex items-start gap-2.5">
                    <span class="grid size-6 shrink-0 place-items-center rounded-full bg-tarjeta text-xs font-bold" aria-hidden="true">2</span>
                    <span class="pt-0.5">Elige <x-icono nombre="agregar" class="inline size-4 align-[-3px] text-primario" /> <strong>Agregar a inicio</strong>.</span>
                </li>
                <li class="flex items-start gap-2.5">
                    <span class="grid size-6 shrink-0 place-items-center rounded-full bg-tarjeta text-xs font-bold" aria-hidden="true">3</span>
                    <span class="pt-0.5">Toca <strong>Agregar</strong>: Go Gym queda junto a tus apps.</span>
                </li>
            </ol>
        </div>
    </div>
</div>

{{-- "Instalar Go Gym" como app (PWA). La lógica vive en resources/js/modulos/pwa.js.
     Solo aparece cuando se puede instalar (Android, Chrome, Edge) o en iPhone/iPad,
     donde se muestran los pasos de Safari. Abierta ya como app, no se muestra.
     descartable: true en Inicio (la X lo oculta para siempre en ese teléfono). --}}
@props(['descartable' => false])

<div x-data="instalarApp(@js($descartable))" x-show="visible" x-cloak
     {{ $attributes->merge(['class' => 'rounded-2xl border border-primario/40 bg-primario/[0.07] p-3.5']) }}>
    <div class="flex items-center gap-3">
        <img src="{{ asset('icono-192.png') }}" alt="" class="size-11 shrink-0 rounded-xl" width="44" height="44">
        <div class="min-w-0 flex-1">
            <p class="font-display text-sm font-bold">Instala Go Gym</p>
            <p class="text-xs text-tenue">Ábrela desde tu pantalla de inicio, a pantalla completa, como cualquier app.</p>
        </div>
        @if ($descartable)
            <button type="button" @click="descartar()" class="presionable -m-1 grid size-10 shrink-0 place-items-center rounded-full text-tenue hover:text-texto" aria-label="No mostrar más">
                <x-icono nombre="cerrar" class="size-4" />
            </button>
        @endif
    </div>

    <button type="button" @click="instalar()" :aria-expanded="ios ? pasosIos : null"
            class="presionable mt-3 flex h-11 w-full items-center justify-center gap-2 rounded-xl bg-primario-fuerte text-sm font-semibold text-white transition hover:brightness-110">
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

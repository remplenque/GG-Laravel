{{--
    Editor de rutinas: "Nueva rutina" (GET /rutinas/nueva) y "Editar rutina"
    (GET /rutinas/{rutina}/editar). Es la misma vista; $rutina es null al crear.

      1. Nombre.
      2. Ejercicios: cada uno con su foto, flechas para ordenarlo, quitar (con
         "Deshacer"), series / repeticiones / descanso con botones − y +, y
         "Carga y nota" desplegable.
      3. "Agregar ejercicio": abre el buscador (una hoja que sube desde abajo)
         con dos fuentes, la biblioteca y wger.
      4. Borrar rutina (solo al editar).
      5. Abajo, fijo: Guardar.

    La lista la maneja Alpine (resources/js/modulos/editor-rutina.js) a partir
    de $filas, que arma RutinaController@filasEditor. Los campos se llaman
    ejercicios[0][series], ejercicios[1][series]…: el número es el lugar en la
    rutina, así el orden de la lista es el orden que se guarda (ver
    GuardarRutinaRequest).
--}}
@php
    $creando = $rutina === null;

    // Los tres números de cada ejercicio: campo, etiqueta, mínimo, máximo y
    // cuánto suman los botones − y +.
    $numeros = [
        ['series', 'Series', 1, 10, 1],
        ['repeticiones', 'Reps', 0, 50, 1],
        ['descanso_seg', 'Descanso (s)', 0, 600, 15],
    ];

    // Clases compartidas.
    $chip = 'shrink-0 whitespace-nowrap rounded-full border px-3 py-1.5 text-xs font-medium transition';
    $boton = 'presionable grid size-10 place-items-center rounded-xl text-tenue transition hover:bg-white/5 disabled:pointer-events-none disabled:opacity-30';
@endphp

<x-app-layout :titulo="$creando ? 'Nueva rutina' : 'Editar rutina'" :navegacion="false">
    {{-- Ojo: este bloque no lleva la clase "aparecer" (su animación usa
         transform y rompería las piezas fijas de adentro). --}}
    <div x-data="editorRutina({
            filas: @js($filas),
            buscarUrl: @js(route('ejercicios.buscar')),
            abrir: @js($abrirBuscador),
            maximo: @js($maxEjercicios),
            creando: @js($creando),
            sucio: @js($errors->any()),
         })">

        <x-encabezado :titulo="$creando ? 'Nueva rutina' : 'Editar rutina'"
                      :etiqueta="$creando ? 'Rutinas' : $rutina->nombre"
                      :atras="$creando ? route('rutinas.index') : route('rutinas.show', $rutina)"
                      class="aparecer" style="--i: 0" />

        <x-aviso />

        {{-- Avisos para lectores de pantalla ("Agregaste…", "Quitaste…"). --}}
        <p class="sr-only" aria-live="polite" x-text="aviso"></p>

        <form id="form-rutina" x-ref="formulario" method="POST"
              action="{{ $creando ? route('rutinas.crear') : route('rutinas.actualizar', $rutina) }}"
              @submit="alEnviar($event)" @input="sucio = true" class="mt-5 space-y-6">
            @csrf
            @unless ($creando)
                {{-- Los formularios solo mandan GET o POST: Laravel lee este
                     campo escondido y trata el envío como PUT. --}}
                @method('PUT')
            @endunless

            {{-- ===================== 1. Nombre ===================== --}}
            <div class="aparecer" style="--i: 1">
                <label for="nombre" class="text-sm font-semibold">Nombre</label>
                <input id="nombre" name="nombre" type="text" maxlength="40" required autocomplete="off"
                       value="{{ old('nombre', $rutina?->nombre) }}" placeholder="Ej.: Torso A, Pierna, Full body"
                       @if ($creando && ! $errors->any()) autofocus @endif
                       class="mt-2 w-full rounded-xl border-borde bg-tarjeta text-sm text-texto placeholder:text-tenue/70 focus:border-primario focus:ring-primario">
                <x-input-error :messages="$errors->get('nombre')" class="mt-1.5" />
            </div>

            {{-- ===================== 2. Ejercicios ===================== --}}
            <section class="aparecer" style="--i: 2" aria-labelledby="titulo-ejercicios">
                <div class="flex items-baseline justify-between gap-3">
                    <h2 id="titulo-ejercicios" class="etiqueta text-tenue">Ejercicios</h2>
                    <p class="text-xs text-tenue" x-show="filas.length" x-cloak>
                        <span x-text="filas.length"></span> de <span x-text="maximo"></span>
                    </p>
                </div>

                <ol class="mt-2 space-y-2">
                    {{-- :key hace que, al mover un ejercicio, Alpine mueva su
                         tarjeta (con lo escrito) en vez de redibujarla. --}}
                    <template x-for="(fila, i) in filas" :key="fila._clave">
                        <li :id="`fila-${fila._clave}`"
                            class="rounded-2xl border bg-tarjeta p-3 transition duration-300"
                            :class="resaltada === fila._clave
                                ? 'border-primario ring-2 ring-primario/40'
                                : (fila.errores.length ? 'border-error/60' : 'border-borde')">

                            {{-- Qué ejercicio es: la fila que ya estaba (id), uno
                                 nuevo de la biblioteca (ejercicio_id) o de wger
                                 (wger_id). Solo se envía uno: los otros quedan
                                 desactivados (disabled no se envía). --}}
                            <input type="hidden" :name="`ejercicios[${i}][id]`" :value="fila.id" :disabled="! fila.id">
                            <input type="hidden" :name="`ejercicios[${i}][ejercicio_id]`" :value="fila.ejercicio_id" :disabled="fila.id || ! fila.ejercicio_id">
                            <input type="hidden" :name="`ejercicios[${i}][wger_id]`" :value="fila.wger_id" :disabled="fila.id || fila.ejercicio_id || ! fila.wger_id">

                            <div class="flex items-center gap-3">
                                {{-- Foto con el número de su lugar encima. --}}
                                <div class="relative shrink-0">
                                    {{-- Si la foto no carga, queda el ícono (x-on:error). --}}
                                    <template x-if="fila.imagen">
                                        <img :src="fila.imagen" alt="" loading="lazy" decoding="async" width="48" height="48"
                                             x-on:error="fila.imagen = null" class="size-12 rounded-xl bg-white object-contain">
                                    </template>
                                    <template x-if="! fila.imagen">
                                        <span class="grid size-12 place-items-center rounded-xl bg-fondo text-tenue">
                                            <x-icono nombre="pesa" class="size-5" />
                                        </span>
                                    </template>
                                    <span class="absolute -left-1.5 -top-1.5 grid size-[22px] place-items-center rounded-full bg-primario-fuerte text-[11px] font-bold text-white"
                                          x-text="i + 1"></span>
                                </div>

                                <div class="min-w-0 flex-1">
                                    {{-- Hasta dos líneas: los nombres largos se leen completos. --}}
                                    <p class="line-clamp-2 text-sm font-semibold leading-snug" x-text="fila.nombre"></p>
                                    <p class="mt-0.5 truncate text-xs text-tenue">
                                        {{-- "Nuevo" solo al editar: al crear, todos lo son. --}}
                                        <span x-show="! creando && ! fila.id" class="font-semibold text-primario">Nuevo · </span><span x-text="fila.detalle"></span>
                                    </p>
                                </div>

                                {{-- Ordenar y quitar. --}}
                                <div class="-mr-1.5 flex shrink-0 items-center">
                                    <button type="button" data-mover="-1" @click="mover(i, -1)" :disabled="i === 0"
                                            :aria-label="`Subir ${fila.nombre}`" class="{{ $boton }} hover:text-texto">
                                        <x-icono nombre="flecha-der" class="size-4 -rotate-90" />
                                    </button>
                                    <button type="button" data-mover="1" @click="mover(i, 1)" :disabled="i === filas.length - 1"
                                            :aria-label="`Bajar ${fila.nombre}`" class="{{ $boton }} hover:text-texto">
                                        <x-icono nombre="flecha-der" class="size-4 rotate-90" />
                                    </button>
                                    <button type="button" @click="quitar(i)" :aria-label="`Quitar ${fila.nombre}`"
                                            class="{{ $boton }} hover:text-error">
                                        <x-icono nombre="basura" class="size-4" />
                                    </button>
                                </div>
                            </div>

                            {{-- Series, repeticiones y descanso, con − y +. Los
                                 botones no entran al recorrido con Tab
                                 (tabindex="-1"): con teclado se escribe el número. --}}
                            <div class="mt-3 grid grid-cols-3 gap-2">
                                @foreach ($numeros as [$campo, $etiqueta, $minimo, $maximo, $paso])
                                    <div>
                                        <label :for="`${fila._clave}-{{ $campo }}`" class="block text-center text-[11px] text-tenue">{{ $etiqueta }}</label>
                                        <div class="mt-1 flex items-center rounded-lg border border-borde bg-fondo focus-within:border-primario focus-within:ring-1 focus-within:ring-primario">
                                            <button type="button" tabindex="-1" @click="ajustar(fila, '{{ $campo }}', -{{ $paso }}, {{ $minimo }}, {{ $maximo }})"
                                                    aria-label="Restar {{ $paso }} a {{ Str::lower($etiqueta) }}"
                                                    class="presionable grid h-9 w-8 shrink-0 place-items-center text-lg leading-none text-tenue hover:text-texto">−</button>
                                            <input :id="`${fila._clave}-{{ $campo }}`" :name="`ejercicios[${i}][{{ $campo }}]`"
                                                   x-model.number="fila.{{ $campo }}" type="number" inputmode="numeric"
                                                   min="{{ $minimo }}" max="{{ $maximo }}" required
                                                   class="w-full min-w-0 border-0 bg-transparent p-0 text-center text-sm font-semibold text-texto [appearance:textfield] focus:ring-0 [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none">
                                            <button type="button" tabindex="-1" @click="ajustar(fila, '{{ $campo }}', {{ $paso }}, {{ $minimo }}, {{ $maximo }})"
                                                    aria-label="Sumar {{ $paso }} a {{ Str::lower($etiqueta) }}"
                                                    class="presionable grid h-9 w-8 shrink-0 place-items-center text-lg leading-none text-tenue hover:text-texto">+</button>
                                        </div>
                                    </div>
                                @endforeach
                            </div>

                            {{-- 0 repeticiones = va por tiempo. --}}
                            <p x-show="Number(fila.repeticiones) === 0" x-cloak class="mt-2 text-[11px] text-tenue">
                                Va por tiempo: anota cuánto en <span class="font-semibold text-texto">Carga</span> (p. ej. 45 s).
                            </p>

                            {{-- Carga y nota: opcionales, plegadas para no alargar la lista. --}}
                            <button type="button" @click="fila._detalles = ! fila._detalles" :aria-expanded="fila._detalles"
                                    :aria-controls="`detalles-${fila._clave}`"
                                    class="mt-2 flex w-full items-center gap-1.5 rounded-lg py-1 text-left text-xs text-tenue hover:text-texto">
                                <x-icono nombre="flecha-der" class="size-3.5 shrink-0 transition" x-bind:class="fila._detalles && 'rotate-90'" />
                                <span class="truncate" x-text="resumenDetalles(fila) || 'Carga y nota (opcional)'"></span>
                            </button>
                            <div x-show="fila._detalles" x-cloak :id="`detalles-${fila._clave}`" class="mt-1 grid gap-2 sm:grid-cols-[10rem_1fr]">
                                <label class="text-[11px] text-tenue">
                                    Carga
                                    <input type="text" maxlength="20" :name="`ejercicios[${i}][carga]`" x-model="fila.carga"
                                           placeholder="40 kg, RPE 7, 45 s"
                                           class="mt-1 w-full rounded-lg border-borde bg-fondo px-2.5 py-1.5 text-sm text-texto placeholder:text-tenue/60 focus:border-primario focus:ring-primario">
                                </label>
                                <label class="text-[11px] text-tenue">
                                    Nota
                                    <input type="text" maxlength="200" :name="`ejercicios[${i}][nota]`" x-model="fila.nota"
                                           placeholder="Ej.: bajar lento, pausa abajo"
                                           class="mt-1 w-full rounded-lg border-borde bg-fondo px-2.5 py-1.5 text-sm text-texto placeholder:text-tenue/60 focus:border-primario focus:ring-primario">
                                </label>
                            </div>

                            {{-- Errores de esta fila (llegan en $filas, ver RutinaController@filasEditor). --}}
                            <template x-if="fila.errores.length">
                                <ul class="mt-2 space-y-0.5 text-xs text-error">
                                    <template x-for="mensaje in fila.errores" :key="mensaje">
                                        <li x-text="mensaje"></li>
                                    </template>
                                </ul>
                            </template>
                        </li>
                    </template>
                </ol>

                {{-- Sin ejercicios todavía. --}}
                <div x-show="! filas.length" x-cloak
                     class="mt-2 flex flex-col items-center rounded-2xl border border-dashed border-borde px-6 py-8 text-center">
                    <span class="grid size-12 place-items-center rounded-2xl bg-primario/12 text-primario">
                        <x-icono nombre="pesa" />
                    </span>
                    <p class="mt-3 font-semibold">{{ $creando ? 'Agrega tus ejercicios' : 'Esta rutina no tiene ejercicios' }}</p>
                    <p class="mt-1 text-sm text-tenue">Búscalos en la biblioteca o en wger. Después ajustas series, repeticiones y descanso.</p>
                </div>

                <p x-show="faltanEjercicios && ! filas.length" x-cloak class="mt-2 text-sm text-error" role="alert">
                    Agrega al menos un ejercicio para crear la rutina.
                </p>
                <x-input-error :messages="$errors->get('ejercicios')" class="mt-2" />

                {{-- ===================== 3. Agregar ejercicio ===================== --}}
                <button type="button" @click="abrirBuscador()" x-show="! lleno"
                        class="presionable mt-3 flex h-12 w-full items-center justify-center gap-2 rounded-2xl border border-dashed border-primario/60 bg-primario/[0.06] text-sm font-semibold text-primario transition hover:bg-primario/10">
                    <x-icono nombre="mas" class="size-4" /> Agregar ejercicio
                </button>
                <p x-show="lleno" x-cloak class="mt-3 text-center text-xs text-tenue">
                    Llegaste al máximo de <span x-text="maximo"></span> ejercicios por rutina.
                </p>
            </section>

            {{-- Sin JavaScript el editor no puede dibujar la lista. --}}
            <noscript>
                <p class="rounded-xl border border-borde bg-tarjeta p-4 text-sm text-tenue">
                    Para editar los ejercicios hace falta activar JavaScript.
                </p>
            </noscript>
        </form>

        {{-- ===================== 4. Borrar rutina ===================== --}}
        {{-- Formulario aparte con @method('DELETE'). Para no borrar por un toque
             accidental, el primer clic solo muestra la confirmación. --}}
        @unless ($creando)
            <form method="POST" action="{{ route('rutinas.eliminar', $rutina) }}" x-data="{ confirmar: false }"
                  @submit="enviando = true" class="aparecer mt-8 text-center" style="--i: 3">
                @csrf
                @method('DELETE')

                <button type="button" x-show="! confirmar" @click="confirmar = true"
                        class="text-sm font-semibold text-error hover:underline">
                    Borrar rutina
                </button>
                <div x-show="confirmar" x-cloak class="flex flex-wrap items-center justify-center gap-x-3 gap-y-1 text-sm">
                    <span class="text-tenue">¿Seguro? Tu historial se conserva.</span>
                    <button type="submit" class="font-semibold text-error hover:underline">Sí, borrar</button>
                    <button type="button" @click="confirmar = false" class="text-tenue hover:text-texto">Cancelar</button>
                </div>
            </form>
        @endunless

        {{-- x-teleport lleva estas piezas fijas al final de <body>, fuera de
             cualquier bloque animado (un transform en un ancestro las movería). --}}
        <template x-teleport="body">
            <div>
                {{-- ===================== Deshacer ===================== --}}
                <div x-show="quitada" x-cloak
                     x-transition:enter="transition duration-200 ease-out" x-transition:enter-start="translate-y-3 opacity-0"
                     x-transition:leave="transition duration-150 ease-in" x-transition:leave-end="translate-y-3 opacity-0"
                     class="fixed inset-x-0 bottom-[calc(7.5rem_+_env(safe-area-inset-bottom))] z-30 px-4 lg:left-64">
                    <div class="mx-auto flex max-w-md items-center gap-3 rounded-2xl border border-borde bg-tarjeta-alta py-2 pl-4 pr-2 shadow-[0_18px_40px_-12px_rgb(0_0_0/0.7)] lg:max-w-2xl">
                        <p class="min-w-0 flex-1 truncate text-sm">Quitaste <span class="font-semibold" x-text="quitada?.fila.nombre"></span></p>
                        <button type="button" @click="deshacer()" class="presionable shrink-0 rounded-xl px-3 py-2 text-sm font-bold text-primario hover:bg-primario/10">
                            Deshacer
                        </button>
                    </div>
                </div>

                {{-- ===================== Salir sin guardar ===================== --}}
                <div x-show="salida" x-cloak class="fixed inset-0 z-[90] flex items-end justify-center p-4 sm:items-center"
                     role="alertdialog" aria-modal="true" aria-labelledby="titulo-salida" aria-describedby="texto-salida"
                     @keydown.escape.window="salida = null">
                    <div x-show="salida" x-transition.opacity class="absolute inset-0 bg-black/60" @click="salida = null"></div>
                    <div x-show="salida" x-transition
                         class="relative w-full max-w-sm rounded-3xl border border-borde bg-tarjeta p-5 pb-[max(1.25rem,env(safe-area-inset-bottom))] shadow-2xl sm:pb-5">
                        <p id="titulo-salida" class="font-display text-lg font-bold">¿Salir sin guardar?</p>
                        <p id="texto-salida" class="mt-1 text-sm text-tenue">Tienes cambios en la rutina que todavía no se guardan.</p>
                        <div class="mt-5 grid gap-2">
                            <button type="button" @click="guardarYSalir()" x-init="$watch('salida', v => v && $nextTick(() => $el.focus()))"
                                    class="boton-primario h-11 rounded-xl text-sm font-bold text-white">
                                Guardar cambios
                            </button>
                            <button type="button" @click="salirSinGuardar()"
                                    class="h-11 rounded-xl border border-borde text-sm font-semibold text-error hover:bg-error/10">
                                Salir sin guardar
                            </button>
                            <button type="button" @click="salida = null" class="h-10 text-sm text-tenue hover:text-texto">
                                Seguir editando
                            </button>
                        </div>
                    </div>
                </div>

                {{-- ===================== Buscador de ejercicios ===================== --}}
                {{-- En el celular sube desde abajo (hoja); en pantallas grandes
                     es una ventana al centro. --}}
                <div x-show="hoja" x-cloak class="fixed inset-0 z-50 flex items-end justify-center lg:items-center lg:p-6 lg:pl-[calc(16rem_+_1.5rem)]"
                     @keydown.escape.window="cerrarBuscador()">
                    <div x-show="hoja" x-transition.opacity.duration.200ms class="absolute inset-0 bg-black/60 backdrop-blur-[2px]"
                         @click="cerrarBuscador()" aria-hidden="true"></div>

                    <div x-show="hoja" x-ref="hoja" tabindex="-1"
                         role="dialog" aria-modal="true" aria-labelledby="titulo-buscador"
                         x-transition:enter="transition duration-300 ease-[cubic-bezier(0.22,1,0.36,1)]"
                         x-transition:enter-start="translate-y-full lg:translate-y-6 lg:opacity-0"
                         x-transition:leave="transition duration-200 ease-in"
                         x-transition:leave-end="translate-y-full lg:translate-y-6 lg:opacity-0"
                         class="relative flex h-[88dvh] w-full max-w-md flex-col rounded-t-3xl border-t border-borde bg-fondo shadow-2xl outline-none lg:h-[min(44rem,85vh)] lg:max-w-xl lg:rounded-3xl lg:border">

                        {{-- Encabezado: título, cerrar, fuentes y búsqueda. --}}
                        <div class="shrink-0 px-4 pt-2 lg:px-5 lg:pt-4">
                            <div class="mx-auto h-1 w-10 rounded-full bg-borde lg:hidden" aria-hidden="true"></div>
                            <div class="mt-2 flex items-center justify-between gap-3">
                                <h2 id="titulo-buscador" class="font-display text-lg font-bold">Agregar ejercicios</h2>
                                <button type="button" @click="cerrarBuscador()" aria-label="Cerrar buscador"
                                        class="presionable -mr-2 grid size-10 place-items-center rounded-full text-tenue hover:bg-white/5 hover:text-texto">
                                    <x-icono nombre="cerrar" class="size-5" />
                                </button>
                            </div>

                            {{-- Fuente: biblioteca o wger. --}}
                            <div class="mt-3 grid grid-cols-2 gap-1 rounded-xl border border-borde bg-tarjeta p-1" role="tablist" aria-label="De dónde buscar">
                                @foreach (['catalogo' => ['Biblioteca', $totales['catalogo']], 'wger' => ['wger', $totales['wger']]] as $fuente => [$texto, $total])
                                    <button type="button" role="tab" @click="cambiarFuente('{{ $fuente }}')"
                                            :aria-selected="fuente === '{{ $fuente }}'"
                                            :class="fuente === '{{ $fuente }}' ? 'bg-primario-fuerte text-white shadow' : 'text-tenue hover:text-texto'"
                                            class="rounded-lg px-3 py-2 text-sm font-semibold transition">
                                        {{ $texto }} <span class="text-xs font-normal opacity-75">{{ $total }}</span>
                                    </button>
                                @endforeach
                            </div>

                            {{-- Búsqueda. type="search" muestra "Buscar" en el teclado del celular. --}}
                            <div class="relative mt-3">
                                <x-icono nombre="buscar" class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-tenue" />
                                <input x-ref="buscador" x-model="q" @input="buscar()" @keydown.enter.prevent="cargar(); $el.blur()"
                                       type="search" enterkeyhint="search" autocomplete="off" maxlength="60"
                                       :placeholder="fuente === 'wger' ? 'Busca en español o inglés' : 'Busca por nombre: press, sentadilla…'"
                                       aria-label="Buscar ejercicio"
                                       class="w-full rounded-xl border-borde bg-tarjeta py-2.5 pl-9 pr-10 text-sm text-texto placeholder:text-tenue/70 focus:border-primario focus:ring-primario [&::-webkit-search-cancel-button]:hidden">
                                <button type="button" x-show="q" x-cloak @click="limpiar()" aria-label="Borrar búsqueda"
                                        class="absolute right-1 top-1/2 grid size-8 -translate-y-1/2 place-items-center rounded-lg text-tenue hover:text-texto">
                                    <x-icono nombre="cerrar" class="size-4" />
                                </button>
                            </div>

                            {{-- Filtro por grupo (biblioteca) o categoría (wger). --}}
                            <div class="sin-scrollbar -mx-4 mt-3 flex gap-2 overflow-x-auto px-4 pb-1 lg:-mx-5 lg:px-5" aria-label="Filtrar por grupo muscular">
                                <template x-for="opcion in (fuente === 'wger' ? @js($categoriasWger) : @js($grupos))" :key="fuente + opcion">
                                    <button type="button" @click="elegirGrupo(opcion)" :aria-pressed="grupo === opcion"
                                            :class="grupo === opcion ? 'border-primario bg-primario/15 text-primario' : 'border-borde text-tenue hover:text-texto'"
                                            class="{{ $chip }}" x-text="opcion"></button>
                                </template>
                            </div>
                            <p x-show="fuente === 'wger'" x-cloak class="mt-1.5 text-[11px] text-tenue">
                                Datos abiertos de wger.de (CC BY-SA). Algunos ejercicios están en inglés.
                            </p>
                        </div>

                        {{-- Resultados. --}}
                        <div x-ref="lista" class="mt-2 min-h-0 flex-1 overflow-y-auto overscroll-contain border-t border-borde px-2 py-2 lg:px-3"
                             :aria-busy="cargando">
                            {{-- Cargando la primera vez: tarjetas grises. --}}
                            <div x-show="cargando && ! resultados.length" class="space-y-1 px-2" aria-hidden="true">
                                @for ($n = 0; $n < 6; $n++)
                                    <div class="flex items-center gap-3 py-2">
                                        <div class="size-12 animate-pulse rounded-lg bg-tarjeta"></div>
                                        <div class="flex-1 space-y-2">
                                            <div class="h-3 w-2/3 animate-pulse rounded bg-tarjeta"></div>
                                            <div class="h-2.5 w-1/3 animate-pulse rounded bg-tarjeta"></div>
                                        </div>
                                    </div>
                                @endfor
                            </div>

                            <div x-show="error" x-cloak class="flex flex-col items-center px-6 py-10 text-center">
                                <x-icono nombre="alerta" class="size-7 text-tenue" />
                                <p class="mt-3 font-semibold">No pudimos buscar</p>
                                <p class="mt-1 text-sm text-tenue">Revisa tu conexión e intenta de nuevo.</p>
                                <button type="button" @click="cargar()" class="mt-3 text-sm font-semibold text-primario hover:underline">Reintentar</button>
                            </div>

                            <div x-show="! cargando && ! error && ! resultados.length" x-cloak class="flex flex-col items-center px-6 py-10 text-center">
                                <x-icono nombre="buscar" class="size-7 text-tenue" />
                                <p class="mt-3 font-semibold">Sin resultados<span x-show="q.trim()"> para “<span x-text="q.trim()"></span>”</span></p>
                                <p class="mt-1 text-sm text-tenue" x-show="grupo">Prueba sin el filtro <span x-text="grupo"></span>.</p>
                                <button type="button" x-show="fuente === 'catalogo'" @click="cambiarFuente('wger')"
                                        class="mt-3 text-sm font-semibold text-primario hover:underline">Buscar en wger</button>
                                <button type="button" x-show="fuente === 'wger'" @click="cambiarFuente('catalogo')"
                                        class="mt-3 text-sm font-semibold text-primario hover:underline">Buscar en la biblioteca</button>
                            </div>

                            <ul x-show="resultados.length && ! error" :class="cargando && 'opacity-60'" class="transition-opacity">
                                <template x-for="r in resultados" :key="r.clave">
                                    <li>
                                        <button type="button" @click="tocarResultado(r)" :aria-pressed="enHoja(r)"
                                                :aria-label="enHoja(r) ? `Sacar ${r.nombre}` : (veces(r) ? `Agregar otra vez ${r.nombre}` : `Agregar ${r.nombre}`)"
                                                class="flex w-full items-center gap-3 rounded-xl px-2 py-2 text-left transition hover:bg-tarjeta active:bg-tarjeta">
                                            <template x-if="r.imagen">
                                                <img :src="r.imagen" alt="" loading="lazy" decoding="async" width="48" height="48"
                                                     x-on:error="r.imagen = null" class="size-12 shrink-0 rounded-lg bg-white object-contain">
                                            </template>
                                            <template x-if="! r.imagen">
                                                <span class="grid size-12 shrink-0 place-items-center rounded-lg bg-tarjeta text-tenue">
                                                    <x-icono nombre="pesa" class="size-5" />
                                                </span>
                                            </template>
                                            <span class="min-w-0 flex-1">
                                                <span class="line-clamp-2 text-sm font-semibold leading-snug" x-text="r.nombre"></span>
                                                <span class="block truncate text-xs text-tenue">
                                                    <span x-text="r.detalle"></span><span x-show="r.ingles"> · En inglés</span>
                                                </span>
                                                <span x-show="veces(r) && ! enHoja(r)" class="mt-0.5 block text-[11px] font-semibold text-primario">Ya está en la rutina</span>
                                            </span>
                                            <span class="grid size-9 shrink-0 place-items-center rounded-full border transition"
                                                  :class="enHoja(r) ? 'border-primario-fuerte bg-primario-fuerte text-white' : 'border-borde text-primario'">
                                                <x-icono nombre="check" class="size-4" x-show="enHoja(r)" />
                                                <x-icono nombre="mas" class="size-4" x-show="! enHoja(r)" />
                                            </span>
                                        </button>
                                    </li>
                                </template>
                            </ul>
                            <p x-show="hayMas && ! error" x-cloak class="px-2 py-3 text-center text-xs text-tenue">
                                Hay más resultados: escribe más para afinar la búsqueda.
                            </p>
                        </div>

                        {{-- Listo. --}}
                        <div class="shrink-0 border-t border-borde px-4 pt-3 pb-[max(0.75rem,env(safe-area-inset-bottom))] lg:px-5 lg:pb-4">
                            <p x-show="lleno" x-cloak class="mb-2 text-center text-xs text-tenue">
                                Llegaste al máximo de <span x-text="maximo"></span> ejercicios.
                            </p>
                            <button type="button" @click="cerrarBuscador()"
                                    class="boton-primario flex h-12 w-full items-center justify-center gap-2 rounded-2xl text-sm font-bold text-white">
                                <span x-text="agregadosHoja ? `Listo · ${agregadosHoja} ${agregadosHoja === 1 ? 'agregado' : 'agregados'}` : 'Listo'"></span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </template>
    </div>

    {{-- ===================== 5. Guardar (fijo abajo) ===================== --}}
    {{-- Está fuera del editor (en el pie del layout): form="form-rutina" lo
         conecta con el formulario y el evento rutina-cambio le avisa si hay
         cambios sin guardar. --}}
    <x-slot:pie>
        <div x-data="{ sucio: @js($errors->any()) }" @rutina-cambio.window="sucio = $event.detail">
            <button type="submit" form="form-rutina"
                    class="boton-primario flex h-12 w-full items-center justify-center gap-2 rounded-2xl text-sm font-bold text-white">
                <span x-show="sucio" x-cloak class="size-2 rounded-full bg-fuego" aria-hidden="true"></span>
                {{ $creando ? 'Crear rutina' : 'Guardar cambios' }}
            </button>
            <p x-show="sucio" x-cloak class="mt-1.5 text-center text-[11px] text-tenue">Tienes cambios sin guardar.</p>
        </div>
    </x-slot:pie>
</x-app-layout>

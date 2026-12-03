import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useState, type FormEvent } from 'react';
import { Link, useParams } from 'react-router';
import { api } from '../api/endpoints';
import type { MarcaSerie } from '../api/tipos';
import { Cargando, ErrorCaja } from '../componentes/Estado';
import { Foto } from '../componentes/Foto';
import { Icono } from '../componentes/Icono';

/** Ficha de un ejercicio: pasos, consejos, músculos, tus marcas y "Agregar a una rutina". */
export function Ejercicio() {
    const id = useParams().id ?? '';
    const { data, error, isPending, refetch } = useQuery({ queryKey: ['ejercicio', id], queryFn: () => api.ejercicio(id) });
    const ejercicio = data?.data;

    return (
        <>
            <Link to="/biblioteca" className="mb-4 inline-flex items-center gap-1 text-sm text-tenue hover:text-texto">
                <Icono nombre="flecha-izq" className="size-4" /> Biblioteca
            </Link>

            {isPending && <Cargando filas={4} />}
            {error && <ErrorCaja error={error} reintentar={() => refetch()} />}

            {ejercicio && data && (
                <article className="aparecer space-y-5">
                    <header>
                        <p className="etiqueta text-primario">
                            {ejercicio.grupo} · {ejercicio.nivel}
                        </p>
                        <h1 className="mt-1 font-display text-2xl font-bold sm:text-3xl">{ejercicio.nombre}</h1>
                        <p className="mt-1 text-sm text-tenue">{ejercicio.equipo}</p>
                    </header>

                    {(ejercicio.imagen || ejercicio.imagen_final) && (
                        <div className="flex gap-3 *:min-w-0 *:flex-1">
                            <Foto src={ejercicio.imagen} alt="Posición inicial" sinRespaldo className="aspect-square w-full rounded-2xl object-contain" />
                            <Foto src={ejercicio.imagen_final} alt="Posición final" sinRespaldo className="aspect-square w-full rounded-2xl object-contain" />
                        </div>
                    )}

                    <div className="grid grid-cols-2 gap-3">
                        <Marca titulo="Última vez" marca={data.marcas.ultima_vez} />
                        <Marca titulo="Mejor marca" marca={data.marcas.mejor} destacada />
                    </div>

                    <AgregarARutina ejercicioId={ejercicio.id} />

                    {ejercicio.descripcion && <p className="leading-relaxed text-tenue">{ejercicio.descripcion}</p>}

                    {ejercicio.instrucciones.length > 0 && (
                        <section className="tarjeta p-5" aria-labelledby="titulo-pasos">
                            <h2 id="titulo-pasos" className="etiqueta text-tenue">
                                Cómo se hace
                            </h2>
                            <ol className="mt-3 space-y-3">
                                {ejercicio.instrucciones.map((paso, i) => (
                                    <li key={i} className="flex gap-3 text-sm leading-relaxed">
                                        <span className="grid size-6 shrink-0 place-items-center rounded-full bg-primario/15 text-xs font-bold text-primario">
                                            {i + 1}
                                        </span>
                                        {paso}
                                    </li>
                                ))}
                            </ol>
                        </section>
                    )}

                    {ejercicio.consejos.length > 0 && (
                        <section className="tarjeta p-5" aria-labelledby="titulo-consejos">
                            <h2 id="titulo-consejos" className="etiqueta text-tenue">
                                Consejos
                            </h2>
                            <ul className="mt-3 space-y-2 text-sm leading-relaxed">
                                {ejercicio.consejos.map((consejo, i) => (
                                    <li key={i} className="flex gap-2">
                                        <Icono nombre="check" className="mt-0.5 size-4 shrink-0 text-exito" />
                                        {consejo}
                                    </li>
                                ))}
                            </ul>
                        </section>
                    )}

                    {ejercicio.musculos.length > 0 && (
                        <p className="text-sm text-tenue">
                            <span className="font-semibold text-texto">Músculos:</span> {ejercicio.musculos.join(', ')}
                            {ejercicio.musculos_secundarios.length > 0 && ` (también ${ejercicio.musculos_secundarios.join(', ').toLowerCase()})`}
                        </p>
                    )}

                    {ejercicio.es_wger && (
                        <p className="text-xs text-tenue">
                            Datos e imágenes de{' '}
                            <a href="https://wger.de" className="underline">
                                wger
                            </a>{' '}
                            (CC BY-SA 4.0).
                        </p>
                    )}
                </article>
            )}
        </>
    );
}

function Marca({ titulo, marca, destacada = false }: { titulo: string; marca: MarcaSerie | null; destacada?: boolean }) {
    return (
        <div className="tarjeta p-4">
            <p className={`etiqueta flex items-center gap-1 ${destacada ? 'text-fuego' : 'text-tenue'}`}>
                {destacada && <Icono nombre="trofeo" className="size-3.5" />} {titulo}
            </p>
            <p className="mt-1 font-display text-xl font-bold">
                {marca === null ? '—' : marca.kg ? `${marca.kg} kg × ${marca.reps}` : `${marca.reps} reps`}
            </p>
        </div>
    );
}

/** El selector de rutina y el botón "Agregar": la agrega al final (3 × 10). */
function AgregarARutina({ ejercicioId }: { ejercicioId: string }) {
    const consultas = useQueryClient();
    const rutinas = useQuery({ queryKey: ['rutinas'], queryFn: api.rutinas });
    const [elegida, setElegida] = useState('');
    const agregar = useMutation({
        mutationFn: (rutinaId: number) => api.agregarEjercicio(rutinaId, ejercicioId),
        onSuccess: (rutina) => {
            consultas.setQueryData(['rutina', rutina.id], rutina);
            void consultas.invalidateQueries({ queryKey: ['rutinas'] });
            void consultas.invalidateQueries({ queryKey: ['inicio'] });
        },
    });

    if (!rutinas.data || rutinas.data.data.length === 0) return null;

    const rutinaId = Number(elegida || rutinas.data.data[0]?.id);

    function enviar(evento: FormEvent) {
        evento.preventDefault();
        agregar.mutate(rutinaId);
    }

    return (
        <form onSubmit={enviar} className="tarjeta space-y-3 p-4">
            <label htmlFor="rutina-destino" className="block text-sm font-medium">
                Agregar a una rutina
            </label>
            <div className="flex gap-2">
                <select id="rutina-destino" value={rutinaId} onChange={(e) => setElegida(e.target.value)} className="campo flex-1">
                    {rutinas.data.data.map((r) => (
                        <option key={r.id} value={r.id}>
                            {r.nombre}
                        </option>
                    ))}
                </select>
                <button type="submit" disabled={agregar.isPending} className="boton-primario shrink-0">
                    <Icono nombre="mas" className="size-4" /> {agregar.isPending ? 'Agregando…' : 'Agregar'}
                </button>
            </div>
            <div aria-live="polite">
                {agregar.isSuccess && (
                    <p className="text-sm text-exito">
                        Listo, quedó al final de{' '}
                        <Link to={`/rutinas/${agregar.data.id}`} className="font-semibold underline">
                            {agregar.data.nombre}
                        </Link>
                        .
                    </p>
                )}
                {agregar.error && <ErrorCaja error={agregar.error} />}
            </div>
        </form>
    );
}

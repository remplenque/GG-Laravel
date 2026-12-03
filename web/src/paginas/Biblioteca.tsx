import { useInfiniteQuery, useQuery } from '@tanstack/react-query';
import { useEffect, useState } from 'react';
import { Link, useSearchParams } from 'react-router';
import { api } from '../api/endpoints';
import { Cargando, ErrorCaja, Vacio } from '../componentes/Estado';
import { Foto } from '../componentes/Foto';
import { Icono } from '../componentes/Icono';
import { Encabezado } from '../componentes/Marco';
import { miles } from '../formato';

/**
 * La biblioteca de ejercicios: buscar por nombre, filtrar por grupo y
 * cargar más. Los filtros van en la URL (?q=&grupo=) para poder volver
 * atrás o compartir la búsqueda.
 */
export function Biblioteca() {
    const [parametros, setParametros] = useSearchParams();
    const q = parametros.get('q') ?? '';
    const grupo = parametros.get('grupo') ?? '';
    const [texto, setTexto] = useState(q);

    // Espera a que se deje de escribir (300 ms) antes de buscar.
    useEffect(() => {
        const espera = setTimeout(() => {
            if (texto.trim() === q) return;
            setParametros((p) => {
                if (texto.trim()) p.set('q', texto.trim());
                else p.delete('q');
                return p;
            }, { replace: true });
        }, 300);
        return () => clearTimeout(espera);
    }, [texto, q, setParametros]);

    const grupos = useQuery({ queryKey: ['grupos'], queryFn: api.grupos, staleTime: Infinity });
    const lista = useInfiniteQuery({
        queryKey: ['ejercicios', q, grupo],
        queryFn: ({ pageParam, signal }) => api.ejercicios({ q, grupo, page: pageParam }, signal),
        initialPageParam: 1,
        getNextPageParam: (ultima) => (ultima.meta.current_page < ultima.meta.last_page ? ultima.meta.current_page + 1 : undefined),
    });

    const ejercicios = lista.data?.pages.flatMap((pagina) => pagina.data) ?? [];
    const total = lista.data?.pages[0]?.meta.total;

    function elegirGrupo(nuevo: string) {
        setParametros((p) => {
            if (nuevo && nuevo !== grupo) p.set('grupo', nuevo);
            else p.delete('grupo');
            return p;
        });
    }

    return (
        <>
            <Encabezado sobre="Ejercicios" titulo="Biblioteca" />

            <label className="relative block">
                <span className="sr-only">Buscar ejercicio</span>
                <Icono nombre="buscar" className="pointer-events-none absolute top-1/2 left-3.5 size-5 -translate-y-1/2 text-tenue" />
                <input
                    type="search"
                    value={texto}
                    onChange={(e) => setTexto(e.target.value)}
                    placeholder="Press banca, sentadilla, plancha…"
                    className="campo pl-11"
                />
            </label>

            {grupos.data && (
                <div className="-mx-4 mt-3 flex gap-2 overflow-x-auto px-4 pb-1 lg:mx-0 lg:flex-wrap lg:px-0" role="group" aria-label="Grupo muscular">
                    {grupos.data.biblioteca.map((g) => (
                        <button
                            key={g}
                            type="button"
                            aria-pressed={g === grupo}
                            onClick={() => elegirGrupo(g)}
                            className={`shrink-0 rounded-full border px-3.5 py-1.5 text-sm transition ${
                                g === grupo ? 'border-primario bg-primario/15 font-semibold text-primario' : 'border-borde text-tenue hover:text-texto'
                            }`}
                        >
                            {g}
                        </button>
                    ))}
                </div>
            )}

            <div className="mt-4">
                {total !== undefined && (
                    <p className="mb-3 text-sm text-tenue" aria-live="polite">
                        {miles(total)} {total === 1 ? 'ejercicio' : 'ejercicios'}
                    </p>
                )}

                {lista.isPending && <Cargando filas={6} />}
                {lista.error && <ErrorCaja error={lista.error} reintentar={() => lista.refetch()} />}

                {lista.isSuccess && ejercicios.length === 0 && (
                    <Vacio titulo="Sin resultados">Prueba con otra palabra o quita el filtro de grupo.</Vacio>
                )}

                <ul className="grid gap-3 sm:grid-cols-2">
                    {ejercicios.map((ejercicio) => (
                        <li key={ejercicio.id}>
                            <Link
                                to={`/biblioteca/${encodeURIComponent(ejercicio.id)}`}
                                className="tarjeta flex items-center gap-3 p-3 transition hover:border-primario/60"
                            >
                                <Foto src={ejercicio.imagen} className="size-16 shrink-0 rounded-xl object-cover" />
                                <div className="min-w-0">
                                    <p className="line-clamp-2 font-semibold">{ejercicio.nombre}</p>
                                    <p className="mt-0.5 truncate text-sm text-tenue">
                                        {ejercicio.grupo} · {ejercicio.equipo}
                                    </p>
                                </div>
                            </Link>
                        </li>
                    ))}
                </ul>

                {lista.hasNextPage && (
                    <button
                        type="button"
                        onClick={() => lista.fetchNextPage()}
                        disabled={lista.isFetchingNextPage}
                        className="boton-secundario mt-4 w-full"
                    >
                        {lista.isFetchingNextPage ? 'Cargando…' : 'Cargar más'}
                    </button>
                )}
            </div>
        </>
    );
}

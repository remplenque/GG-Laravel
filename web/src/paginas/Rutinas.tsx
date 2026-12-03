import { useQuery } from '@tanstack/react-query';
import { Link } from 'react-router';
import { api } from '../api/endpoints';
import { Cargando, ErrorCaja, Vacio } from '../componentes/Estado';
import { Icono } from '../componentes/Icono';
import { Encabezado } from '../componentes/Marco';

/** Las rutinas de la cuenta, en el orden de la rotación. */
export function Rutinas() {
    const { data, error, isPending, refetch } = useQuery({ queryKey: ['rutinas'], queryFn: api.rutinas });

    return (
        <>
            <Encabezado sobre="Tu rotación" titulo="Rutinas" />

            {isPending && <Cargando />}
            {error && <ErrorCaja error={error} reintentar={() => refetch()} />}

            {data && data.data.length === 0 && (
                <Vacio titulo="Todavía no tienes rutinas">
                    Busca un ejercicio en la{' '}
                    <Link to="/biblioteca" className="font-semibold text-primario hover:underline">
                        biblioteca
                    </Link>{' '}
                    o pídele una al coach en la app completa.
                </Vacio>
            )}

            {data && data.data.length > 0 && (
                <ul className="aparecer grid gap-3 sm:grid-cols-2">
                    {data.data.map((rutina, i) => (
                        <li key={rutina.id}>
                            <Link
                                to={`/rutinas/${rutina.id}`}
                                className="tarjeta group flex h-full items-center gap-4 p-4 transition hover:border-primario/60"
                            >
                                <span className="grid size-12 shrink-0 place-items-center rounded-xl bg-tarjeta-alta font-display text-lg font-bold text-tenue">
                                    {i + 1}
                                </span>
                                <div className="min-w-0 flex-1">
                                    <p className="flex items-center gap-2">
                                        <span className="truncate font-semibold">{rutina.titulo}</span>
                                        {rutina.id === data.siguiente_id && (
                                            <span className="shrink-0 rounded-full bg-primario/15 px-2 py-0.5 text-[11px] font-bold text-primario">
                                                Toca hoy
                                            </span>
                                        )}
                                    </p>
                                    <p className="mt-0.5 truncate text-sm text-tenue">{rutina.resumen}</p>
                                </div>
                                <Icono nombre="flecha-der" className="size-5 text-tenue transition group-hover:translate-x-0.5" />
                            </Link>
                        </li>
                    ))}
                </ul>
            )}
        </>
    );
}

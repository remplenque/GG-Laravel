import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { Link, useNavigate, useParams } from 'react-router';
import { api } from '../api/endpoints';
import { Cargando, ErrorCaja } from '../componentes/Estado';
import { Foto } from '../componentes/Foto';
import { Icono } from '../componentes/Icono';
import { segundos } from '../formato';

/** Detalle de una rutina: sus ejercicios en orden, y borrarla. */
export function RutinaDetalle() {
    const id = Number(useParams().id);
    const navegar = useNavigate();
    const consultas = useQueryClient();
    const [confirmando, setConfirmando] = useState(false);
    const borrar = useMutation({
        mutationFn: () => api.borrarRutina(id),
        onSuccess: async () => {
            consultas.removeQueries({ queryKey: ['rutina', id] });
            await consultas.invalidateQueries({ queryKey: ['rutinas'] });
            await consultas.invalidateQueries({ queryKey: ['inicio'] });
            navegar('/rutinas', { replace: true });
        },
    });

    // Mientras se borra (y después) no se vuelve a pedir: daría 404.
    const { data: rutina, error, isPending, refetch } = useQuery({
        queryKey: ['rutina', id],
        queryFn: () => api.rutina(id),
        enabled: borrar.isIdle || borrar.isError,
    });

    return (
        <>
            <Link to="/rutinas" className="mb-4 inline-flex items-center gap-1 text-sm text-tenue hover:text-texto">
                <Icono nombre="flecha-izq" className="size-4" /> Rutinas
            </Link>

            {isPending && <Cargando filas={5} />}
            {error && <ErrorCaja error={error} reintentar={() => refetch()} />}

            {rutina && (
                <div className="aparecer">
                    <h1 className="font-display text-2xl font-bold sm:text-3xl">{rutina.titulo}</h1>
                    <p className="mt-1 text-sm text-tenue">{rutina.resumen}</p>

                    {(rutina.ejercicios ?? []).length === 0 ? (
                        <p className="tarjeta mt-6 p-5 text-sm text-tenue">
                            Esta rutina está vacía. Agrega ejercicios desde la{' '}
                            <Link to="/biblioteca" className="font-semibold text-primario hover:underline">
                                biblioteca
                            </Link>
                            .
                        </p>
                    ) : (
                        <ol className="mt-6 space-y-3">
                            {rutina.ejercicios?.map((item, i) => (
                                <li key={item.id}>
                                    <Link
                                        to={`/biblioteca/${encodeURIComponent(item.ejercicio_id)}`}
                                        className="tarjeta flex items-center gap-4 p-3 transition hover:border-primario/60"
                                    >
                                        <span className="relative shrink-0">
                                            <Foto src={item.ejercicio?.imagen} className="size-16 rounded-xl object-cover" />
                                            <span className="absolute -top-1.5 -left-1.5 grid size-6 place-items-center rounded-full bg-primario text-xs font-bold text-white">
                                                {i + 1}
                                            </span>
                                        </span>
                                        <div className="min-w-0 flex-1">
                                            <p className="line-clamp-2 font-semibold">{item.ejercicio?.nombre ?? 'Ejercicio'}</p>
                                            <p className="mt-0.5 text-sm text-tenue">
                                                {item.resumen}
                                                {item.descanso_seg > 0 && ` · descanso ${segundos(item.descanso_seg)}`}
                                            </p>
                                            {item.nota && <p className="mt-1 text-xs text-tenue italic">{item.nota}</p>}
                                        </div>
                                    </Link>
                                </li>
                            ))}
                        </ol>
                    )}

                    <div className="mt-8 border-t border-borde pt-6">
                        {borrar.error && <ErrorCaja error={borrar.error} />}
                        {confirmando ? (
                            <div role="alertdialog" aria-labelledby="titulo-borrar" className="tarjeta border-error/40 p-4">
                                <p id="titulo-borrar" className="font-semibold">
                                    ¿Borrar {rutina.nombre}?
                                </p>
                                <p className="mt-1 text-sm text-tenue">Tus entrenamientos ya registrados se conservan.</p>
                                <div className="mt-4 flex gap-2">
                                    <button
                                        type="button"
                                        onClick={() => borrar.mutate()}
                                        disabled={borrar.isPending}
                                        className="inline-flex items-center gap-2 rounded-xl bg-error px-4 py-2.5 text-sm font-semibold text-fondo disabled:opacity-60"
                                    >
                                        {borrar.isPending ? 'Borrando…' : 'Sí, borrar'}
                                    </button>
                                    <button type="button" onClick={() => setConfirmando(false)} className="boton-secundario">
                                        Cancelar
                                    </button>
                                </div>
                            </div>
                        ) : (
                            <button
                                type="button"
                                onClick={() => setConfirmando(true)}
                                className="inline-flex items-center gap-2 text-sm font-medium text-error hover:underline"
                            >
                                <Icono nombre="basura" className="size-4" /> Borrar rutina
                            </button>
                        )}
                    </div>
                </div>
            )}
        </>
    );
}

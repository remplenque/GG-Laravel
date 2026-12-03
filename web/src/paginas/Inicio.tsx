import { useQuery } from '@tanstack/react-query';
import { Link } from 'react-router';
import { api } from '../api/endpoints';
import type { EstadoDia } from '../api/tipos';
import { Cargando, ErrorCaja } from '../componentes/Estado';
import { Icono } from '../componentes/Icono';
import { Encabezado } from '../componentes/Marco';
import { diaRelativo, miles, minutos } from '../formato';
import { useSesion } from '../sesion/Sesion';

const COLOR_DIA: Record<EstadoDia, string> = {
    entrenado: 'bg-primario text-white',
    hoy: 'border-2 border-primario text-primario',
    descanso: 'bg-tarjeta-alta text-tenue',
    futuro: 'border border-borde text-tenue',
};

/** Inicio: racha, la semana, la rutina que toca, la sugerencia y las últimas sesiones. */
export function Inicio() {
    const { usuario } = useSesion();
    const { data, error, isPending, refetch } = useQuery({ queryKey: ['inicio'], queryFn: api.inicio });

    return (
        <>
            <Encabezado sobre="Inicio" titulo={`Hola, ${usuario?.name ?? ''}`} />

            {isPending && <Cargando filas={4} />}
            {error && <ErrorCaja error={error} reintentar={() => refetch()} />}

            {data && (
                <div className="aparecer space-y-4">
                    <section className="tarjeta p-5" aria-labelledby="titulo-racha">
                        <div className="flex items-center justify-between">
                            <h2 id="titulo-racha" className="etiqueta text-tenue">
                                Racha
                            </h2>
                            <span className="text-xs text-tenue">Récord: {data.racha.record} días</span>
                        </div>
                        <p className="mt-2 flex items-center gap-2 font-display text-4xl font-bold">
                            <Icono nombre="llama" className="size-8 text-fuego" />
                            {data.racha.actual}
                            <span className="text-base font-medium text-tenue">{data.racha.actual === 1 ? 'día' : 'días'}</span>
                        </p>
                        <ol className="mt-4 grid grid-cols-7 gap-1.5">
                            {data.racha.dias.map((dia) => (
                                <li key={dia.nombre} className="text-center">
                                    <span
                                        title={`${dia.nombre}: ${dia.estado}`}
                                        className={`mx-auto grid size-9 place-items-center rounded-full text-xs font-bold ${COLOR_DIA[dia.estado]}`}
                                    >
                                        {dia.estado === 'entrenado' ? <Icono nombre="check" className="size-4" /> : dia.inicial}
                                    </span>
                                    <span className="sr-only">
                                        {dia.nombre}: {dia.estado}
                                    </span>
                                </li>
                            ))}
                        </ol>
                    </section>

                    <section className="grid grid-cols-3 gap-3" aria-label="Esta semana">
                        <Dato titulo="Sesiones" valor={`${data.esta_semana.sesiones}/${data.meta}`} />
                        <Dato titulo="Volumen" valor={`${miles(data.esta_semana.volumen)} kg`} />
                        <Dato
                            titulo={data.esta_semana.kcal === null ? 'Tiempo' : 'Kcal'}
                            valor={data.esta_semana.kcal === null ? minutos(data.esta_semana.minutos) : miles(Math.round(data.esta_semana.kcal))}
                        />
                    </section>

                    {data.siguiente ? (
                        <Link to={`/rutinas/${data.siguiente.id}`} className="tarjeta group block p-5 transition hover:border-primario/60">
                            <p className="etiqueta text-primario">Lo que toca</p>
                            <p className="mt-1 font-display text-xl font-bold">{data.siguiente.titulo}</p>
                            <p className="mt-1 text-sm text-tenue">{data.siguiente.resumen}</p>
                            <span className="mt-3 inline-flex items-center gap-1 text-sm font-semibold text-primario">
                                Ver rutina <Icono nombre="flecha-der" className="size-4 transition group-hover:translate-x-0.5" />
                            </span>
                        </Link>
                    ) : (
                        <div className="tarjeta p-5">
                            <p className="font-display text-lg font-semibold">Aún no tienes rutinas</p>
                            <p className="mt-1 text-sm text-tenue">Arma una desde la biblioteca o pídesela al coach en la app completa.</p>
                            <Link to="/biblioteca" className="boton-primario mt-4">
                                Ver la biblioteca
                            </Link>
                        </div>
                    )}

                    {data.sugerencia && (
                        <section className="rounded-2xl border border-ia-borde bg-ia-fondo/80 p-5" aria-labelledby="titulo-sugerencia">
                            <h2 id="titulo-sugerencia" className="etiqueta flex items-center gap-1.5 text-ia">
                                <Icono nombre="chispas" className="size-4" /> Coach IA · Sugerencia de hoy
                            </h2>
                            <p className="mt-2 text-sm leading-relaxed">{data.sugerencia}</p>
                        </section>
                    )}

                    <section aria-labelledby="titulo-ultimas">
                        <h2 id="titulo-ultimas" className="etiqueta mb-2 text-tenue">
                            Últimas sesiones
                        </h2>
                        {data.ultimas.length === 0 ? (
                            <p className="tarjeta p-4 text-sm text-tenue">Cuando registres un entrenamiento, aparecerá aquí.</p>
                        ) : (
                            <ul className="tarjeta divide-y divide-borde">
                                {data.ultimas.map((sesion) => (
                                    <li key={sesion.id} className="flex items-center gap-3 p-4">
                                        <span className="grid size-10 place-items-center rounded-xl bg-primario/15 text-primario">
                                            <Icono nombre="pesa" />
                                        </span>
                                        <div className="min-w-0 flex-1">
                                            <p className="truncate font-medium">{sesion.titulo ?? sesion.nombre}</p>
                                            <p className="text-xs text-tenue">
                                                {diaRelativo(sesion.inicio)} · {minutos(sesion.duracion_minutos)}
                                            </p>
                                        </div>
                                        {sesion.volumen ? <span className="text-sm text-tenue">{miles(sesion.volumen)} kg</span> : null}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>
                </div>
            )}
        </>
    );
}

function Dato({ titulo, valor }: { titulo: string; valor: string }) {
    return (
        <div className="tarjeta p-3.5">
            <p className="etiqueta text-tenue">{titulo}</p>
            <p className="mt-1 font-display text-lg font-bold">{valor}</p>
        </div>
    );
}

import type { ReactNode } from 'react';
import { NavLink, Outlet } from 'react-router';
import { useSesion } from '../sesion/Sesion';
import { Icono, type NombreIcono } from './Icono';

/**
 * El marco de las pantallas con sesión: encabezado con el logo y "Salir",
 * barra inferior en el celular y barra lateral en pantallas anchas.
 *
 * Coach, Registrar y Perfil todavía están solo en la app Blade: el enlace
 * "App completa" lleva allá mientras se migran (docs/FRONTEND.md).
 */
const DESTINOS: { a: string; icono: NombreIcono; etiqueta: string }[] = [
    { a: '/', icono: 'inicio', etiqueta: 'Inicio' },
    { a: '/rutinas', icono: 'lista', etiqueta: 'Rutinas' },
    { a: '/biblioteca', icono: 'libro', etiqueta: 'Biblioteca' },
];

const APP_COMPLETA = import.meta.env.VITE_APP_COMPLETA_URL || 'https://go-gym-blond.vercel.app';

export function Marco() {
    const { usuario, salir } = useSesion();

    return (
        <div className="mx-auto min-h-dvh max-w-5xl lg:grid lg:grid-cols-[14rem_1fr] lg:gap-8 lg:px-6">
            <aside className="hidden lg:block">
                <div className="sticky top-0 flex h-dvh flex-col py-6">
                    <div className="flex items-center gap-3 px-2">
                        <img src="/logo.svg" alt="" className="size-10 rounded-xl" />
                        <span className="font-display text-lg font-bold">Go Gym</span>
                    </div>
                    <nav aria-label="Navegación principal" className="mt-8 space-y-1">
                        {DESTINOS.map((d) => (
                            <NavLink
                                key={d.a}
                                to={d.a}
                                end={d.a === '/'}
                                className={({ isActive }) =>
                                    `flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium transition ${
                                        isActive ? 'bg-primario/15 text-primario' : 'text-tenue hover:bg-tarjeta hover:text-texto'
                                    }`
                                }
                            >
                                <Icono nombre={d.icono} />
                                {d.etiqueta}
                            </NavLink>
                        ))}
                        <a
                            href={APP_COMPLETA}
                            className="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium text-tenue transition hover:bg-tarjeta hover:text-texto"
                        >
                            <Icono nombre="externo" />
                            App completa
                        </a>
                    </nav>
                    <div className="mt-auto flex items-center gap-3 px-2">
                        <span className="grid size-9 place-items-center rounded-full bg-tarjeta-alta text-xs font-bold">{usuario?.iniciales}</span>
                        <span className="flex-1 truncate text-sm">{usuario?.name}</span>
                        <button type="button" onClick={salir} className="rounded-lg p-2 text-tenue hover:text-texto" aria-label="Cerrar sesión">
                            <Icono nombre="salir" />
                        </button>
                    </div>
                </div>
            </aside>

            <div className="flex min-h-dvh flex-col">
                <header className="flex items-center gap-3 px-4 pt-4 lg:hidden">
                    <img src="/logo.svg" alt="" className="size-9 rounded-xl" />
                    <span className="font-display font-bold">Go Gym</span>
                    <a href={APP_COMPLETA} className="ml-auto text-xs font-medium text-tenue hover:text-texto">
                        App completa
                    </a>
                    <button type="button" onClick={salir} className="rounded-lg p-2 text-tenue hover:text-texto" aria-label="Cerrar sesión">
                        <Icono nombre="salir" />
                    </button>
                </header>

                <main className="flex-1 px-4 pt-4 pb-28 lg:px-0 lg:py-8">
                    <Outlet />
                </main>
            </div>

            <nav
                aria-label="Navegación principal"
                className="pb-seguro fixed inset-x-0 bottom-0 z-20 border-t border-borde/80 bg-fondo/85 backdrop-blur-xl lg:hidden"
            >
                <ul className="mx-auto grid h-16 max-w-md grid-cols-3">
                    {DESTINOS.map((d) => (
                        <li key={d.a}>
                            <NavLink
                                to={d.a}
                                end={d.a === '/'}
                                className={({ isActive }) =>
                                    `flex h-full flex-col items-center justify-center gap-1 text-[11px] transition-colors ${
                                        isActive ? 'font-bold text-primario' : 'text-tenue hover:text-texto'
                                    }`
                                }
                            >
                                <Icono nombre={d.icono} />
                                {d.etiqueta}
                            </NavLink>
                        </li>
                    ))}
                </ul>
            </nav>
        </div>
    );
}

/** Título de pantalla con texto chico arriba ("Rutinas", "Hola, Ana"). */
export function Encabezado({ sobre, titulo, children }: { sobre?: string; titulo: string; children?: ReactNode }) {
    return (
        <div className="mb-5 flex items-end justify-between gap-3">
            <div>
                {sobre && <p className="etiqueta text-tenue">{sobre}</p>}
                <h1 className="font-display text-2xl font-bold sm:text-3xl">{titulo}</h1>
            </div>
            {children}
        </div>
    );
}

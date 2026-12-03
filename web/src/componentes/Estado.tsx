import type { ReactNode } from 'react';
import { ErrorApi } from '../api/cliente';
import { Icono } from './Icono';

/** Esqueleto mientras carga: bloques grises con pulso. */
export function Cargando({ filas = 3, etiqueta = 'Cargando…' }: { filas?: number; etiqueta?: string }) {
    return (
        <div role="status" aria-label={etiqueta} className="space-y-3">
            {Array.from({ length: filas }, (_, i) => (
                <div key={i} className="tarjeta h-20 animate-pulse bg-tarjeta-alta/60" />
            ))}
        </div>
    );
}

/** Error de una consulta, con el mensaje de la API y "Reintentar". */
export function ErrorCaja({ error, reintentar }: { error: unknown; reintentar?: () => void }) {
    const mensaje = error instanceof ErrorApi ? error.message : 'Algo salió mal. Intenta de nuevo.';

    return (
        <div role="alert" className="tarjeta flex items-start gap-3 border-error/40 p-4 text-sm">
            <Icono nombre="alerta" className="mt-0.5 size-5 shrink-0 text-error" />
            <div className="flex-1">
                <p>{mensaje}</p>
                {reintentar && (
                    <button type="button" onClick={reintentar} className="mt-2 font-semibold text-primario hover:underline">
                        Reintentar
                    </button>
                )}
            </div>
        </div>
    );
}

/** Pantalla vacía con un mensaje y, si hay, una acción. */
export function Vacio({ titulo, children }: { titulo: string; children?: ReactNode }) {
    return (
        <div className="tarjeta px-6 py-10 text-center">
            <p className="font-display text-lg font-semibold">{titulo}</p>
            {children && <div className="mt-2 text-sm text-tenue">{children}</div>}
        </div>
    );
}

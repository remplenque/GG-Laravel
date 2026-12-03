/**
 * Cliente HTTP de la API: arma la URL, manda el token y convierte las
 * respuestas de error en ErrorApi (con los mensajes de validación por
 * campo). No sabe nada de React.
 */

const BASE = (import.meta.env.VITE_API_URL || '/api/v1').replace(/\/$/, '');

export class ErrorApi extends Error {
    constructor(
        public readonly estado: number,
        mensaje: string,
        /** Errores de validación (422): { campo: ["mensaje", …] }. */
        public readonly errores: Record<string, string[]> = {},
    ) {
        super(mensaje);
        this.name = 'ErrorApi';
    }

    /** El primer mensaje de un campo, para mostrarlo bajo el input. */
    campo(nombre: string): string | undefined {
        return this.errores[nombre]?.[0];
    }
}

/** Dónde se guarda el token. En React Native: expo-secure-store. */
export interface Almacen {
    leer(): string | null;
    guardar(token: string): void;
    borrar(): void;
}

const LLAVE = 'gogym.token';

export const almacenNavegador: Almacen = {
    leer: () => localStorage.getItem(LLAVE),
    guardar: (token) => localStorage.setItem(LLAVE, token),
    borrar: () => localStorage.removeItem(LLAVE),
};

let almacen: Almacen = almacenNavegador;
const alExpirar = new Set<() => void>();

export const token = {
    usar(otro: Almacen) {
        almacen = otro;
    },
    leer: () => almacen.leer(),
    guardar: (valor: string) => almacen.guardar(valor),
    borrar: () => almacen.borrar(),
    /** Avisa cuando la API rechaza el token (vencido o anulado). */
    alExpirar(funcion: () => void) {
        alExpirar.add(funcion);
        return () => alExpirar.delete(funcion);
    },
};

type Metodo = 'GET' | 'POST' | 'PUT' | 'DELETE';

export async function pedir<T>(
    ruta: string,
    {
        metodo = 'GET',
        cuerpo,
        senal,
        conToken,
    }: {
        metodo?: Metodo;
        cuerpo?: unknown;
        senal?: AbortSignal;
        /** Un token que ya no está guardado (al cerrar sesión se borra antes de avisar al servidor). */
        conToken?: string;
    } = {},
): Promise<T> {
    const cabeceras: Record<string, string> = { Accept: 'application/json' };
    const guardado = conToken ?? almacen.leer();
    if (guardado) cabeceras.Authorization = `Bearer ${guardado}`;
    if (cuerpo !== undefined) cabeceras['Content-Type'] = 'application/json';

    let respuesta: Response;
    try {
        respuesta = await fetch(`${BASE}${ruta}`, {
            method: metodo,
            headers: cabeceras,
            body: cuerpo === undefined ? undefined : JSON.stringify(cuerpo),
            signal: senal,
        });
    } catch (error) {
        if (error instanceof DOMException && error.name === 'AbortError') throw error;
        throw new ErrorApi(0, 'No pudimos conectarnos. Revisa tu internet y vuelve a intentarlo.');
    }

    if (respuesta.status === 204) return undefined as T;

    const datos = await respuesta.json().catch(() => null);

    if (!respuesta.ok) {
        if (respuesta.status === 401 && guardado && conToken === undefined) {
            almacen.borrar();
            alExpirar.forEach((funcion) => funcion());
        }

        throw new ErrorApi(
            respuesta.status,
            datos?.message ?? mensajePorEstado(respuesta.status),
            datos?.errors ?? {},
        );
    }

    return datos as T;
}

function mensajePorEstado(estado: number): string {
    if (estado === 429) return 'Hiciste muchas peticiones seguidas. Espera un minuto.';
    if (estado >= 500) return 'Algo falló de nuestro lado. Intenta de nuevo en un rato.';
    return 'No pudimos completar la acción.';
}

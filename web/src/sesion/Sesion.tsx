import { useQueryClient } from '@tanstack/react-query';
import { createContext, use, useCallback, useEffect, useMemo, useState, type ReactNode } from 'react';
import { token } from '../api/cliente';
import { api } from '../api/endpoints';
import type { Usuario } from '../api/tipos';

/**
 * Quién tiene la sesión abierta. Al cargar la app, si hay un token guardado
 * se pide /yo para saber de quién es; si la API lo rechaza (401), el
 * cliente lo borra y aquí se cierra la sesión.
 */
interface Sesion {
    usuario: Usuario | null;
    cargando: boolean;
    entrar(email: string, password: string): Promise<void>;
    registrarse(datos: Parameters<typeof api.registrarse>[0]): Promise<void>;
    salir(): Promise<void>;
}

const Contexto = createContext<Sesion | null>(null);

export function ProveedorSesion({ children }: { children: ReactNode }) {
    const consultas = useQueryClient();
    const [usuario, setUsuario] = useState<Usuario | null>(null);
    const [cargando, setCargando] = useState(() => token.leer() !== null);

    useEffect(() => {
        if (token.leer() === null) return;

        let vigente = true;
        api.yo()
            .then((yo) => vigente && setUsuario(yo))
            .catch(() => vigente && setUsuario(null))
            .finally(() => vigente && setCargando(false));

        return () => {
            vigente = false;
        };
    }, []);

    const cerrar = useCallback(() => {
        setUsuario(null);
        consultas.clear();
    }, [consultas]);

    useEffect(() => {
        const dejar = token.alExpirar(cerrar);
        return () => {
            dejar();
        };
    }, [cerrar]);

    const valor = useMemo<Sesion>(
        () => ({
            usuario,
            cargando,
            entrar: async (email, password) => setUsuario(await api.entrar(email, password)),
            registrarse: async (datos) => setUsuario(await api.registrarse(datos)),
            salir: async () => {
                // api.salir() borra el token antes de su primer await, así
                // que la pantalla cambia sin esperar la respuesta del servidor.
                const anular = api.salir();
                cerrar();
                await anular;
            },
        }),
        [usuario, cargando, cerrar],
    );

    return <Contexto value={valor}>{children}</Contexto>;
}

export function useSesion(): Sesion {
    const sesion = use(Contexto);
    if (sesion === null) throw new Error('useSesion va dentro de <ProveedorSesion>.');
    return sesion;
}

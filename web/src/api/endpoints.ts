/** Una función por ruta de la API (docs/API.md). */

import { pedir, token } from './cliente';
import type {
    Ejercicio,
    FichaEjercicio,
    Grupos,
    Inicio,
    ListaRutinas,
    Paginado,
    RespuestaSesion,
    Rutina,
    Usuario,
} from './tipos';

const DISPOSITIVO = 'Web';

function consulta(parametros: Record<string, string | number | undefined>): string {
    const texto = new URLSearchParams(
        Object.entries(parametros).filter((par): par is [string, string | number] => par[1] !== undefined && par[1] !== '')
            .map(([llave, valor]) => [llave, String(valor)]),
    ).toString();

    return texto ? `?${texto}` : '';
}

export const api = {
    async entrar(email: string, password: string): Promise<Usuario> {
        const sesion = await pedir<RespuestaSesion>('/auth/login', {
            metodo: 'POST',
            cuerpo: { email, password, dispositivo: DISPOSITIVO },
        });
        token.guardar(sesion.token);
        return sesion.usuario;
    },

    async registrarse(datos: { name: string; email: string; password: string; password_confirmation: string }): Promise<Usuario> {
        const sesion = await pedir<RespuestaSesion>('/auth/registro', {
            metodo: 'POST',
            cuerpo: { ...datos, dispositivo: DISPOSITIVO },
        });
        token.guardar(sesion.token);
        return sesion.usuario;
    },

    /**
     * Borra el token al tiro (la app sale aunque no haya red o el servidor
     * tarde) y después lo anula en el servidor. Si eso falla, el token vence
     * solo a los 90 días.
     */
    async salir(): Promise<void> {
        const anterior = token.leer();
        token.borrar();
        if (anterior) {
            await pedir<void>('/auth/logout', { metodo: 'POST', conToken: anterior }).catch(() => undefined);
        }
    },

    yo: () => pedir<{ data: Usuario }>('/yo').then((r) => r.data),

    inicio: () => pedir<Inicio>('/inicio'),

    rutinas: () => pedir<ListaRutinas>('/rutinas'),
    rutina: (id: number) => pedir<{ data: Rutina }>(`/rutinas/${id}`).then((r) => r.data),
    borrarRutina: (id: number) => pedir<void>(`/rutinas/${id}`, { metodo: 'DELETE' }),
    agregarEjercicio: (rutinaId: number, ejercicioId: string) =>
        pedir<{ data: Rutina }>(`/rutinas/${rutinaId}/ejercicios`, {
            metodo: 'POST',
            cuerpo: { ejercicio_id: ejercicioId },
        }).then((r) => r.data),

    ejercicios: (filtros: { q?: string; grupo?: string; page?: number }, senal?: AbortSignal) =>
        pedir<Paginado<Ejercicio>>(`/ejercicios${consulta(filtros)}`, { senal }),
    grupos: () => pedir<Grupos>('/ejercicios/grupos'),
    ejercicio: (id: string) => pedir<FichaEjercicio>(`/ejercicios/${encodeURIComponent(id)}`),
};

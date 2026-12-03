import { vi } from 'vitest';

/** Reemplaza fetch por respuestas fijas, en orden. Devuelve el mock para revisar las llamadas. */
export function simularFetch(...respuestas: { estado?: number; cuerpo?: unknown }[]) {
    const mock = vi.fn();
    for (const { estado = 200, cuerpo } of respuestas) {
        mock.mockResolvedValueOnce(
            new Response(estado === 204 ? null : JSON.stringify(cuerpo ?? {}), {
                status: estado,
                headers: { 'Content-Type': 'application/json' },
            }),
        );
    }
    vi.stubGlobal('fetch', mock);
    return mock;
}

export const usuarioDePrueba = {
    id: 1,
    name: 'Ana',
    apellido: '',
    email: 'ana@example.com',
    iniciales: 'A',
    objetivo: null,
    nivel: null,
    peso_kg: null,
    dias_entrenamiento: [],
    hora_entrenamiento: null,
    es_demo: false,
    creado: null,
};

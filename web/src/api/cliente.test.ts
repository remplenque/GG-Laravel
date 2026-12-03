import { describe, expect, it, vi } from 'vitest';
import { simularFetch } from '../pruebas/respuestas';
import { ErrorApi, pedir, token } from './cliente';
import { api } from './endpoints';

describe('cliente de la API', () => {
    it('manda el token guardado y pide JSON', async () => {
        token.guardar('1|gogym_abc');
        const fetch = simularFetch({ cuerpo: { data: [] } });

        await pedir('/rutinas');

        const [url, opciones] = fetch.mock.calls[0]!;
        expect(url).toBe('/api/v1/rutinas');
        expect(opciones.headers).toMatchObject({ Accept: 'application/json', Authorization: 'Bearer 1|gogym_abc' });
    });

    it('convierte un 422 en ErrorApi con los errores por campo', async () => {
        simularFetch({ estado: 422, cuerpo: { message: 'El nombre es obligatorio.', errors: { nombre: ['El nombre es obligatorio.'] } } });

        const error = await pedir('/rutinas', { metodo: 'POST', cuerpo: {} }).catch((e: unknown) => e);

        expect(error).toBeInstanceOf(ErrorApi);
        expect((error as ErrorApi).estado).toBe(422);
        expect((error as ErrorApi).campo('nombre')).toBe('El nombre es obligatorio.');
    });

    it('con un 401 borra el token y avisa que la sesión venció', async () => {
        token.guardar('1|gogym_vencido');
        const aviso = vi.fn();
        const dejar = token.alExpirar(aviso);
        simularFetch({ estado: 401, cuerpo: { message: 'Inicia sesión para continuar.' } });

        await expect(pedir('/yo')).rejects.toThrow('Inicia sesión para continuar.');

        expect(token.leer()).toBeNull();
        expect(aviso).toHaveBeenCalledOnce();
        dejar();
    });

    it('sin conexión responde con un mensaje claro', async () => {
        vi.stubGlobal('fetch', vi.fn().mockRejectedValue(new TypeError('Failed to fetch')));

        await expect(pedir('/inicio')).rejects.toMatchObject({ estado: 0, message: expect.stringContaining('internet') });
    });

    it('un 204 no intenta leer JSON', async () => {
        simularFetch({ estado: 204 });

        await expect(pedir('/rutinas/1', { metodo: 'DELETE' })).resolves.toBeUndefined();
    });

    it('al salir borra el token sin esperar al servidor y lo anula con el valor que tenía', async () => {
        token.guardar('1|gogym_abc');
        let responder: (r: Response) => void = () => {};
        const fetch = vi.fn(() => new Promise<Response>((ok) => (responder = ok)));
        vi.stubGlobal('fetch', fetch);

        const salida = api.salir();

        expect(token.leer()).toBeNull();
        const [url, opciones] = fetch.mock.calls[0] as unknown as [string, RequestInit];
        expect(url).toBe('/api/v1/auth/logout');
        expect(opciones.headers).toMatchObject({ Authorization: 'Bearer 1|gogym_abc' });

        responder(new Response(null, { status: 204 }));
        await expect(salida).resolves.toBeUndefined();
    });

    it('si el servidor no responde, salir igual termina', async () => {
        token.guardar('1|gogym_abc');
        vi.stubGlobal('fetch', vi.fn().mockRejectedValue(new TypeError('Failed to fetch')));

        await expect(api.salir()).resolves.toBeUndefined();
        expect(token.leer()).toBeNull();
    });
});

import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { createMemoryRouter } from 'react-router';
import { RouterProvider } from 'react-router/dom';
import { describe, expect, it } from 'vitest';
import { token } from '../api/cliente';
import { simularFetch, usuarioDePrueba } from '../pruebas/respuestas';
import { ProveedorSesion } from '../sesion/Sesion';
import { Entrar } from './Entrar';

function montar() {
    const enrutador = createMemoryRouter(
        [
            { path: '/entrar', element: <Entrar modo="entrar" /> },
            { path: '/', element: <p>Pantalla de inicio</p> },
        ],
        { initialEntries: ['/entrar'] },
    );

    render(
        <QueryClientProvider client={new QueryClient()}>
            <ProveedorSesion>
                <RouterProvider router={enrutador} />
            </ProveedorSesion>
        </QueryClientProvider>,
    );
}

describe('Entrar', () => {
    it('muestra el error de la API bajo el campo', async () => {
        simularFetch({ estado: 422, cuerpo: { message: 'Credenciales incorrectas.', errors: { email: ['Estas credenciales no coinciden.'] } } });
        montar();

        await userEvent.type(screen.getByLabelText('Correo'), 'ana@example.com');
        await userEvent.type(screen.getByLabelText('Contraseña'), 'mala');
        await userEvent.click(screen.getByRole('button', { name: 'Entrar' }));

        expect(await screen.findByText('Estas credenciales no coinciden.')).toBeInTheDocument();
        expect(screen.getByLabelText('Correo')).toHaveAttribute('aria-invalid', 'true');
        expect(token.leer()).toBeNull();
    });

    it('guarda el token y entra', async () => {
        simularFetch({ cuerpo: { token: '1|gogym_abc', tipo: 'Bearer', usuario: usuarioDePrueba } });
        montar();

        await userEvent.type(screen.getByLabelText('Correo'), 'ana@example.com');
        await userEvent.type(screen.getByLabelText('Contraseña'), 'una-clave-larga');
        await userEvent.click(screen.getByRole('button', { name: 'Entrar' }));

        expect(await screen.findByText('Pantalla de inicio')).toBeInTheDocument();
        expect(token.leer()).toBe('1|gogym_abc');
    });
});

import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import { ErrorApi } from './api/cliente';
import { App } from './App';
import { ProveedorSesion } from './sesion/Sesion';
import './index.css';

const consultas = new QueryClient({
    defaultOptions: {
        queries: {
            staleTime: 30_000,
            // Un 4xx no se arregla reintentando (no existe, sin permiso…).
            retry: (intentos, error) => intentos < 2 && !(error instanceof ErrorApi && error.estado >= 400 && error.estado < 500),
        },
    },
});

createRoot(document.getElementById('app')!).render(
    <StrictMode>
        <QueryClientProvider client={consultas}>
            <ProveedorSesion>
                <App />
            </ProveedorSesion>
        </QueryClientProvider>
    </StrictMode>,
);

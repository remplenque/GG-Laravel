import { Navigate, Outlet, createBrowserRouter, useLocation } from 'react-router';
import { RouterProvider } from 'react-router/dom';
import { Marco } from './componentes/Marco';
import { Biblioteca } from './paginas/Biblioteca';
import { Ejercicio } from './paginas/Ejercicio';
import { Entrar } from './paginas/Entrar';
import { Inicio } from './paginas/Inicio';
import { NoEncontrada } from './paginas/NoEncontrada';
import { RutinaDetalle } from './paginas/RutinaDetalle';
import { Rutinas } from './paginas/Rutinas';
import { useSesion } from './sesion/Sesion';

/** Las pantallas con sesión: sin sesión se va a /entrar y después se vuelve. */
function ConSesion() {
    const { usuario, cargando } = useSesion();
    const ubicacion = useLocation();

    if (cargando) {
        return (
            <div role="status" aria-label="Cargando" className="grid min-h-dvh place-items-center">
                <img src="/logo.svg" alt="" className="size-14 animate-pulse rounded-2xl" />
            </div>
        );
    }

    if (usuario === null) {
        return <Navigate to="/entrar" replace state={{ desde: ubicacion.pathname + ubicacion.search }} />;
    }

    return <Outlet />;
}

/** Entrar y Registro: con sesión abierta no tiene sentido verlas. */
function SinSesion() {
    const { usuario, cargando } = useSesion();
    if (cargando) return null;
    return usuario ? <Navigate to="/" replace /> : <Outlet />;
}

export const rutas = [
    {
        element: <SinSesion />,
        children: [
            // key: al pasar de una a otra se arma un formulario nuevo, sin
            // los datos ni el error de la anterior.
            { path: '/entrar', element: <Entrar key="entrar" modo="entrar" /> },
            { path: '/registro', element: <Entrar key="registro" modo="registro" /> },
        ],
    },
    {
        element: <ConSesion />,
        children: [
            {
                element: <Marco />,
                children: [
                    { path: '/', element: <Inicio /> },
                    { path: '/rutinas', element: <Rutinas /> },
                    { path: '/rutinas/:id', element: <RutinaDetalle /> },
                    { path: '/biblioteca', element: <Biblioteca /> },
                    { path: '/biblioteca/:id', element: <Ejercicio /> },
                    { path: '*', element: <NoEncontrada /> },
                ],
            },
        ],
    },
];

const enrutador = createBrowserRouter(rutas);

export function App() {
    return <RouterProvider router={enrutador} />;
}

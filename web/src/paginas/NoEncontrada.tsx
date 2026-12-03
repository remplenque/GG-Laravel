import { Link } from 'react-router';

export function NoEncontrada() {
    return (
        <div className="py-16 text-center">
            <p className="font-display text-6xl font-bold texto-marca">404</p>
            <h1 className="mt-4 font-display text-xl font-semibold">Esta página no existe</h1>
            <Link to="/" className="boton-primario mt-6">
                Volver al inicio
            </Link>
        </div>
    );
}

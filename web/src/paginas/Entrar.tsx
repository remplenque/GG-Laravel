import { useState, type FormEvent } from 'react';
import { Link, useLocation, useNavigate } from 'react-router';
import { ErrorApi } from '../api/cliente';
import { useSesion } from '../sesion/Sesion';

/** Pantalla de entrada (login) y de crear cuenta: es el mismo formulario. */
export function Entrar({ modo }: { modo: 'entrar' | 'registro' }) {
    const { entrar, registrarse } = useSesion();
    const navegar = useNavigate();
    const desde = (useLocation().state as { desde?: string } | null)?.desde ?? '/';
    const [error, setError] = useState<ErrorApi | null>(null);
    const [enviando, setEnviando] = useState(false);
    const registro = modo === 'registro';

    async function enviar(evento: FormEvent<HTMLFormElement>) {
        evento.preventDefault();
        const datos = new FormData(evento.currentTarget);
        const texto = (campo: string) => String(datos.get(campo) ?? '');

        setEnviando(true);
        setError(null);
        try {
            if (registro) {
                await registrarse({
                    name: texto('name'),
                    email: texto('email'),
                    password: texto('password'),
                    password_confirmation: texto('password_confirmation'),
                });
            } else {
                await entrar(texto('email'), texto('password'));
            }
            navegar(desde, { replace: true });
        } catch (e) {
            setError(e instanceof ErrorApi ? e : new ErrorApi(0, 'Algo salió mal. Intenta de nuevo.'));
        } finally {
            setEnviando(false);
        }
    }

    // Un error general (sin campo) va arriba; los de cada campo, bajo el input.
    const general = error && Object.keys(error.errores).length === 0 ? error.message : null;

    return (
        <main className="mx-auto flex min-h-dvh max-w-sm flex-col justify-center px-5 py-10">
            <img src="/logo.svg" alt="" className="mx-auto size-16 rounded-2xl" />
            <h1 className="mt-6 text-center font-display text-3xl font-bold">
                {registro ? 'Crea tu cuenta' : <>Entra a <span className="texto-marca">Go Gym</span></>}
            </h1>
            <p className="mt-2 text-center text-sm text-tenue">
                {registro ? 'Registra tus entrenamientos y arma tus rutinas.' : 'Tus rutinas y tu progreso te esperan.'}
            </p>

            <form onSubmit={enviar} noValidate className="tarjeta mt-8 space-y-4 p-5">
                {general && (
                    <p role="alert" className="rounded-lg bg-error/10 px-3 py-2 text-sm text-error">
                        {general}
                    </p>
                )}
                {registro && <Campo nombre="name" etiqueta="Nombre" autoComplete="given-name" error={error?.campo('name')} />}
                <Campo nombre="email" etiqueta="Correo" tipo="email" autoComplete="username" error={error?.campo('email')} />
                <Campo
                    nombre="password"
                    etiqueta="Contraseña"
                    tipo="password"
                    autoComplete={registro ? 'new-password' : 'current-password'}
                    error={error?.campo('password')}
                />
                {registro && (
                    <Campo nombre="password_confirmation" etiqueta="Repite la contraseña" tipo="password" autoComplete="new-password" />
                )}
                <button type="submit" disabled={enviando} className="boton-primario w-full">
                    {enviando ? 'Un momento…' : registro ? 'Crear cuenta' : 'Entrar'}
                </button>
            </form>

            <p className="mt-6 text-center text-sm text-tenue">
                {registro ? '¿Ya tienes cuenta? ' : '¿Primera vez? '}
                <Link to={registro ? '/entrar' : '/registro'} className="font-semibold text-primario hover:underline">
                    {registro ? 'Entra' : 'Crea tu cuenta'}
                </Link>
            </p>
        </main>
    );
}

function Campo(props: { nombre: string; etiqueta: string; tipo?: string; autoComplete?: string; error?: string }) {
    const id = `campo-${props.nombre}`;

    return (
        <div>
            <label htmlFor={id} className="mb-1.5 block text-sm font-medium">
                {props.etiqueta}
            </label>
            <input
                id={id}
                name={props.nombre}
                type={props.tipo ?? 'text'}
                autoComplete={props.autoComplete}
                required
                aria-invalid={props.error ? true : undefined}
                aria-describedby={props.error ? `${id}-error` : undefined}
                className="campo"
            />
            {props.error && (
                <p id={`${id}-error`} className="mt-1.5 text-sm text-error">
                    {props.error}
                </p>
            )}
        </div>
    );
}

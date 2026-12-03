import { useState } from 'react';
import { Icono } from './Icono';

/**
 * Imagen de un ejercicio. Si no hay o no carga (algunas fichas no tienen
 * la foto final), muestra el ícono de la pesa, o nada con sinRespaldo.
 */
export function Foto({ src, alt = '', className = '', sinRespaldo = false }: { src: string | null | undefined; alt?: string; className?: string; sinRespaldo?: boolean }) {
    const [rota, setRota] = useState(false);

    if (!src || rota) {
        return sinRespaldo ? null : (
            <span className={`grid place-items-center bg-tarjeta-alta text-tenue ${className}`}>
                <Icono nombre="pesa" />
            </span>
        );
    }

    return <img src={src} alt={alt} loading="lazy" decoding="async" onError={() => setRota(true)} className={`bg-white ${className}`} />;
}

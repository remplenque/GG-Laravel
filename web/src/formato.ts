/** Números y fechas en español de Chile, como en la app Blade (App\Support\Formato). */

const MILES = new Intl.NumberFormat('es-CL', { maximumFractionDigits: 1 });

export const miles = (numero: number) => MILES.format(numero);

export function minutos(total: number): string {
    if (total < 60) return `${total} min`;
    const horas = Math.floor(total / 60);
    const resto = total % 60;
    return resto === 0 ? `${horas} h` : `${horas} h ${resto} min`;
}

const DIA = new Intl.DateTimeFormat('es-CL', { weekday: 'long', day: 'numeric', month: 'long' });

/** "Hoy", "Ayer" o "lunes 1 de diciembre". */
export function diaRelativo(iso: string, hoy = new Date()): string {
    const fecha = new Date(iso);
    const dias = Math.round((inicioDelDia(hoy) - inicioDelDia(fecha)) / 86_400_000);
    if (dias === 0) return 'Hoy';
    if (dias === 1) return 'Ayer';
    const texto = DIA.format(fecha).replace(',', '');
    return texto.charAt(0).toUpperCase() + texto.slice(1);
}

function inicioDelDia(fecha: Date): number {
    return new Date(fecha.getFullYear(), fecha.getMonth(), fecha.getDate()).getTime();
}

export const segundos = (s: number) => (s >= 60 ? `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')} min` : `${s} s`);

/**
 * Tipos de la API REST v1 (docs/API.md). Son la forma exacta del JSON que
 * devuelve Laravel (app/Http/Resources). Esta carpeta (src/api) no depende
 * de React ni del navegador: la app móvil en React Native la puede copiar o
 * compartir tal cual.
 */

export interface Usuario {
    id: number;
    name: string;
    apellido: string;
    email: string;
    iniciales: string;
    objetivo: string | null;
    nivel: string | null;
    peso_kg: number | null;
    /** 0 = lunes … 6 = domingo. */
    dias_entrenamiento: number[];
    hora_entrenamiento: string | null;
    es_demo: boolean;
    creado: string | null;
}

export interface Ejercicio {
    id: string;
    nombre: string;
    grupo: string;
    categoria: string;
    equipo: string;
    nivel: string;
    peso_corporal: boolean;
    imagen: string | null;
    es_wger: boolean;
}

export interface EjercicioCompleto extends Ejercicio {
    imagen_final: string | null;
    descripcion: string;
    instrucciones: string[];
    consejos: string[];
    musculos: string[];
    musculos_secundarios: string[];
    met: number;
}

export interface MarcaSerie {
    kg: number | null;
    reps: number | null;
}

export interface FichaEjercicio {
    data: EjercicioCompleto;
    marcas: { ultima_vez: MarcaSerie | null; mejor: MarcaSerie | null };
}

export interface RutinaEjercicio {
    id: number;
    ejercicio_id: string;
    orden: number;
    series: number;
    /** 0 = al fallo o por tiempo. */
    repeticiones: number;
    descanso_seg: number;
    carga: string;
    nota: string | null;
    /** "4 × 8 · RPE 7" */
    resumen: string;
    ejercicio?: Ejercicio;
}

export interface Rutina {
    id: number;
    nombre: string;
    titulo: string;
    categoria: string;
    nivel: string | null;
    minutos: number;
    resumen: string;
    grupos?: string[];
    ejercicios?: RutinaEjercicio[];
    creada: string | null;
}

export interface Serie {
    id: number;
    ejercicio_id: string;
    orden: number;
    numero: number;
    kg: number | null;
    reps: number | null;
    rpe: number | null;
    volumen: number;
    ejercicio?: { id: string; nombre: string; grupo: string } | null;
}

export interface Entrenamiento {
    id: number;
    rutina_id: number | null;
    nombre: string;
    inicio: string;
    fin: string | null;
    duracion_minutos: number;
    titulo?: string;
    grupo_principal?: string | null;
    volumen?: number;
    series?: Serie[];
}

export type EstadoDia = 'entrenado' | 'hoy' | 'descanso' | 'futuro';

export interface Inicio {
    hoy: string;
    racha: {
        actual: number;
        record: number;
        dias: { inicial: string; nombre: string; estado: EstadoDia }[];
    };
    meta: number;
    perfil_incompleto: boolean;
    esta_semana: { sesiones: number; volumen: number; minutos: number; kcal: number | null };
    siguiente: Rutina | null;
    sugerencia: string | null;
    ultimas: Entrenamiento[];
}

export interface ListaRutinas {
    data: Rutina[];
    siguiente_id: number | null;
}

export interface Paginado<T> {
    data: T[];
    meta: { current_page: number; last_page: number; per_page: number; total: number };
}

export interface Grupos {
    biblioteca: string[];
    wger: string[];
}

export interface RespuestaSesion {
    token: string;
    tipo: 'Bearer';
    usuario: Usuario;
}

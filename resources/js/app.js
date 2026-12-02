import Alpine from 'alpinejs';

import contar from './modulos/contar';
import { iniciarProgresoNavegacion } from './modulos/navegacion';
import { confeti } from './modulos/confeti';
import coach from './modulos/coach';
import registro from './modulos/registro';
import busqueda from './modulos/busqueda';
import editorRutina from './modulos/editor-rutina';
import instalarApp, { registrarServiceWorker } from './modulos/pwa';

window.Alpine = Alpine;
window.confeti = confeti;

/*
 * Go Gym usa Alpine.js para todo lo que pasa en el navegador sin recargar la
 * página. Cada pieza vive en su archivo dentro de ./modulos:
 *
 *   - x-contar:   números que cuentan desde 0 (Inicio, Perfil).
 *   - coach:      el chat del Coach IA con envío sin recargar.
 *   - registro:   cronómetro, series hechas y descanso al registrar.
 *   - busqueda:   búsqueda en vivo de la biblioteca.
 *   - editorRutina: crear/editar una rutina (ordenar, quitar, agregar ejercicios).
 *   - navegación: barra de progreso arriba mientras carga otra página.
 *   - confeti:    celebración al guardar un entrenamiento o batir un récord.
 *   - pwa:        service worker (modo offline) e "Instalar app".
 *
 * Todo es mejora progresiva: sin JavaScript, los formularios y enlaces
 * funcionan igual (Blade + POST normales).
 */
Alpine.directive('contar', contar);
Alpine.data('coach', coach);
Alpine.data('registro', registro);
Alpine.data('busqueda', busqueda);
Alpine.data('editorRutina', editorRutina);
Alpine.data('instalarApp', instalarApp);

registrarServiceWorker();

/* Toast: se cierra solo pasado "duracion" (ms) salvo que sea un error. */
Alpine.data('toast', (duracion = 4500) => ({
    visible: true,
    init() {
        if (duracion > 0) {
            setTimeout(() => (this.visible = false), duracion);
        }
    },
}));

iniciarProgresoNavegacion();

Alpine.start();

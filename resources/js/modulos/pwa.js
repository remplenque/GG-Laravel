/*
 * Go Gym como app instalable (PWA).
 *
 * - registrarServiceWorker(): activa /sw.js solo en el build de producción
 *   (con `npm run dev` no, para no servir assets viejos desde el caché).
 * - instalarApp: el componente Alpine detrás de <x-instalar-app>.
 *     · Android / Chrome / Edge: el navegador avisa con "beforeinstallprompt"
 *       que la app se puede instalar; se guarda el evento y el botón
 *       "Instalar" abre el diálogo nativo.
 *     · iPhone / iPad: Safari no tiene ese evento, así que se muestran los
 *       pasos (Compartir → "Agregar a inicio").
 *     · Ya instalada (se abrió como app): no se muestra nada.
 */

let eventoInstalar = null;

// Se escucha apenas carga el script: el evento puede llegar antes de que
// Alpine arme los componentes.
window.addEventListener('beforeinstallprompt', (evento) => {
    evento.preventDefault();
    eventoInstalar = evento;
    window.dispatchEvent(new CustomEvent('gogym:instalable'));
});

export function registrarServiceWorker() {
    if (!import.meta.env.PROD || !('serviceWorker' in navigator)) {
        return;
    }

    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/sw.js').catch(() => {
            // Sin service worker la app funciona igual, solo sin modo offline.
        });
    });
}

const esIos = () => /iphone|ipad|ipod/i.test(navigator.userAgent)
    || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);

const yaInstalada = () => window.matchMedia('(display-mode: standalone)').matches
    || window.navigator.standalone === true;

export default (descartable = false) => ({
    instalable: eventoInstalar !== null,
    ios: esIos(),
    instalada: yaInstalada(),
    descartada: descartable && localStorage.getItem('gogym:instalar-descartado') === '1',
    pasosIos: false,

    get visible() {
        return !this.instalada && !this.descartada && (this.instalable || this.ios);
    },

    init() {
        window.addEventListener('gogym:instalable', () => (this.instalable = true));
        window.addEventListener('appinstalled', () => {
            this.instalada = true;
            eventoInstalar = null;
        });
    },

    async instalar() {
        if (this.ios) {
            this.pasosIos = !this.pasosIos;
            return;
        }
        if (!eventoInstalar) {
            return;
        }

        eventoInstalar.prompt();
        const { outcome } = await eventoInstalar.userChoice;
        eventoInstalar = null;
        this.instalable = false;
        this.instalada = outcome === 'accepted';
    },

    descartar() {
        localStorage.setItem('gogym:instalar-descartado', '1');
        this.descartada = true;
    },
});

/*
 * Editor de rutinas (crear y editar, resources/views/rutinas/editar.blade.php).
 *
 * La lista de ejercicios vive aquí y el formulario se dibuja a partir de ella
 * (x-for): así se puede reordenar, quitar (con deshacer) y agregar sin
 * recargar. Al guardar se envía la lista en su orden; el servidor la deja
 * igual en la base de datos (RutinaController@sincronizar).
 *
 *   - Buscador: hoja que sube desde abajo con dos fuentes, la biblioteca
 *     (base de datos) y wger. Pide JSON a /ejercicios/buscar. Tocar un
 *     resultado lo agrega; tocarlo otra vez lo saca (mientras la hoja siga
 *     abierta).
 *   - Cambios sin guardar: al tocar un enlace de la app pregunta antes de
 *     salir; al recargar o cerrar la pestaña, el navegador avisa solo.
 */

/** Valores con que entra un ejercicio nuevo (los mismos del servidor). */
const NUEVO = { series: 3, repeticiones: 10, descanso_seg: 90, carga: '', nota: '' };

let contador = 0;

/** Agrega lo que necesita la vista: una clave estable para x-for y estados. */
function preparar(fila) {
    return {
        ...fila,
        errores: fila.errores ?? [],
        _clave: ++contador,
        // "Carga y nota" se abre sola si hay un error que ver ahí.
        _detalles: (fila.errores ?? []).some((e) => /carga|nota/i.test(e)),
        _enHoja: false,
    };
}

/** El id que tendrá en la tabla `ejercicios` ("barbell-bench-press" o "wger-73"). */
function claveDe(fila) {
    return fila.ejercicio_id ?? `wger-${fila.wger_id}`;
}

export default ({ filas = [], buscarUrl = '', abrir = false, maximo = 30, creando = false, sucio = false } = {}) => {
    // Respuestas ya pedidas al buscador: volver a una pestaña o a un filtro
    // no repite la búsqueda. Fuera del objeto para que Alpine no la observe.
    const respuestas = new Map();
    let controlador = null;
    let espera = null;
    let temporizadorDeshacer = null;
    let origenFoco = null;

    return {
        filas: filas.map(preparar),
        maximo,
        creando,
        // Si volvió con errores de validación, lo enviado aún no se guarda.
        sucio,
        enviando: false,
        faltanEjercicios: false,
        quitada: null,
        resaltada: null,
        aviso: '',
        salida: null,

        hoja: false,
        fuente: 'catalogo',
        q: '',
        grupo: '',
        resultados: [],
        hayMas: false,
        cargando: false,
        error: false,

        init() {
            // El botón "Guardar" está en el pie de la página, fuera de este
            // componente: se entera de los cambios por este evento.
            this.$watch('sucio', (valor) => window.dispatchEvent(new CustomEvent('rutina-cambio', { detail: valor })));

            window.addEventListener('beforeunload', (evento) => {
                if (this.sucio && !this.enviando) {
                    evento.preventDefault();
                    evento.returnValue = '';
                }
            });

            // Enlaces de la app con cambios sin guardar: en vez del aviso del
            // navegador, se muestra el propio (con la opción de guardar). Va en
            // "captura" para correr antes que la barra de progreso.
            document.addEventListener(
                'click',
                (evento) => {
                    const enlace = evento.target.closest?.('a[href]');
                    if (!enlace || !this.sucio || this.enviando || evento.defaultPrevented) return;
                    if (evento.button !== 0 || evento.metaKey || evento.ctrlKey || evento.shiftKey || evento.altKey) return;
                    if (enlace.target && enlace.target !== '_self') return;
                    if (new URL(enlace.href, location.href).origin !== location.origin) return;

                    evento.preventDefault();
                    this.salida = enlace.href;
                },
                true,
            );

            if (abrir) {
                this.$nextTick(() => this.abrirBuscador());
            }
        },

        get lleno() {
            return this.filas.length >= this.maximo;
        },

        get agregadosHoja() {
            return this.filas.filter((f) => f._enHoja).length;
        },

        // ===================== Lista =====================

        mover(indice, paso) {
            const destino = indice + paso;
            if (destino < 0 || destino >= this.filas.length) return;

            const [fila] = this.filas.splice(indice, 1);
            this.filas.splice(destino, 0, fila);
            this.sucio = true;
            this.anunciar(`${fila.nombre}: lugar ${destino + 1} de ${this.filas.length}`);

            // El foco sigue al botón que se tocó, ya en su nuevo lugar. Si
            // llegó al borde (botón desactivado), pasa al otro.
            this.$nextTick(() => {
                const caja = document.getElementById(`fila-${fila._clave}`);
                const boton = caja?.querySelector(`[data-mover="${paso}"]:not(:disabled)`) ?? caja?.querySelector('[data-mover]:not(:disabled)');
                boton?.focus();
            });
        },

        quitar(indice) {
            const [fila] = this.filas.splice(indice, 1);
            this.quitada = { fila, indice };
            this.sucio = true;
            this.anunciar(`Quitaste ${fila.nombre}`);

            clearTimeout(temporizadorDeshacer);
            temporizadorDeshacer = setTimeout(() => (this.quitada = null), 6000);
        },

        deshacer() {
            if (!this.quitada) return;

            const { fila, indice } = this.quitada;
            this.filas.splice(Math.min(indice, this.filas.length), 0, fila);
            this.quitada = null;
            clearTimeout(temporizadorDeshacer);
            this.anunciar(`Volvió ${fila.nombre}`);
            this.resaltar(fila);
        },

        /** Botones − y +: suma el paso sin salirse del rango permitido. */
        ajustar(fila, campo, paso, minimo, maximo) {
            const actual = Number(fila[campo]) || 0;
            fila[campo] = Math.min(maximo, Math.max(minimo, actual + paso));
            this.sucio = true;
        },

        /** "40 kg · bajar lento" para el botón cerrado de "Carga y nota". */
        resumenDetalles(fila) {
            return [fila.carga, fila.nota].map((t) => String(t ?? '').trim()).filter(Boolean).join(' · ');
        },

        resaltar(fila) {
            this.resaltada = fila._clave;
            this.$nextTick(() => document.getElementById(`fila-${fila._clave}`)?.scrollIntoView({ block: 'center', behavior: 'smooth' }));
            setTimeout(() => {
                if (this.resaltada === fila._clave) this.resaltada = null;
            }, 1800);
        },

        /** Texto para lectores de pantalla (región aria-live). */
        anunciar(texto) {
            this.aviso = '';
            this.$nextTick(() => (this.aviso = texto));
        },

        // ===================== Guardar y salir =====================

        alEnviar(evento) {
            if (this.creando && this.filas.length === 0) {
                evento.preventDefault();
                this.faltanEjercicios = true;
                this.abrirBuscador();
                return;
            }
            this.enviando = true;
        },

        guardarYSalir() {
            this.salida = null;
            this.$refs.formulario.requestSubmit();
        },

        salirSinGuardar() {
            const destino = this.salida;
            this.sucio = false;
            this.salida = null;
            location.href = destino;
        },

        // ===================== Buscador =====================

        abrirBuscador() {
            origenFoco = document.activeElement;
            this.hoja = true;
            document.documentElement.style.overflow = 'hidden';
            if (!this.resultados.length && !this.cargando) {
                this.cargar();
            }

            // Con mouse se puede escribir de inmediato. En el celular no: el
            // teclado taparía la mitad de los resultados al abrir.
            this.$nextTick(() => {
                if (matchMedia('(pointer: fine)').matches) {
                    this.$refs.buscador?.focus();
                } else {
                    this.$refs.hoja?.focus();
                }
            });
        },

        cerrarBuscador() {
            if (!this.hoja) return;

            this.hoja = false;
            document.documentElement.style.overflow = '';

            // Lleva la vista al primer ejercicio que se agregó, para ajustarlo.
            const agregados = this.filas.filter((f) => f._enHoja);
            this.filas.forEach((f) => (f._enHoja = false));
            if (agregados.length) {
                this.faltanEjercicios = false;
                this.resaltar(agregados[0]);
            } else {
                origenFoco?.focus?.({ preventScroll: true });
            }
        },

        cambiarFuente(fuente) {
            if (this.fuente === fuente) return;
            this.fuente = fuente;
            this.grupo = '';
            this.cargar();
        },

        elegirGrupo(grupo) {
            this.grupo = this.grupo === grupo ? '' : grupo;
            this.cargar();
        },

        limpiar() {
            this.q = '';
            this.cargar();
            this.$refs.buscador?.focus();
        },

        buscar() {
            clearTimeout(espera);
            espera = setTimeout(() => this.cargar(), 220);
        },

        async cargar() {
            clearTimeout(espera);
            const parametros = new URLSearchParams({ fuente: this.fuente });
            if (this.q.trim()) parametros.set('q', this.q.trim());
            if (this.grupo) parametros.set('grupo', this.grupo);
            const url = `${buscarUrl}?${parametros}`;

            controlador?.abort();
            if (respuestas.has(url)) {
                this.mostrar(respuestas.get(url));
                return;
            }

            const propio = (controlador = new AbortController());
            this.cargando = true;
            this.error = false;
            try {
                const respuesta = await fetch(url, {
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    signal: propio.signal,
                });
                if (!respuesta.ok) throw new Error(`HTTP ${respuesta.status}`);
                const datos = await respuesta.json();
                respuestas.set(url, datos);
                this.mostrar(datos);
            } catch (error) {
                if (error.name !== 'AbortError') {
                    this.error = true;
                }
            } finally {
                if (controlador === propio) {
                    this.cargando = false;
                }
            }
        },

        mostrar(datos) {
            this.cargando = false;
            this.error = false;
            this.resultados = datos.resultados;
            this.hayMas = datos.hay_mas;
            this.$refs.lista?.scrollTo({ top: 0 });
        },

        /** Cuántas veces está ese ejercicio en la rutina. */
        veces(resultado) {
            return this.filas.filter((f) => claveDe(f) === resultado.clave).length;
        },

        /** ¿Se agregó con la hoja abierta? (tocarlo otra vez lo saca) */
        enHoja(resultado) {
            return this.filas.some((f) => f._enHoja && claveDe(f) === resultado.clave);
        },

        tocarResultado(resultado) {
            const reciente = this.filas.findLast((f) => f._enHoja && claveDe(f) === resultado.clave);
            if (reciente) {
                this.filas.splice(this.filas.indexOf(reciente), 1);
                this.anunciar(`Sacaste ${resultado.nombre}`);
                return;
            }

            if (this.lleno) {
                this.anunciar(`Una rutina puede tener hasta ${this.maximo} ejercicios`);
                return;
            }

            this.filas.push(
                preparar({
                    id: null,
                    ejercicio_id: resultado.ejercicio_id,
                    wger_id: resultado.wger_id,
                    nombre: resultado.nombre,
                    detalle: resultado.detalle,
                    imagen: resultado.imagen,
                    ...NUEVO,
                }),
            );
            this.filas[this.filas.length - 1]._enHoja = true;
            this.sucio = true;
            navigator.vibrate?.(10);
            this.anunciar(`Agregaste ${resultado.nombre}. Van ${this.filas.length} ejercicios`);
        },
    };
};

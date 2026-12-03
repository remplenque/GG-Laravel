# Plan: llevar Go Gym a Google Play

Este plan sigue el feedback del profesor:

- Laravel queda como API REST (`/api/v1`, ver [API.md](API.md)).
- El frontend web pasa a React + TypeScript (`web/`, ver [FRONTEND.md](FRONTEND.md)).
- Después viene una app móvil en **React Native** que consume la misma API.

Para llegar antes a la tienda, la publicación va en dos fases:

1. **Fase 1 — TWA:** la PWA que ya existe, empaquetada como app Android. Sirve para cumplir los requisitos de Google Play y empezar las pruebas cerradas cuanto antes.
2. **Fase 2 — React Native (Expo):** la app nativa, que reemplaza a la TWA como una actualización de la **misma ficha** (mismo `applicationId`), sin perder usuarios ni reseñas.

Las fechas y requisitos se revisaron el 3 de diciembre de 2026. Google los cambia seguido, así que confírmalos en los enlaces de [Fuentes](#fuentes) antes de cada paso.

---

## 0 · Lo que ya está hecho

| Requisito | Estado |
|---|---|
| Borrar la cuenta desde la app | ✅ Perfil → Borrar cuenta (`DELETE /perfil`) y `DELETE /api/v1/yo`. Borra rutinas, entrenamientos, conversaciones con el coach y tokens |
| API para la app móvil | ✅ `/api/v1` con tokens de Sanctum: 90 días, revocables por dispositivo |
| PWA instalable | ✅ `manifest.webmanifest` con `id`, `scope`, íconos *maskable*, `sw.js` y `offline.html` |
| HTTPS | ✅ Vercel |
| Frontend que se puede compartir con React Native | 🟡 Base en `web/`. `src/api` no depende del navegador |

## 1 · Antes de empezar (las dos fases)

### Cuenta de desarrollador

- Crear la cuenta en [Play Console](https://play.google.com/console). Cuesta **US$25 una sola vez**.
- Google pide verificar la identidad: documento y tarjeta a nombre del titular. Tarda unos **3 días hábiles** y no se puede publicar antes.
- En una **cuenta personal**, hay que confirmar también el acceso a un teléfono Android con la app Play Console.
- Si la cuenta es **personal** (creada después del 13-11-2023), para pasar a producción hace falta una **prueba cerrada**:
  - con **al menos 12 testers**;
  - que sigan inscritos **14 días seguidos**.

  Después se pide el acceso a producción y Google lo revisa; no se libera solo.
- Una cuenta de **organización** no tiene ese requisito, pero pide un número D-U-N-S, que puede tardar hasta 30 días. Para un proyecto universitario conviene la personal, armando la lista de testers desde el principio: compañeros, profesor y familia.

**Plan de testers:**

1. Armar un Google Group (`go-gym-testers@googlegroups.com`) con **15 o más personas**, para tener margen si alguien se sale.
2. Usarlo como lista de la prueba cerrada.
3. Pedirles que abran la app al menos un par de veces por semana.

### Documentos y páginas legales

Faltan estas páginas. Deben ser **públicas**, sin iniciar sesión:

| Página | Para qué | Dónde |
|---|---|---|
| `/privacidad` | Política de privacidad. Play la exige en todas las apps y con más detalle en las de salud y fitness | Laravel (Blade) y React |
| `/borrar-cuenta` | El **enlace web** para pedir que se borre la cuenta, que va en Play Console y en el formulario de seguridad de datos. Explica los pasos (Perfil → Borrar cuenta) y da un correo de contacto para quien ya no tenga la app | Laravel (Blade) |
| `/terminos` | Términos de uso. Opcional, pero recomendado | Laravel (Blade) |

La política de privacidad tiene que decir:

- **Qué datos se guardan.** Nombre y correo. Peso, objetivo y nivel. Entrenamientos y series. Las preguntas al coach.
- **Para qué.** Para la app y para generar rutinas y respuestas con IA.
- **Con quién se comparten.** Con quienes procesan datos por cuenta de Go Gym:
  - Google (Gemini) recibe las preguntas al coach y las preferencias para generar rutinas;
  - Vercel aloja la app;
  - Neon guarda la base de datos, en São Paulo.
- **Cuánto tiempo se guardan** y **cómo borrarlos.**
- **Un contacto.**

Ley chilena:

- La **Ley 21.719** de protección de datos personales trata los datos de salud como **sensibles**, y el peso y los entrenamientos pueden contarse como tales.
- Su entrada en vigencia estaba fijada para el 1-12-2026. Una fuente indica que la **Ley 21.855** la postergó al **15-10-2027**; **hay que confirmarlo en bcn.cl**.
- Igual conviene redactar la política siguiendo esa ley desde ya: consentimiento explícito al registrarse, derechos ARCO+ y cómo ejercerlos.

### Formularios de Play Console (sección *Contenido de la app*)

| Formulario | Qué responder (borrador) |
|---|---|
| **Seguridad de los datos** (*Data safety*) | Recopila: nombre, correo, ID de usuario, información de salud y fitness (peso, entrenamientos), mensajes al coach. Cifrados en tránsito (HTTPS). El usuario puede pedir que se borren (enlace a `/borrar-cuenta`). No se venden ni se usan para publicidad |
| **Declaración de apps de salud** | Obligatoria para todas las apps, incluso en pruebas cerradas. Go Gym es de **fitness y entrenamiento**. No es un dispositivo médico, no diagnostica ni trata enfermedades y no usa Health Connect, por ahora |
| **Clasificación de contenido** (IARC) | Cuestionario. Sin violencia, sin apuestas. Ojo: el coach genera texto con IA |
| **Público objetivo** | 18 años o más. Evita las exigencias de la política de familias |
| **Anuncios** | No tiene |
| **Acceso a la app** | Cuenta de prueba para el revisor de Google: usar la **cuenta demo** existente, con su clave en el campo privado de Play Console, nunca en el repo |
| **Contenido generado por IA** | Declarar que el coach usa IA generativa. Debe haber una forma de reportar respuestas ofensivas: agregar "Reportar respuesta" en el chat |

### Ficha de la tienda

- Nombre: **Go Gym**. Descripción corta (80 caracteres) y larga (4000 caracteres), en español de Chile.
- Ícono de **512 × 512** PNG: ya existe `public/icono-512.png`. Gráfico destacado de **1024 × 500**.
- **2 a 8 capturas de teléfono.** Se pueden sacar con el script de Puppeteer de las pruebas: Inicio, Rutinas, Registrar, Coach, Progreso.
- Categoría: **Salud y bienestar**. Correo de contacto y la URL de la política de privacidad.

### Nivel de API

- Desde el **31-08-2026**, las apps nuevas y sus actualizaciones deben apuntar a **Android 16 (API 36)** o más.
- Bubblewrap y Expo lo resuelven solos si se usa su versión más reciente. Revisar `targetSdkVersion` antes de subir.

---

## 2 · Fase 1: TWA con la PWA actual

Una *Trusted Web Activity* abre la PWA a pantalla completa dentro de una app Android, con Chrome por debajo. Ventajas:

- casi no hay código nuevo;
- cada deploy en Vercel actualiza la app al instante, sin pasar por revisión.

**Qué URL empaquetar:** la app Blade (`https://go-gym-blond.vercel.app`) mientras React no tenga todas las pantallas. Cuando la tenga, la app React con su dominio.

### Pasos

1. **Dominio propio** (recomendado), por ejemplo `gogym.cl`. La verificación de la TWA depende del dominio: si después cambia, hay que publicar una versión nueva. Configurarlo en Vercel antes de empaquetar.
2. **Revisar la PWA con Lighthouse:** que sea instalable, cargue rápido y funcione sin conexión (`offline.html`).
3. **Generar el proyecto Android:**

   ```bash
   npm i -g @bubblewrap/cli
   bubblewrap init --manifest https://gogym.cl/manifest.webmanifest
   ```

   - Paquete: `cl.gogym.app`. **Es permanente:** la app de React Native usará el mismo.
   - Bubblewrap crea la llave de firma (*upload key*). Guárdala fuera del repo, en un gestor de contraseñas, con un respaldo.
4. **Compilar:**

   ```bash
   bubblewrap build
   ```

   Genera `app-release-bundle.aab`, que es lo que se sube a Play.
5. **Digital Asset Links.** Publicar en `/.well-known/assetlinks.json` las huellas SHA-256 de:
   - la llave de **firma de Play**, que se ve en Play Console → Integridad de la app;
   - la *upload key*, para probar en local.

   En Laravel va en `public/.well-known/assetlinks.json`; revisar que Vercel lo sirva con `Content-Type: application/json`. Si la huella no coincide, la app muestra la barra del navegador, porque cae a Custom Tab.
6. **Prueba interna** con 1 o 2 teléfonos, para confirmar que no aparece la barra de URL.
7. **Prueba cerrada** con la lista de testers. Desde aquí corren los **14 días**.
8. **Pedir acceso a producción** y lanzar de forma escalonada: 20 % y después 100 %.

### Ajustes a la PWA para la TWA

- Botón "atrás" de Android: debe navegar dentro de la app. Ya funciona con el historial del navegador.
- Enlaces externos (wger, fuentes): que se abran en Custom Tab con `target="_blank"`, no dentro de la TWA.
- Avisos: si más adelante hay recordatorios de entrenamiento, una TWA puede usar notificaciones web (requiere permiso en Android 13+).

---

## 3 · Fase 2: app en React Native (Expo)

Es la app que propuso el profesor. Consume `/api/v1` igual que `web/`.

### Arquitectura

```
GG-Laravel/
├── app/, routes/api.php …     # Laravel: API REST (backend único)
├── packages/api/              # @gogym/api: tipos + cliente (sale de web/src/api)
├── web/                       # React + Vite
└── movil/                     # React Native + Expo
```

- **Expo** (SDK actual) con **Expo Router**: pantallas basadas en archivos, como React Router en `web/`.
- **TanStack Query**: el mismo patrón de datos que `web/`.
- **Token en `expo-secure-store`** (Keystore de Android), no en AsyncStorage: `token.usar(almacenSeguro)` en el cliente compartido.
- `dispositivo: "Android"` al iniciar sesión: así cada teléfono tiene su propio token y se puede cerrar por separado.
- Estilos con **NativeWind** (Tailwind para React Native), para reutilizar la paleta de `web/src/index.css`.

### Pantallas, en orden

1. Entrar / crear cuenta.
2. Inicio.
3. **Registrar entrenamiento:** lo más usado en el gimnasio. Teclado numérico, temporizador de descanso, vibración al terminar.
4. Rutinas y detalle.
5. Biblioteca y ficha.
6. Coach IA.
7. Perfil y progreso, con **Borrar cuenta** (`DELETE /api/v1/yo`). Obligatorio antes de publicar.
8. Editor de rutinas y rutina con IA.

### Lo que la app nativa permite y la TWA no

- Funcionar sin conexión al registrar: guardar la sesión en el teléfono y subirla al volver la red. La API ya acepta `inicio` con fecha pasada.
- Notificaciones locales: el recordatorio "hoy toca Pierna" a la `hora_entrenamiento` del perfil.
- **Health Connect**, opcional: escribir los entrenamientos y leer el peso. Si se usa, cambia la declaración de salud de Play y hay que justificar cada permiso.
- Temporizador de descanso con la pantalla bloqueada.

### Compilar y publicar

```bash
cd movil
npx expo install expo-secure-store
eas build --platform android --profile production       # genera .aab
eas submit --platform android                           # lo sube a Play (con una service account)
```

- `app.json` → `android.package: "cl.gogym.app"`, el **mismo que la TWA**, y `versionCode` mayor que el último de la TWA.
- **Firma:** EAS puede administrar la *upload key*; si no, se sube la que generó Bubblewrap. Play mantiene la llave de firma de la app (Play App Signing), así que el cambio TWA → nativa es una actualización normal.
- La *service account* de Google para `eas submit` se crea en Google Cloud con acceso a Play Console. Su JSON **no va al repo**.

### Cambios en el backend para la app móvil

| Cambio | Por qué |
|---|---|
| `CORS_ORIGENES` con los dominios reales | React Native no usa CORS, pero `web/` sí |
| Versión mínima de la app: el header `X-App-Version` y una respuesta 426 si es muy vieja | Para obligar a actualizar si un día hay una `/api/v2` |
| Endpoint para registrar el token de notificaciones push (si se usan) | Recordatorios remotos |
| `POST /api/v1/coach/reportes` | Reportar respuestas de la IA, que Play exige en apps con IA generativa |
| Sentry o similar en la app | Ver los errores de los teléfonos de los testers |

---

## 4 · Checklist para publicar

- [ ] Cuenta de Play Console verificada (US$25)
- [ ] Dominio propio en Vercel
- [ ] `/privacidad`, `/borrar-cuenta` y `/terminos` públicas
- [ ] Botón "Reportar respuesta" en el coach
- [ ] `assetlinks.json` publicado y verificado (fase 1)
- [ ] AAB con `targetSdkVersion` 36 o más
- [ ] Formularios: seguridad de datos, declaración de salud, clasificación, público objetivo, anuncios, acceso a la app, IA generativa
- [ ] Ficha: textos, ícono 512, gráfico 1024 × 500, 2 a 8 capturas
- [ ] Prueba interna OK
- [ ] Prueba cerrada: 12 o más testers durante 14 días seguidos
- [ ] Acceso a producción aprobado → lanzamiento escalonado

## 5 · Calendario estimado

| Semana | Qué |
|---|---|
| 1 | Cuenta de Play (verificación), dominio, páginas legales, reunir testers |
| 2 | TWA: Bubblewrap, assetlinks, prueba interna → **empieza la prueba cerrada** |
| 2 a 4 | 14 días de prueba cerrada. Mientras tanto, terminar la paridad de `web/` y arrancar `movil/` |
| 5 | Pedir producción → app en Play (TWA) |
| 6 a 12 | App en React Native por pantallas. Se publica como actualización de la misma ficha cuando tenga todo |

## Fuentes

Requisitos revisados el 03-12-2026:

- [Requisitos de prueba para cuentas personales nuevas (Play Console)](https://support.google.com/googleplay/android-developer/answer/14151465)
- [Registro y tarifa de la cuenta de desarrollador](https://support.google.com/googleplay/android-developer/answer/6112435)
- [Nivel de API objetivo (Play Console)](https://support.google.com/googleplay/android-developer/answer/11926878) y [developer.android.com/google/play/requirements/target-sdk](https://developer.android.com/google/play/requirements/target-sdk)
- [Declaración de apps de salud](https://support.google.com/googleplay/android-developer/answer/14738291)
- [Borrado de cuenta y enlace web](https://support.google.com/googleplay/android-developer/answer/13327111)
- [Política de apps de salud](https://support.google.com/googleplay/android-developer/answer/16679511)
- [Trusted Web Activities: guía rápida](https://developer.android.com/develop/ui/views/layout/webapps/guide-trusted-web-activities-version2) · [PWA en Android (web.dev)](https://web.dev/articles/using-a-pwa-in-your-android-app) · [Codelab PWA en Play](https://developers.google.com/codelabs/pwa-in-play)
- [EAS Submit para Android (Expo)](https://docs.expo.dev/submit/android/) · [Build de producción Android (Expo)](https://docs.expo.dev/tutorial/eas/android-production-build)
- [Ley 21.719 (BCN)](https://www.bcn.cl/balance-legislativo/detalle/ficha_LEY_21719_2024-12-13) · [Postergación a octubre de 2027 (Garrigues)](https://www.garrigues.com/es_ES/noticia/chile-aplaza-octubre-2027-entrada-vigencia-nueva-ley-proteccion-datos-personales-modifica)

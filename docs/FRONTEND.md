# Frontend en React (web/)

Siguiendo el feedback del profesor, Go Gym se separa en dos partes:

- **Backend:** Laravel como API REST (`/api/v1`, ver [API.md](API.md)).
- **Frontend:** una app en **React + TypeScript** (`web/`) que solo habla con esa API.

La app móvil (React Native, ver [PLAY_STORE.md](PLAY_STORE.md)) consumirá la misma API. Así el backend y cada frontend se pueden cambiar o escalar por separado.

La app Blade sigue en producción mientras la de React no tenga todas sus funciones. Ninguna de las dos le quita nada a la otra: usan la misma base de datos y la misma lógica (`app/Support`).

## Stack

| Pieza | Para qué |
|---|---|
| React 19 + TypeScript | La interfaz y los tipos de la API |
| Vite 8 | Servidor de desarrollo y build |
| React Router 8 | Las pantallas (`src/App.tsx`) |
| TanStack Query 5 | Pedir los datos y guardarlos en caché; reintenta y refresca solo |
| Tailwind CSS 4 | Estilos con la misma paleta de la app Blade |
| Vitest + Testing Library | Tests (`npm test`) |

## Estructura

```
web/
├── src/
│   ├── api/                # Sin React ni DOM: se puede compartir con React Native
│   │   ├── tipos.ts        # La forma del JSON de la API (app/Http/Resources)
│   │   ├── cliente.ts      # fetch con el token, errores (ErrorApi) y 401 → cerrar sesión
│   │   └── endpoints.ts    # Una función por ruta: api.inicio(), api.rutinas()…
│   ├── sesion/Sesion.tsx   # Quién tiene la sesión abierta (contexto de React)
│   ├── componentes/        # Marco (navegación), Icono, Foto, estados de carga y error
│   ├── paginas/            # Entrar/Registro, Inicio, Rutinas, Rutina, Biblioteca, Ejercicio
│   ├── formato.ts          # Números y fechas en es-CL
│   └── index.css           # Tailwind y la paleta de Go Gym
├── vite.config.ts          # En desarrollo, /api va al Laravel local
└── vercel.json             # SPA: toda ruta sirve index.html
```

## Correrlo en local

Se necesitan dos terminales:

```bash
# 1 · la API (en la raíz del repo)
php artisan serve                 # http://localhost:8000

# 2 · la app (en web/)
cd web
npm install
npm run dev                       # http://localhost:5173
```

En desarrollo, Vite manda `/api/*` al Laravel local, así que la app y la API quedan en el mismo origen y no hace falta configurar CORS.

Si Laravel corre en otro puerto, crea `web/.env.local` con `API_LOCAL=http://localhost:8765`.

Otros comandos:

```bash
npm test              # Vitest
npm run typecheck     # TypeScript
npm run build         # TypeScript + build a web/dist
```

## Deploy

La app se despliega como un **proyecto aparte en Vercel**: es solo HTML, JS y CSS estáticos. El `.vercelignore` de la raíz deja `web/` fuera del deploy de Laravel.

1. En Vercel, crea un proyecto nuevo con **Root Directory = `web`**. El framework Vite se detecta solo.
2. Agrega la variable de entorno `VITE_API_URL=https://go-gym-blond.vercel.app/api/v1`.
3. Despliega con `cd web && vercel deploy --prod`, igual que el backend: sin Git conectado.

Mientras la API acepte cualquier origen (`CORS_ORIGENES=*`) no hay nada más que configurar. Para restringirla, agrega el dominio de la app a `CORS_ORIGENES` en el proyecto de Laravel.

## Sesión y seguridad

- Al entrar, la API entrega un token de Sanctum que se guarda en `localStorage` (llave `gogym.token`) y se manda como `Authorization: Bearer …`.
- Si la API responde 401 (token vencido o anulado), `cliente.ts` borra el token y la app vuelve a la pantalla de entrada.
- **Cerrar sesión:** la app borra el token al tiro y después lo anula con `POST /auth/logout`. Así sale sin esperar a la red. Si la anulación falla, el token vence solo a los 90 días.
- `localStorage` lo puede leer cualquier script de la página. Por eso:
  - nada de `dangerouslySetInnerHTML` con datos de la API. El único uso son los trazos fijos de `Icono.tsx`;
  - cuando la app tenga dominio propio, conviene agregar una Content-Security-Policy.
- En React Native, el `Almacen` de `cliente.ts` se cambia por uno con `expo-secure-store`: `token.usar(almacenSeguro)`.

## Qué tiene y qué falta

| Pantalla | React | Blade |
|---|---|---|
| Entrar / crear cuenta | ✅ | ✅ |
| Inicio (racha, semana, lo que toca, sugerencia, últimas sesiones) | ✅ | ✅ |
| Rutinas: lista, detalle, borrar | ✅ | ✅ |
| Biblioteca: buscar, filtrar, ficha, agregar a una rutina | ✅ | ✅ |
| Editor de rutinas (crear, ordenar, buscador con wger) | ⏳ | ✅ |
| Rutina con IA (generar y guardar la propuesta) | ⏳ | ✅ |
| Registrar / editar entrenamiento e historial | ⏳ | ✅ |
| Coach IA (chat) | ⏳ | ✅ |
| Perfil: progreso, editar datos, borrar cuenta | ⏳ | ✅ |
| Explorar wger | ⏳ | ✅ |
| PWA (instalable, offline) | ⏳ | ✅ |

La API ya tiene todo lo que necesitan las pantallas pendientes, así que migrarlas no toca el backend.

Orden sugerido para migrarlas:

1. Registrar entrenamiento, lo más usado.
2. Perfil, con borrar la cuenta, que exige Google Play.
3. Coach.
4. Editor de rutinas.
5. Rutina con IA.
6. PWA.

Cuando React tenga todo, el dominio principal pasa a la app React y las vistas Blade se retiran.

## Compartir código con React Native

`src/api/` no importa React ni nada del navegador. El plan, cuando exista la app móvil:

1. Moverlo a un paquete del repo (`packages/api`) con npm workspaces.
2. Que `web/` y `movil/` lo importen como `@gogym/api`.

Así un cambio en la API se refleja en los tipos de las dos apps a la vez.

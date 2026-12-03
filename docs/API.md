# API REST de Go Gym (v1)

Usan esta API la app web en React (`web/`) y la futura app móvil (React Native). El backend Laravel hace la misma lógica para la web y para la API, porque las dos llaman a las clases de `app/Support` (`EdicionRutina`, `RegistroEntrenamiento`, `PanelInicio`…).

- **Base:** `https://go-gym-blond.vercel.app/api/v1` (o `http://localhost:8000/api/v1` en local).
- **Formato:** JSON en ambos sentidos. Conviene mandar siempre `Accept: application/json`.
- **Rutas:** `routes/api.php`. Para verlas: `php artisan route:list --path=api`.
- **Tests:** `tests/Feature/Api/`.

## Autenticación

La API usa tokens de [Laravel Sanctum](https://laravel.com/docs/sanctum), no cookies:

1. `POST /auth/login` (o `/auth/registro`) devuelve `{ token, tipo: "Bearer", usuario }`.
2. La app guarda el token y lo manda en cada petición con la cabecera `Authorization: Bearer <token>`.
3. `POST /auth/logout` anula solo ese token, así que las sesiones en otros dispositivos siguen abiertas.

Los tokens:

- **Vencen a los 90 días.** Se cambia con `SANCTUM_EXPIRATION` en minutos; `0` los deja sin vencimiento.
- **Llevan el prefijo `gogym_`.** Así el secret scanning de GitHub los detecta si alguien los sube por error.
- **Se guardan hasheados** en la tabla `personal_access_tokens`.

Sin token, o con uno vencido o anulado, la API responde `401 {"message": "Inicia sesión para continuar."}`.

En la web se guarda en `localStorage`, que cualquier script de la página puede leer. Por eso la app no usa `dangerouslySetInnerHTML` con contenido de usuarios. En React Native va en `expo-secure-store`, que usa el Keychain o el Keystore del sistema.

## Errores

| Código | Cuándo | Cuerpo |
|---|---|---|
| 401 | Sin token o con un token vencido | `{ message }` |
| 403 | El recurso es de otra cuenta | `{ message: "No tienes permiso para hacer esto." }` |
| 404 | No existe | `{ message: "No encontramos lo que buscas." }` |
| 422 | Validación | `{ message, errors: { campo: ["…"] } }`, igual que en Laravel |
| 429 | Demasiadas peticiones | `{ message }`, con la cabecera `Retry-After` |
| 503 | Falló el proveedor de IA (coach o propuesta) | `{ message }` |

Los mensajes vienen en español (`APP_LOCALE=es`).

## Límites

| Grupo | Límite |
|---|---|
| Toda la API | 120 peticiones por minuto por cuenta (o por IP sin token) |
| `auth/login` y `auth/registro` | 5 por minuto por correo e IP, y 20 por minuto por IP |
| `POST coach` | 10 por minuto |
| `POST rutinas/propuesta` | 5 por minuto |

## CORS

Se permite cualquier origen (`CORS_ORIGENES=*`) porque la API no usa cookies: sin el token no se puede hacer nada.

Para restringirlo, pon en `CORS_ORIGENES` los orígenes permitidos separados por comas, por ejemplo `https://app.gogym.cl,http://localhost:5173`.

## Rutas

Todas piden token, salvo `auth/registro` y `auth/login`.

### Cuenta

| Método | Ruta | Qué hace |
|---|---|---|
| POST | `/auth/registro` | `{ name, apellido?, email, password, password_confirmation, dispositivo? }` → 201 `{ token, tipo, usuario }` |
| POST | `/auth/login` | `{ email, password, dispositivo? }` → `{ token, tipo, usuario }` |
| POST | `/auth/logout` | Anula el token actual → 204 |
| GET | `/yo` | `{ data: usuario }` |
| PUT | `/yo` | `{ name, apellido?, objetivo?, nivel?, peso_kg?, dias_entrenamiento?: [0..6], hora_entrenamiento?: "HH:MM" }` → `{ data: usuario }` |
| DELETE | `/yo` | `{ password }` → 204. Borra la cuenta con sus rutinas, entrenamientos, conversaciones y tokens |
| GET | `/yo/resumen` | Lo de la pestaña Perfil: `proximos`, `progreso`, `mapa` (12 × 7), `volumen_semanal` (8 semanas), `marcas` |
| GET | `/opciones` | Las listas de los formularios: `objetivos`, `niveles`, `dias_por_semana`, `minutos_por_sesion`, `equipamiento` y los máximos |

En `dias_entrenamiento`, 0 es lunes y 6 es domingo.

### Inicio

`GET /inicio` →

```json
{
  "hoy": "2026-12-03",
  "racha": { "actual": 2, "record": 5, "dias": [{ "inicial": "L", "nombre": "Lunes", "estado": "entrenado" }] },
  "meta": 3,
  "perfil_incompleto": false,
  "esta_semana": { "sesiones": 2, "volumen": 4200, "minutos": 95, "kcal": 410.5 },
  "siguiente": { "id": 4, "nombre": "Pierna", "titulo": "Pierna · Cuádriceps", "ejercicios": [] },
  "sugerencia": "Hoy te toca Pierna…",
  "ultimas": []
}
```

En `racha.dias`, `estado` es uno de: `entrenado`, `hoy`, `descanso` o `futuro`.

### Rutinas

| Método | Ruta | Qué hace |
|---|---|---|
| GET | `/rutinas` | `{ data: [rutina], siguiente_id }`, en el orden de la rotación |
| POST | `/rutinas` | Crea una rutina (ver el cuerpo abajo) → 201 `{ data: rutina }` |
| GET | `/rutinas/{id}` | `{ data: rutina }` con sus ejercicios en orden |
| PUT | `/rutinas/{id}` | El mismo cuerpo. Deja la rutina igual a la lista: actualiza las filas con `id`, crea las nuevas y borra las que no vienen |
| DELETE | `/rutinas/{id}` | 204. El historial se conserva |
| POST | `/rutinas/{id}/ejercicios` | `{ ejercicio_id }` o `{ wger_id }`: agrega el ejercicio al final (3 × 10, descanso 90 s) |
| POST | `/rutinas/propuesta` | `{ objetivo, nivel, dias, minutos, equipamiento: [], molestias?, variante? }` → `{ preferencias, variante, propuesta, ejercicios }`. No guarda nada |
| POST | `/rutinas/propuesta/guardar` | `{ preferencias, propuesta, reemplazar? }` → 201 `{ data: [rutina] }` |

Cuerpo para crear o editar una rutina:

```json
{
  "nombre": "Empuje",
  "ejercicios": [
    { "id": 12, "series": 4, "repeticiones": 8, "descanso_seg": 120, "carga": "RPE 8", "nota": "" },
    { "ejercicio_id": "push-up", "series": 3, "repeticiones": 0, "descanso_seg": 60 },
    { "wger_id": 73, "series": 3, "repeticiones": 10, "descanso_seg": 90 }
  ]
}
```

Cada fila lleva una de estas tres claves:

- `id`: una fila que ya está en la rutina.
- `ejercicio_id`: un ejercicio de la biblioteca.
- `wger_id`: un ejercicio de wger, que se copia a la biblioteca al guardar.

Una rutina tiene hasta 30 ejercicios. `repeticiones: 0` significa al fallo o por tiempo.

Una propuesta del coach vuelve a validarse al guardarla: solo pasan los ejercicios que permiten esas preferencias. Si la app la alteró, la respuesta es 422.

### Ejercicios

| Método | Ruta | Qué hace |
|---|---|---|
| GET | `/ejercicios?q=&grupo=&page=` | La biblioteca paginada (`data`, `links`, `meta`), sin las copias de wger |
| GET | `/ejercicios/grupos` | `{ biblioteca: [grupos], wger: [categorías] }` |
| GET | `/ejercicios/buscar?fuente=catalogo\|wger&q=&grupo=` | El buscador del editor: `{ resultados: [{ clave, ejercicio_id, wger_id, nombre, detalle, imagen, ingles }], hay_mas }`, hasta 40 resultados |
| GET | `/ejercicios/{id}` | La ficha completa (`instrucciones`, `consejos`, `musculos`…) y `marcas: { ultima_vez, mejor }` de la cuenta |

### Entrenamientos

| Método | Ruta | Qué hace |
|---|---|---|
| GET | `/entrenamientos?page=` | El historial paginado, de 20 en 20 y del más reciente al más antiguo |
| GET | `/entrenamientos/plantilla?rutina_id=` o `?ejercicio_id=` | Con qué arranca el formulario de Registrar: `{ rutina, nombre, ejercicios, marcas_previas }` |
| POST | `/entrenamientos` | Registra una sesión (ver el cuerpo abajo) → 201 `{ data, records, resumen }` |
| GET | `/entrenamientos/{id}` | `{ data }` con sus series |
| PUT | `/entrenamientos/{id}` | El mismo cuerpo. Reemplaza los datos y las series |
| DELETE | `/entrenamientos/{id}` | 204 |

Cuerpo para registrar o editar una sesión:

```json
{
  "rutina_id": 4,
  "nombre": "Pierna",
  "inicio": "2026-12-03 18:30",
  "duracion": 55,
  "ejercicios": [
    { "ejercicio_id": "barbell-squat", "series": [{ "kg": 80, "reps": 8, "rpe": 8 }, { "kg": 80, "reps": 7 }] }
  ]
}
```

- Las series sin `reps` no se guardan.
- Con `rutina_id`, los ejercicios tienen que ser exactamente los de esa rutina.
- `records` trae los nombres de los ejercicios en que se superó la mejor carga anterior.

### Coach

| Método | Ruta | Qué hace |
|---|---|---|
| GET | `/coach` | `{ mensajes: [{ rol: "usuario"\|"coach", texto, ejercicio_id }], sugerencias }` |
| POST | `/coach` | `{ pregunta }` (máximo 500 caracteres) → `{ mensajes: [pregunta, respuesta] }` |
| DELETE | `/coach` | Empieza una conversación nueva y borra la actual → 204 |

`texto` viene en Markdown simple (negritas y listas).

## Probar con curl

```bash
TOKEN=$(curl -s -X POST http://localhost:8000/api/v1/auth/login \
  -H 'Accept: application/json' -H 'Content-Type: application/json' \
  -d '{"email":"tu@correo.cl","password":"…"}' | jq -r .token)

curl -s http://localhost:8000/api/v1/inicio -H "Authorization: Bearer $TOKEN" | jq
```

## Versiones

Lo que no rompe a las apps instaladas se agrega en v1: campos nuevos en las respuestas o rutas nuevas.

Un cambio incompatible, como renombrar o quitar un campo o cambiar un formato, va en `/api/v2`, y la v1 sigue funcionando hasta que las apps de las tiendas se actualicen.

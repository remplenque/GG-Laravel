<?php

namespace App\Support;

use App\Models\Ejercicio;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Cliente de la API pública de wger (https://wger.de/api/v2/exerciseinfo/),
 * para la sección "Explorar en wger" de la biblioteca. Es la misma API y la
 * misma lógica que WgerApi + EjercicioWger de la versión Flutter.
 *
 * El catálogo principal de la app sigue siendo RepDB (tabla `ejercicios`):
 * la biblioteca y la IA usan ese. wger es un catálogo extra:
 *   - "Explorar en wger" lo recorre (ejercicios()).
 *   - Al editar una rutina se busca en él (buscar()) y, al guardar, el
 *     ejercicio elegido se copia a la tabla `ejercicios` con el id
 *     "wger-{id}" (importar()). Desde ahí funciona como cualquier otro:
 *     rutinas, registro, marcas y ficha.
 *
 * Para buscar se usa un índice guardado en database/data/wger.json (nombre,
 * categoría, equipo e imagen de los ~1000 ejercicios). La API no permite
 * buscar por nombre y bajar todo tarda casi un minuto, así que el índice se
 * arma de antemano con `php artisan gogym:wger-indice` y la búsqueda es
 * instantánea y no depende de que wger esté arriba.
 *
 * wger trae el texto en varios idiomas: se usa el español y, si falta, el
 * inglés. Categorías, músculos y equipamiento vienen en inglés y se traducen
 * con las tablas de abajo (si wger agrega uno nuevo, se muestra tal cual).
 */
class Wger
{
    private const IDIOMA_ESPANOL = 4;

    private const IDIOMA_INGLES = 2;

    private const CATEGORIAS = [
        'Abs' => 'Abdominales',
        'Arms' => 'Brazos',
        'Back' => 'Espalda',
        'Calves' => 'Pantorrillas',
        'Cardio' => 'Cardio',
        'Chest' => 'Pecho',
        'Legs' => 'Piernas',
        'Shoulders' => 'Hombros',
    ];

    private const MUSCULOS = [
        'Shoulders' => 'Hombros',
        'Biceps' => 'Bíceps',
        'Hamstrings' => 'Isquiotibiales',
        'Brachialis' => 'Braquial',
        'Calves' => 'Pantorrillas',
        'Glutes' => 'Glúteos',
        'Lats' => 'Dorsales',
        'Obliquus externus abdominis' => 'Oblicuos',
        'Chest' => 'Pecho',
        'Quads' => 'Cuádriceps',
        'Abs' => 'Abdominales',
        'Serratus anterior' => 'Serrato anterior',
        'Soleus' => 'Sóleo',
        'Trapezius' => 'Trapecio',
        'Triceps' => 'Tríceps',
    ];

    private const EQUIPOS = [
        'Barbell' => 'Barra',
        'Bench' => 'Banco',
        'Cable machine' => 'Polea',
        'Dumbbell' => 'Mancuernas',
        'Gym mat' => 'Colchoneta',
        'Incline bench' => 'Banco inclinado',
        'Kettlebell' => 'Kettlebell',
        'Pull-up bar' => 'Barra de dominadas',
        'Resistance band' => 'Banda elástica',
        'SZ-Bar' => 'Barra Z',
        'Swiss Ball' => 'Pelota suiza',
        'none (bodyweight exercise)' => 'Peso corporal',
    ];

    /** El índice local (database/data/wger.json), leído una sola vez por petición. */
    private ?Collection $indice = null;

    /**
     * Los ejercicios de wger ya traducidos, los que tienen imagen primero.
     *
     * Cache::remember guarda el resultado por unas horas: la primera visita
     * llama a wger y las siguientes leen la caché. Si wger falla, la
     * excepción sale de la función y NO se guarda nada, así la próxima visita
     * vuelve a intentar (no queda "pegado" un error en la caché).
     *
     * @return Collection<int, array{id: int, nombre: string, descripcion: string, categoria: string, musculos: list<string>, equipamiento: list<string>, imagen: ?string, en_espanol: bool}>
     *
     * @throws ConnectionException si wger no responde a tiempo
     * @throws RequestException si responde con un error (4xx o 5xx)
     */
    public function ejercicios(): Collection
    {
        $config = config('gogym.wger');

        $ejercicios = Cache::remember('wger.ejercicios', now()->addHours($config['cache_horas']), function () use ($config) {
            $respuesta = Http::timeout($config['timeout_segundos'])
                ->acceptJson()
                ->get($config['url'].'/exerciseinfo/', ['limit' => $config['limite'], 'offset' => 0])
                // throw(): si wger responde 4xx o 5xx, lanza RequestException
                // en vez de seguir con un cuerpo de error.
                ->throw();

            // array_filter saca los null (ejercicios sin nombre en español ni inglés).
            return array_values(array_filter(array_map(
                fn (array $ejercicio) => $this->traducir($ejercicio),
                $respuesta->json('results', []),
            )));
        });

        // sortBy es estable: los de imagen quedan primero sin desordenar el resto.
        return collect($ejercicios)->sortBy(fn (array $e) => $e['imagen'] === null)->values();
    }

    // ===================== Índice local (buscar y agregar) =====================

    /**
     * El índice de database/data/wger.json, con una llave "buscar" extra: el
     * nombre en español y en inglés normalizados (sin tildes ni mayúsculas),
     * para que "press banca", "Press de banca" y "bench press" encuentren lo
     * mismo. Si el archivo no existe, queda vacío.
     *
     * @return Collection<int, array{id: int, nombre: string, nombre_en: ?string, categoria: string, equipo: string, imagen: ?string, en_espanol: bool, buscar: string}>
     */
    public function indice(): Collection
    {
        if ($this->indice !== null) {
            return $this->indice;
        }

        $ruta = config('gogym.wger.indice');
        $filas = is_file($ruta) ? json_decode(file_get_contents($ruta), true) : [];

        return $this->indice = collect(is_array($filas) ? $filas : [])
            ->map(fn (array $e) => $e + [
                'buscar' => Ejercicio::normalizar($e['nombre'].' '.($e['nombre_en'] ?? '')),
            ]);
    }

    /** Las categorías del índice, sin repetir y en orden (para los chips). */
    public function categorias(): Collection
    {
        return $this->indice()->pluck('categoria')->filter()->unique()->sort()->values();
    }

    /**
     * Busca en el índice. Cada palabra escrita tiene que aparecer en el
     * nombre (en cualquier orden). Primero van los que empiezan con lo
     * escrito y, entre iguales, los que están en español y tienen imagen
     * (el índice ya viene en ese orden).
     */
    public function buscar(string $texto = '', ?string $categoria = null, int $limite = 40): Collection
    {
        $palabras = preg_split('/\s+/', Ejercicio::normalizar(trim($texto)), -1, PREG_SPLIT_NO_EMPTY);

        $resultados = $this->indice()
            ->when($categoria, fn (Collection $c) => $c->where('categoria', $categoria))
            ->filter(fn (array $e) => collect($palabras)->every(fn (string $p) => str_contains($e['buscar'], $p)));

        if ($palabras !== []) {
            $resultados = $resultados->sortBy(fn (array $e) => str_starts_with($e['buscar'], $palabras[0]) ? 0 : 1);
        }

        return $resultados->take($limite)->values();
    }

    /**
     * Copia un ejercicio de wger a la tabla `ejercicios` (id "wger-{id}") y
     * lo devuelve. Si ya se había copiado antes, devuelve ese.
     *
     * Pide la ficha completa a la API (descripción, músculos, fotos). Si wger
     * no responde, usa lo que hay en el índice local (nombre, categoría,
     * equipo e imagen), para que agregar no falle por una caída de wger.
     * null si el id no existe ni en wger ni en el índice.
     */
    public function importar(int $id): ?Ejercicio
    {
        $existente = Ejercicio::find("wger-{$id}");
        if ($existente !== null) {
            return $existente;
        }

        $config = config('gogym.wger');
        try {
            $json = Http::timeout($config['timeout_segundos'])
                ->acceptJson()
                ->get($config['url']."/exerciseinfo/{$id}/")
                ->throw()
                ->json();
            $fila = is_array($json) ? $this->fila($json) : null;
        } catch (ConnectionException|RequestException $e) {
            report($e);
            $fila = null;
        }

        if ($fila === null) {
            $entrada = $this->indice()->firstWhere('id', $id);
            if ($entrada === null) {
                return null;
            }
            $fila = $this->filaDesdeIndice($entrada);
        }

        // firstOrCreate: si dos personas lo agregan a la vez, no choca el id.
        return Ejercicio::firstOrCreate(['id' => "wger-{$id}"], $fila);
    }

    /**
     * Arma el índice desde la API: todos los ejercicios con su nombre (en
     * español y en inglés), categoría, equipo e imagen. Lo usa el comando
     * `gogym:wger-indice`; tarda cerca de un minuto porque wger manda las
     * descripciones de todos aunque aquí no se usen.
     *
     * @return list<array{id: int, nombre: string, nombre_en: ?string, categoria: string, equipo: string, imagen: ?string, en_espanol: bool}>
     */
    public function construirIndice(): array
    {
        $nombres = fn (int $idioma) => collect($this->todos('exercise-translation/', ['language' => $idioma]))
            ->filter(fn (array $t) => trim($t['name'] ?? '') !== '')
            ->mapWithKeys(fn (array $t) => [$t['exercise'] => trim($t['name'])]);

        $espanol = $nombres(self::IDIOMA_ESPANOL);
        $ingles = $nombres(self::IDIOMA_INGLES);
        $categorias = collect($this->todos('exercisecategory/'))->pluck('name', 'id');
        $equipos = collect($this->todos('equipment/'))->pluck('name', 'id');

        // La miniatura de 200 px de la imagen principal (o la primera).
        $imagenes = collect($this->todos('exerciseimage/'))
            ->sortByDesc('is_main')
            ->unique('exercise')
            ->mapWithKeys(fn (array $i) => [$i['exercise'] => $i['thumbnails']['small'] ?? $i['image']]);

        return collect($this->todos('exercise/'))
            ->map(function (array $e) use ($espanol, $ingles, $categorias, $equipos, $imagenes) {
                $nombre = $espanol[$e['id']] ?? $ingles[$e['id']] ?? null;
                if ($nombre === null) {
                    return null;
                }
                $enIngles = $ingles[$e['id']] ?? null;

                return [
                    'id' => (int) $e['id'],
                    'nombre' => $nombre,
                    'nombre_en' => $enIngles !== null && $enIngles !== $nombre ? $enIngles : null,
                    'categoria' => $this->nombreEn(self::CATEGORIAS, $categorias[$e['category']] ?? ''),
                    'equipo' => collect($e['equipment'] ?? [])
                        ->map(fn (int $id) => $this->nombreEn(self::EQUIPOS, $equipos[$id] ?? ''))
                        ->filter()
                        ->join(' · '),
                    'imagen' => $imagenes[$e['id']] ?? null,
                    'en_espanol' => isset($espanol[$e['id']]),
                ];
            })
            ->filter()
            // En español y con imagen primero; después, de la A a la Z.
            ->sortBy([
                fn (array $a, array $b) => $b['en_espanol'] <=> $a['en_espanol'],
                fn (array $a, array $b) => ($b['imagen'] !== null) <=> ($a['imagen'] !== null),
                fn (array $a, array $b) => Ejercicio::normalizar($a['nombre']) <=> Ejercicio::normalizar($b['nombre']),
            ])
            ->values()
            ->all();
    }

    /**
     * Todas las filas de un listado de la API, siguiendo las páginas ("next").
     *
     * @throws ConnectionException|RequestException
     */
    private function todos(string $ruta, array $parametros = []): array
    {
        $filas = [];
        $url = config('gogym.wger.url').'/'.$ruta;
        $parametros += ['limit' => 1000];

        while ($url !== null) {
            $respuesta = Http::timeout(120)->acceptJson()->get($url, $parametros)->throw();
            $filas = [...$filas, ...$respuesta->json('results', [])];
            $url = $respuesta->json('next');
            // "next" ya trae los parámetros en la URL.
            $parametros = [];
        }

        return $filas;
    }

    /**
     * Pasa la ficha de la API a una fila de la tabla `ejercicios`, con los
     * mismos campos que los de RepDB. null si no tiene nombre.
     */
    private function fila(array $json): ?array
    {
        $traducido = $this->traducir($json);
        if ($traducido === null) {
            return null;
        }

        // La descripción viene como párrafos y pasos ("• …"). Los pasos van a
        // "Cómo se hace"; si no hay pasos, los párrafos hacen de pasos.
        $lineas = collect(explode("\n", $traducido['descripcion']))->filter();
        $pasos = $lineas->filter(fn (string $l) => str_starts_with($l, '• '))->map(fn (string $l) => substr($l, strlen('• ')));
        $parrafos = $lineas->reject(fn (string $l) => str_starts_with($l, '• '));
        $categoria = $json['category']['name'] ?? '';
        $musculos = collect($json['muscles'] ?? [])->map(fn (array $m) => ($m['name_en'] ?? '') ?: ($m['name'] ?? ''));
        $imagenes = collect($json['images'] ?? [])->sortByDesc('is_main')->pluck('image')->values();
        $equipos = collect($json['equipment'] ?? [])->pluck('name')->reject(fn ($e) => $e === 'none (bodyweight exercise)');

        return $this->completar([
            'nombre' => $traducido['nombre'],
            'descripcion' => $pasos->isNotEmpty() ? $parrafos->first() ?? '' : '',
            'grupo' => $this->grupo($categoria, $musculos->all()),
            'categoria' => $categoria === 'Cardio' ? 'Cardio' : 'Fuerza',
            'equipo' => $equipos->isEmpty() ? 'Sin equipo' : $this->nombreEn(self::EQUIPOS, $equipos->first()),
            'peso_corporal' => $equipos->isEmpty(),
            'musculos' => $traducido['musculos'],
            'musculos_secundarios' => collect($json['muscles_secondary'] ?? [])
                ->map(fn (array $m) => $this->nombreEn(self::MUSCULOS, ($m['name_en'] ?? '') ?: ($m['name'] ?? '')))
                ->all(),
            'imagen' => $imagenes[0] ?? null,
            'imagen_final' => $imagenes[1] ?? null,
            'instrucciones' => ($pasos->isNotEmpty() ? $pasos : $parrafos)->values()->all(),
        ]);
    }

    /** Fila mínima con lo que hay en el índice, para cuando wger no responde. */
    private function filaDesdeIndice(array $entrada): array
    {
        $sinEquipo = in_array($entrada['equipo'], ['', 'Peso corporal'], true);

        return $this->completar([
            'nombre' => $entrada['nombre'],
            'grupo' => $this->grupo(array_search($entrada['categoria'], self::CATEGORIAS, true) ?: '', []),
            'categoria' => $entrada['categoria'] === 'Cardio' ? 'Cardio' : 'Fuerza',
            'equipo' => $sinEquipo ? 'Sin equipo' : explode(' · ', $entrada['equipo'])[0],
            'peso_corporal' => $sinEquipo,
            'imagen' => $entrada['imagen'],
        ]);
    }

    /** Completa la fila con los valores por defecto de las columnas que faltan. */
    private function completar(array $fila): array
    {
        return $fila + [
            'nombre_orden' => Ejercicio::normalizar($fila['nombre']),
            'descripcion' => '',
            // wger no clasifica por nivel.
            'nivel' => 'Todos los niveles',
            'musculos' => [],
            'musculos_secundarios' => [],
            'met' => config('gogym.met_por_defecto'),
            'imagen' => null,
            'imagen_final' => null,
            'instrucciones' => [],
            'consejos' => [],
        ];
    }

    /**
     * El grupo muscular con los mismos nombres de RepDB ("Pecho", "Pierna"…),
     * para que las pestañas de la rutina los agrupen igual. "Arms" se separa
     * en bíceps o tríceps según el músculo principal.
     */
    private function grupo(string $categoria, array $musculos): string
    {
        if ($categoria === 'Arms') {
            return in_array('Triceps', $musculos, true) ? 'Tríceps' : 'Bíceps';
        }

        return [
            'Abs' => 'Core',
            'Back' => 'Espalda',
            'Calves' => 'Pierna',
            'Cardio' => 'Cuerpo completo',
            'Chest' => 'Pecho',
            'Legs' => 'Pierna',
            'Shoulders' => 'Hombro',
        ][$categoria] ?? 'Cuerpo completo';
    }

    /**
     * Pasa un ejercicio de la API al formato de la vista. null si no tiene
     * nombre en español ni en inglés.
     */
    private function traducir(array $json): ?array
    {
        $traducciones = collect($json['translations'] ?? []);
        $espanol = $traducciones->firstWhere('language', self::IDIOMA_ESPANOL);
        $traduccion = $espanol ?? $traducciones->firstWhere('language', self::IDIOMA_INGLES);
        $nombre = trim($traduccion['name'] ?? '');

        if ($traduccion === null || $nombre === '') {
            return null;
        }

        // La imagen marcada como principal o, si ninguna lo está, la primera.
        $imagenes = collect($json['images'] ?? []);
        $imagen = $imagenes->firstWhere('is_main', true) ?? $imagenes->first();

        return [
            'id' => (int) $json['id'],
            'nombre' => $nombre,
            'descripcion' => $this->textoPlano($traduccion['description'] ?? ''),
            'categoria' => $this->nombreEn(self::CATEGORIAS, $json['category']['name'] ?? ''),
            // Los músculos traen el nombre latino ("Biceps femoris") y uno común
            // en inglés ("Hamstrings", en name_en); se traduce el común.
            'musculos' => collect($json['muscles'] ?? [])
                ->map(fn (array $m) => $this->nombreEn(self::MUSCULOS, ($m['name_en'] ?? '') ?: ($m['name'] ?? '')))
                ->all(),
            'equipamiento' => collect($json['equipment'] ?? [])
                ->map(fn (array $e) => $this->nombreEn(self::EQUIPOS, $e['name'] ?? ''))
                ->all(),
            'imagen' => $imagen['image'] ?? null,
            'en_espanol' => $espanol !== null,
        ];
    }

    /** El nombre traducido según la tabla, o el original si no está. */
    private function nombreEn(array $tabla, string $nombre): string
    {
        return $tabla[$nombre] ?? $nombre;
    }

    /**
     * wger manda la descripción en HTML ("<p>Párate…</p><ol><li>…</li></ol>").
     * Se pasa a texto: cada párrafo o paso en su línea, los pasos con viñeta.
     */
    private function textoPlano(string $html): string
    {
        $texto = preg_replace(
            ['/<li[^>]*>/i', '/<br\s*\/?>/i', '/<\/(p|ol|ul|h\d)>/i'],
            ["\n• ", "\n", "\n"],
            $html,
        );
        // strip_tags saca las etiquetas que quedan; html_entity_decode cambia
        // &amp;, &quot;… por su carácter. &nbsp; queda como espacio duro
        // (\u{00A0}), que trim() no quita: se pasa a un espacio normal.
        $texto = html_entity_decode(strip_tags($texto), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $texto = str_replace("\u{00A0}", ' ', $texto);

        return collect(explode("\n", $texto))
            ->map(fn (string $linea) => trim($linea))
            ->filter()
            ->join("\n");
    }
}

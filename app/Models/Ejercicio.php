<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Un ejercicio. La mayoría son del catálogo RepDB (EjercicioSeeder); los que
 * tienen id "wger-{id}" se copiaron de wger al agregarlos a una rutina
 * (App\Support\Wger::importar).
 */
class Ejercicio extends Model
{
    /** Prefijo del id de los ejercicios copiados de wger. */
    public const PREFIJO_WGER = 'wger-';

    public $incrementing = false;

    public $timestamps = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'peso_corporal' => 'boolean',
            'musculos' => 'array',
            'musculos_secundarios' => 'array',
            'met' => 'float',
            'instrucciones' => 'array',
            'consejos' => 'array',
        ];
    }

    /**
     * Texto normalizado para ordenar: en minúsculas y sin tildes.
     * "Élevación Lateral" → "elevacion lateral". Se guarda en la columna
     * nombre_orden para que la lista salga en orden alfabético real.
     * Esto porque sino se priorizan las mayúsculas y las tildes y el orden no es el que esperado.
     * Se usa en EjercicioController::index() para ordenar la lista de ejercicios
     * y para buscar sin que importen las tildes ni las mayúsculas.
     */
    public static function normalizar(string $texto): string
    {
        // Str::ascii cambia las letras con tilde por su versión simple (á → a, ñ → n)
        // y Str::lower pasa todo a minúsculas.
        return Str::lower(Str::ascii($texto));
    }

    /**
     * Solo el catálogo RepDB, sin los copiados de wger: es lo que muestra la
     * biblioteca y lo que puede elegir la IA. Ejercicio::catalogo()->…
     */
    #[Scope]
    protected function catalogo(Builder $consulta): void
    {
        $consulta->where('id', 'not like', self::PREFIJO_WGER.'%');
    }

    /**
     * Busca por nombre: cada palabra tiene que aparecer, en cualquier orden y
     * sin importar tildes ni mayúsculas ("press banca" encuentra "Press de
     * banca"). Con el texto vacío no filtra nada.
     */
    #[Scope]
    protected function buscar(Builder $consulta, ?string $texto): void
    {
        foreach (preg_split('/\s+/', self::normalizar(trim((string) $texto)), -1, PREG_SPLIT_NO_EMPTY) as $palabra) {
            $consulta->where('nombre_orden', 'like', '%'.$palabra.'%');
        }
    }

    /** ¿Se copió de wger? (sus datos llevan atribución a wger.de) */
    protected function esWger(): Attribute
    {
        return Attribute::get(fn () => str_starts_with((string) $this->id, self::PREFIJO_WGER));
    }

    /** URL completa de la imagen, o null si el ejercicio no tiene. */
    protected function urlImagen(): Attribute
    {
        return Attribute::get(fn () => $this->url($this->imagen));
    }

    /**
     * URL de la foto del final del movimiento (la ficha alterna las dos para
     * mostrar el gesto completo), o null si no tiene.
     */
    protected function urlImagenFinal(): Attribute
    {
        return Attribute::get(fn () => $this->url($this->imagen_final));
    }

    /**
     * Las imágenes de RepDB guardan solo el nombre del archivo (la base sale
     * de config); las de wger ya vienen con la URL completa.
     */
    private function url(?string $imagen): ?string
    {
        if (empty($imagen)) {
            return null;
        }

        return str_starts_with($imagen, 'https://') ? $imagen : config('gogym.imagenes_url').$imagen;
    }
}

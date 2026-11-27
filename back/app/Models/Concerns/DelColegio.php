<?php

namespace App\Models\Concerns;

use App\Models\Colegio;
use App\Support\ColegioActual;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * El modelo pertenece a un colegio (columna colegio_id):
 * - Las consultas se limitan al colegio de la sesión (ColegioActual::id(); sin colegio, no filtra).
 * - Al crear, colegio_id se toma del registro padre (const COLEGIO_DESDE = relación belongsTo),
 *   si no del colegio de la sesión y, si no hay, del colegio principal.
 * - Con const COLEGIO_COMPARTIDO = true, colegio_id null es un registro común a todos
 *   (catálogo nacional): se ve desde cualquier colegio y no se completa con el principal.
 */
trait DelColegio
{
    public static function bootDelColegio(): void
    {
        static::addGlobalScope('colegio', function (Builder $query) {
            $id = ColegioActual::id();
            if ($id === null) {
                return;
            }
            $columna = $query->getModel()->qualifyColumn('colegio_id');
            // Usuarios: también los que tienen el colegio como adicional (colegio_usuario)
            if (defined(static::class.'::COLEGIO_PIVOTE')) {
                ColegioActual::usuariosDe($query, $id, $query->getModel()->getTable());

                return;
            }
            static::colegioCompartido()
                ? $query->where(fn ($q) => $q->where($columna, $id)->orWhereNull($columna))
                : $query->where($columna, $id);
        });

        static::creating(function (Model $model) {
            // Un colegio_id explícito (aunque sea null) se respeta
            // (y en migraciones anteriores a la tabla colegios la columna aún no existe)
            if (array_key_exists('colegio_id', $model->getAttributes()) || ! ColegioActual::habilitado()) {
                return;
            }
            $id = $model->colegioDelPadre()
                ?? (static::colegioCompartido() ? ColegioActual::id() : ColegioActual::paraCrear());
            if ($id !== null) {
                $model->colegio_id = $id;
            }
        });
    }

    public static function colegioCompartido(): bool
    {
        return defined(static::class.'::COLEGIO_COMPARTIDO') && static::COLEGIO_COMPARTIDO;
    }

    /** colegio_id del registro padre (sin filtros de colegio), si el modelo declara COLEGIO_DESDE. */
    protected function colegioDelPadre(): ?int
    {
        if (! defined(static::class.'::COLEGIO_DESDE')) {
            return null;
        }

        foreach ((array) static::COLEGIO_DESDE as $relacion) {
            $rel = $this->{$relacion}();
            if (! $rel instanceof BelongsTo || ! $this->getAttribute($rel->getForeignKeyName())) {
                continue;
            }
            $id = $rel->getRelated()->newQueryWithoutScopes()
                ->whereKey($this->getAttribute($rel->getForeignKeyName()))
                ->value('colegio_id');
            if ($id) {
                return (int) $id;
            }
        }

        return null;
    }

    public function colegio(): BelongsTo
    {
        return $this->belongsTo(Colegio::class);
    }

    /** Sin el filtro del colegio de la sesión. */
    public function scopeDeTodosLosColegios(Builder $query): Builder
    {
        return $query->withoutGlobalScope('colegio');
    }
}

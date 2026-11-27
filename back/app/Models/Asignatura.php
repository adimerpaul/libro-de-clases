<?php

namespace App\Models;

use App\Models\Concerns\DelColegio;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

class Asignatura extends Model implements Auditable
{
    use AuditableTrait, DelColegio, SoftDeletes;

    /** Sin colegio = asignatura del catálogo nacional, común a todos los colegios. */
    public const COLEGIO_COMPARTIDO = true;

    protected $fillable = ['nombre', 'codigo', 'color', 'activo', 'colegio_id'];

    protected function casts(): array
    {
        return ['activo' => 'boolean'];
    }

    public function asignaciones(): HasMany
    {
        return $this->hasMany(Asignacion::class);
    }
}

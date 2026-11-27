<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * Establecimiento educacional (RBD del Mineduc). Cursos, asignaturas propias,
 * usuarios, estudiantes y el resto de los datos del libro llevan colegio_id.
 */
class Colegio extends Model implements Auditable
{
    use AuditableTrait, SoftDeletes;

    protected $fillable = [
        'rbd', 'nombre', 'direccion', 'comuna', 'region', 'dependencia', 'sostenedor',
        'niveles', 'regimen_evaluacion', 'ficha_mineduc', 'referencia_visual', 'matricula_referencial',
        'logo_archivo', 'logo_tipo', 'es_demo', 'activo',
    ];

    protected function casts(): array
    {
        return [
            'rbd' => 'integer',
            'niveles' => 'array',
            'matricula_referencial' => 'integer',
            'es_demo' => 'boolean',
            'activo' => 'boolean',
        ];
    }

    public function usuarios(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function cursos(): HasMany
    {
        return $this->hasMany(Curso::class);
    }

    /** Lo que muestra la barra superior y los selectores. */
    public function resumen(): array
    {
        return [
            'id' => $this->id,
            'rbd' => $this->rbd,
            'nombre' => $this->nombre,
            'comuna' => $this->comuna,
            'region' => $this->region,
        ];
    }
}

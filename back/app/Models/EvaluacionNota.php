<?php

namespace App\Models;

use App\Models\Concerns\DelColegio;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/** Columna de la planilla de notas de una asignación (curso + asignatura), como en el libro físico. */
class EvaluacionNota extends Model implements Auditable
{
    use AuditableTrait, DelColegio, SoftDeletes;

    /** El colegio se hereda de: */
    public const COLEGIO_DESDE = ['asignacion'];

    protected $table = 'notas_evaluaciones';

    protected $fillable = [
        'asignacion_id', 'docente_id', 'objetivo_aprendizaje_id', 'nombre', 'fecha', 'periodo', 'coeficiente', 'promedia', 'descripcion',
    ];

    protected $hidden = ['deleted_at'];

    protected function casts(): array
    {
        return [
            'fecha' => 'date:Y-m-d',
            'periodo' => 'integer',
            'coeficiente' => 'integer',
            'promedia' => 'boolean',
        ];
    }

    /** Soft delete en cascada de sus notas. */
    protected static function booted(): void
    {
        static::deleting(fn (EvaluacionNota $e) => $e->notas()->get()->each->delete());
    }

    public function asignacion(): BelongsTo
    {
        return $this->belongsTo(Asignacion::class);
    }

    public function objetivo(): BelongsTo
    {
        return $this->belongsTo(ObjetivoAprendizaje::class, 'objetivo_aprendizaje_id');
    }

    public function notas(): HasMany
    {
        return $this->hasMany(Nota::class, 'evaluacion_id');
    }
}

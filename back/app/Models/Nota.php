<?php

namespace App\Models;

use App\Models\Concerns\DelColegio;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/** Nota (1,0–7,0) de un estudiante en una evaluación de la planilla del libro. */
class Nota extends Model implements Auditable
{
    use AuditableTrait, DelColegio, SoftDeletes;

    /** El colegio se hereda de: */
    public const COLEGIO_DESDE = ['evaluacion', 'estudiante'];

    protected $table = 'notas';

    protected $fillable = ['evaluacion_id', 'estudiante_id', 'nota', 'observacion', 'registrado_por_id'];

    protected $hidden = ['deleted_at'];

    protected function casts(): array
    {
        return ['nota' => 'float'];
    }

    public function evaluacion(): BelongsTo
    {
        return $this->belongsTo(EvaluacionNota::class, 'evaluacion_id');
    }

    public function estudiante(): BelongsTo
    {
        return $this->belongsTo(Estudiante::class);
    }
}

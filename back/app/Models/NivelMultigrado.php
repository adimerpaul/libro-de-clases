<?php

namespace App\Models;

use App\Models\Concerns\DelColegio;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/** Un curso del aula multigrado: OA oficial (con snapshot), actividad, evidencia, apoyo y criterio. */
class NivelMultigrado extends Model implements Auditable
{
    use AuditableTrait, DelColegio, SoftDeletes;

    /** El colegio se hereda de: */
    public const COLEGIO_DESDE = ['planificacion'];

    protected $table = 'mg_planificacion_cursos';

    protected $fillable = [
        'planificacion_id', 'curso_id', 'nivel', 'orden', 'objetivo_aprendizaje_id', 'oa_codigo', 'oa_texto', 'oa_version',
        'actividad', 'evidencia', 'apoyo', 'criterio', 'leccion_id',
    ];

    protected function casts(): array
    {
        return ['orden' => 'integer'];
    }

    public function planificacion(): BelongsTo
    {
        return $this->belongsTo(PlanificacionMultigrado::class, 'planificacion_id');
    }

    public function curso(): BelongsTo
    {
        return $this->belongsTo(Curso::class);
    }

    public function objetivo(): BelongsTo
    {
        return $this->belongsTo(ObjetivoAprendizaje::class, 'objetivo_aprendizaje_id');
    }

    public function leccion(): BelongsTo
    {
        return $this->belongsTo(Planificacion::class, 'leccion_id');
    }
}

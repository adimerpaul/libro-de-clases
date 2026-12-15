<?php

namespace App\Models;

use App\Models\Concerns\DelColegio;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/** Asistencia de un estudiante en un día, tomada por una persona: prevalece sobre la marca del lector. */
class AsistenciaDiaria extends Model implements Auditable
{
    use AuditableTrait, DelColegio, SoftDeletes;

    /** El colegio se hereda de: */
    public const COLEGIO_DESDE = ['curso', 'estudiante'];

    public const PRESENTE = 'P';

    public const ATRASO = 'T';

    public const AUSENTE = 'A';

    public const ESTADOS = [self::PRESENTE, self::ATRASO, self::AUSENTE];

    protected $table = 'asistencias_diarias';

    protected $fillable = ['curso_id', 'estudiante_id', 'fecha', 'estado', 'registrado_por_id'];

    protected $hidden = ['deleted_at'];

    protected function casts(): array
    {
        return ['fecha' => 'date:Y-m-d'];
    }

    public function curso(): BelongsTo
    {
        return $this->belongsTo(Curso::class);
    }

    public function estudiante(): BelongsTo
    {
        return $this->belongsTo(Estudiante::class);
    }

    public function registradoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registrado_por_id');
    }
}

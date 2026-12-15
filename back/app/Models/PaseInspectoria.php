<?php

namespace App\Models;

use App\Models\Concerns\DelColegio;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/** Ingreso fuera de horario o salida durante la jornada, autorizado por Inspectoría. No se borra: se anula. */
class PaseInspectoria extends Model implements Auditable
{
    use AuditableTrait, DelColegio, SoftDeletes;

    /** El colegio se hereda de: */
    public const COLEGIO_DESDE = ['curso'];

    protected $table = 'pases_inspectoria';

    protected $fillable = [
        'estudiante_id', 'curso_id', 'tipo', 'motivo', 'fecha', 'hora', 'justificado',
        'retira_relacion', 'retira_nombre', 'retira_documento', 'hora_regreso', 'observacion',
        'autorizado_por', 'anulado_por', 'anulado_en', 'motivo_anulacion',
    ];

    protected $hidden = ['deleted_at'];

    protected function casts(): array
    {
        return ['fecha' => 'date:Y-m-d', 'justificado' => 'boolean', 'anulado_en' => 'datetime'];
    }

    public function scopeVigentes(Builder $query): Builder
    {
        return $query->whereNull('anulado_en');
    }

    public function estudiante(): BelongsTo
    {
        return $this->belongsTo(Estudiante::class);
    }

    public function curso(): BelongsTo
    {
        return $this->belongsTo(Curso::class);
    }

    public function autorizadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'autorizado_por');
    }

    public function anuladoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'anulado_por');
    }
}

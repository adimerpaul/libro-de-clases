<?php

namespace App\Models;

use App\Models\Concerns\DelColegio;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/** Planificación articulada de un aula multigrado: tema común + OA por curso (App\Support\Multigrado). */
class PlanificacionMultigrado extends Model implements Auditable
{
    use AuditableTrait, DelColegio, SoftDeletes;

    protected $table = 'mg_planificaciones';

    protected $fillable = [
        'docente_id', 'asignatura_id', 'anio', 'fecha', 'hora_inicio', 'duracion_minutos', 'tema', 'pregunta',
        'contexto', 'inicio', 'desarrollo', 'cierre', 'momentos', 'metodologias', 'recursos', 'producto', 'estado',
        'observacion_utp', 'revisado_por_id', 'revisado_en', 'publicada_por_id', 'publicada_en', 'en_microcentro', 'origen_id',
    ];

    protected function casts(): array
    {
        return [
            'fecha' => 'date:Y-m-d',
            'anio' => 'integer',
            'duracion_minutos' => 'integer',
            'momentos' => 'array',
            'metodologias' => 'array',
            'recursos' => 'array',
            'en_microcentro' => 'boolean',
            'revisado_en' => 'datetime',
            'publicada_en' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(function (PlanificacionMultigrado $p) {
            $p->niveles()->get()->each->delete();
        });
    }

    public function niveles(): HasMany
    {
        return $this->hasMany(NivelMultigrado::class, 'planificacion_id')->orderBy('orden');
    }

    public function docente(): BelongsTo
    {
        return $this->belongsTo(User::class, 'docente_id');
    }

    public function asignatura(): BelongsTo
    {
        return $this->belongsTo(Asignatura::class);
    }

    public function revisor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revisado_por_id');
    }

    public function origen(): BelongsTo
    {
        return $this->belongsTo(self::class, 'origen_id');
    }

    /** Duplicadas desde el Microcentro a partir de esta. */
    public function copias(): HasMany
    {
        return $this->hasMany(self::class, 'origen_id');
    }
}

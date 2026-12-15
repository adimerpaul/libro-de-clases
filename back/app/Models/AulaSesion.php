<?php

namespace App\Models;

use App\Models\Concerns\DelColegio;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * Sesión del aula virtual de un curso. Es un borrador editable hasta que se publica
 * (publicada_en); publicada queda fija. No registra asistencia ni leccionario.
 */
class AulaSesion extends Model implements Auditable
{
    use AuditableTrait, DelColegio, SoftDeletes;

    /** El colegio se hereda de: */
    public const COLEGIO_DESDE = ['curso'];

    public const MODALIDADES = ['presencial', 'virtual'];

    protected $table = 'aula_sesiones';

    protected $fillable = [
        'curso_id', 'asignatura_id', 'autor_id', 'titulo', 'modalidad', 'fecha', 'hora_inicio',
        'instrucciones', 'enlace_reunion', 'enlace_material', 'actividad', 'publicada_en',
    ];

    protected $hidden = ['deleted_at'];

    protected static function booted(): void
    {
        static::deleting(fn (AulaSesion $s) => $s->entregas()->get()->each->delete());
    }

    protected function casts(): array
    {
        return ['fecha' => 'date:Y-m-d', 'publicada_en' => 'datetime'];
    }

    public function curso(): BelongsTo
    {
        return $this->belongsTo(Curso::class);
    }

    public function asignatura(): BelongsTo
    {
        return $this->belongsTo(Asignatura::class);
    }

    public function autor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'autor_id');
    }

    public function entregas(): HasMany
    {
        return $this->hasMany(AulaEntrega::class, 'sesion_id');
    }
}

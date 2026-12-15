<?php

namespace App\Models;

use App\Models\Concerns\DelColegio;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/** Respuesta única de un estudiante a la actividad de una sesión del aula virtual, con su retroalimentación. */
class AulaEntrega extends Model implements Auditable
{
    use AuditableTrait, DelColegio, SoftDeletes;

    /** El colegio se hereda de: */
    public const COLEGIO_DESDE = ['sesion'];

    protected $table = 'aula_entregas';

    protected $fillable = ['sesion_id', 'estudiante_id', 'respuesta', 'retroalimentacion', 'revisor_id', 'revisada_en'];

    protected $hidden = ['deleted_at'];

    protected function casts(): array
    {
        return ['revisada_en' => 'datetime'];
    }

    public function sesion(): BelongsTo
    {
        return $this->belongsTo(AulaSesion::class, 'sesion_id');
    }

    public function estudiante(): BelongsTo
    {
        return $this->belongsTo(Estudiante::class);
    }

    public function revisor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revisor_id');
    }
}

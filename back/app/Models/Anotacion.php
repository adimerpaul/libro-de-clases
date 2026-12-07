<?php

namespace App\Models;

use App\Models\Concerns\DelColegio;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/** Anotación positiva o negativa de la hoja de vida del estudiante en el libro de clases. */
class Anotacion extends Model implements Auditable
{
    use AuditableTrait, DelColegio, SoftDeletes;

    /** El colegio se hereda de: */
    public const COLEGIO_DESDE = ['curso'];

    protected $table = 'anotaciones';

    protected $fillable = ['estudiante_id', 'curso_id', 'asignatura_id', 'autor_id', 'tipo', 'categoria', 'gravedad', 'fecha', 'descripcion'];

    protected $hidden = ['deleted_at'];

    protected function casts(): array
    {
        return ['fecha' => 'date:Y-m-d'];
    }

    public function estudiante(): BelongsTo
    {
        return $this->belongsTo(Estudiante::class);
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
}

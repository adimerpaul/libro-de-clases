<?php

namespace App\Models;

use App\Models\Concerns\DelColegio;
use App\Support\Pie;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/** Ficha del estudiante. Su curso en cada año escolar está en Matricula. */
class Estudiante extends Model implements Auditable
{
    use AuditableTrait, DelColegio, SoftDeletes;

    protected $fillable = [
        'colegio_id',
        'run', 'nombres', 'apellido_paterno', 'apellido_materno', 'fecha_nacimiento', 'sexo', 'direccion',
        'apoderado_nombre', 'apoderado_run', 'apoderado_telefono', 'apoderado_email', 'pie', 'observaciones',
    ];

    protected $appends = ['nombre_completo'];

    protected $hidden = ['deleted_at'];

    /** La FK borra en cascada solo en un DELETE real; con soft delete se replica aquí. */
    protected static function booted(): void
    {
        // Tarjeta RFID ficticia ("RFID-000123" = id) para que el estudiante pueda marcar en /rfid
        // y su asistencia llegue al libro; la tarjeta real se registra después.
        static::created(function (Estudiante $e) {
            TarjetaRfid::create(['estudiante_id' => $e->id, 'codigo' => sprintf('RFID-%06d', $e->id), 'activa' => true]);
        });

        static::deleting(function (Estudiante $e) {
            $e->matriculas()->get()->each->delete();
            $e->pieCasos()->get()->each->delete();
            $e->vinculos()->get()->each->delete();
            $e->calificaciones()->get()->each->delete();
            $e->notas()->get()->each->delete();
            $e->alertasBienestar()->get()->each->delete();
            $e->diagnosticosSocioemocionales()->get()->each->delete();
            Anotacion::where('estudiante_id', $e->id)->get()->each->delete();
            AsistenciaDiaria::where('estudiante_id', $e->id)->get()->each->delete();
            PaseInspectoria::where('estudiante_id', $e->id)->get()->each->delete();
            AulaEntrega::where('estudiante_id', $e->id)->get()->each->delete();
        });
    }

    protected function casts(): array
    {
        return [
            'fecha_nacimiento' => 'date:Y-m-d',
            'pie' => 'boolean',
        ];
    }

    /** "Soto Muñoz, Marcela Andrea" (así se ordena la nómina) */
    protected function nombreCompleto(): Attribute
    {
        return Attribute::get(fn () => trim("{$this->apellido_paterno} {$this->apellido_materno}").", {$this->nombres}");
    }

    public function matriculas(): HasMany
    {
        return $this->hasMany(Matricula::class);
    }

    /** Cuenta propia del estudiante (rol Estudiante) para el aula virtual. */
    public function cuenta(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** Cuentas de apoderado/tutor que pueden ver al estudiante en el portal de familia. */
    public function vinculos(): HasMany
    {
        return $this->hasMany(VinculoApoderado::class);
    }

    /** Educación Emocional: seguimiento de bienestar (confidencial) y diagnósticos tipo DIA. */
    public function alertasBienestar(): HasMany
    {
        return $this->hasMany(AlertaBienestar::class);
    }

    public function diagnosticosSocioemocionales(): HasMany
    {
        return $this->hasMany(DiagnosticoSocioemocional::class);
    }

    public function calificaciones(): HasMany
    {
        return $this->hasMany(Calificacion::class);
    }

    /** Notas de la planilla del libro (EvaluacionNota). */
    public function notas(): HasMany
    {
        return $this->hasMany(Nota::class);
    }

    public function pieCasos(): HasMany
    {
        return $this->hasMany(PieCaso::class);
    }

    /** "pie" = su caso del año más reciente sigue vigente (en evaluación o activo). */
    public function sincronizarPie(): void
    {
        if ($this->trashed()) {
            return;
        }
        $ultimo = $this->pieCasos()->orderByDesc('anio')->first();
        $this->forceFill(['pie' => $ultimo && in_array($ultimo->estado, Pie::VIGENTES, true)])->saveQuietly();
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\Curso;
use App\Models\LibretaEntrada;
use App\Models\Matricula;
use App\Models\PaseInspectoria;
use App\Models\User;
use App\Support\Inspectoria;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Inspectoría digital: autoriza ingresos fuera de horario y salidas durante la jornada.
 * - inspectoria.ver: todos los cursos; sin él, el docente consulta los de sus cursos (sin el documento de quien retira).
 * - inspectoria.crear autoriza y registra el regreso; .editar corrige; .eliminar anula con motivo (no se borra).
 * No modifica la asistencia. Todo queda auditado (owen-it/laravel-auditing).
 */
class InspectoriaController extends Controller
{
    private const VER = 'inspectoria.ver';

    private const CREAR = 'inspectoria.crear';

    private const EDITAR = 'inspectoria.editar';

    private const ELIMINAR = 'inspectoria.eliminar';

    private const RELACIONES = ['estudiante:id,run,nombres,apellido_paterno,apellido_materno', 'curso:id,nivel,letra,anio,colegio_id', 'curso.colegio:id,nombre', 'autorizadoPor:id,name', 'anuladoPor:id,name'];

    public function catalogos(Request $request)
    {
        $cursos = Curso::where('anio', $request->integer('anio') ?: now()->year)
            ->visiblesPara($request->user(), self::VER)->with('colegio:id,nombre')->get(['id', 'nivel', 'letra', 'anio', 'colegio_id']);

        return Inspectoria::catalogos() + [
            'certificados' => array_map(fn ($v, $l) => ['value' => $v, 'label' => $l], array_keys(LibroController::CERTIFICADOS), LibroController::CERTIFICADOS),
            'cursos' => Curso::ordenar($cursos)
                ->map(fn (Curso $c) => ['id' => $c->id, 'nombre' => $c->nombre, 'colegio_id' => $c->colegio_id, 'colegio' => $c->colegio?->nombre])->values(),
        ];
    }

    /** Nómina para los formularios: activa o, para certificados, completa (?todas=1). El apoderado, solo para quien autoriza o corrige. */
    public function nomina(Request $request, Curso $curso)
    {
        $user = $request->user();
        $gestiona = $user->tienePermiso(self::CREAR) || $user->tienePermiso(self::EDITAR);
        abort_unless($gestiona || Curso::visiblesPara($user, self::VER)->whereKey($curso->id)->exists(), 403, 'Solo puedes consultar tus cursos.');

        return $curso->matriculas()->when(! $request->boolean('todas'), fn ($q) => $q->activas())
            ->with('estudiante:id,run,nombres,apellido_paterno,apellido_materno,apoderado_nombre,apoderado_run,apoderado_telefono')
            ->orderBy('numero_lista')->get()->filter(fn (Matricula $m) => $m->estudiante)
            ->map(fn (Matricula $m) => [
                'id' => $m->estudiante_id,
                'numero_lista' => $m->numero_lista,
                'nombre' => $m->estudiante->nombre_completo,
                'estado' => $m->estado,
            ] + ($gestiona ? $m->estudiante->only(['apoderado_nombre', 'apoderado_run', 'apoderado_telefono']) : []))->values();
    }

    /** Registro diario: los pases entre "desde" y "hasta" (por defecto hoy) y los avisos de retiro de las familias. */
    public function index(Request $request)
    {
        $datos = $request->validate([
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:desde'],
        ]);
        $user = $request->user();
        $desde = $datos['desde'] ?? now()->toDateString();
        $hasta = $datos['hasta'] ?? $desde;

        $pases = PaseInspectoria::whereIn('curso_id', Curso::visiblesPara($user, self::VER)->select('id'))
            ->whereDate('fecha', '>=', $desde)->whereDate('fecha', '<=', $hasta)
            ->with(self::RELACIONES)->orderByDesc('fecha')->orderByDesc('hora')->orderByDesc('id')->get();

        return [
            'pases' => $pases->map(fn (PaseInspectoria $p) => $this->fila($p, $user))->values(),
            'avisos' => $user->tienePermiso(self::CREAR) ? $this->avisos($desde, $hasta, $pases) : [],
        ];
    }

    public function store(Request $request)
    {
        $datos = $this->validar($request);

        $pase = DB::transaction(function () use ($datos, $request) {
            $this->sinSalidaAbierta($datos);

            return PaseInspectoria::create($datos + ['autorizado_por' => $request->user()->id]);
        });

        return response()->json($this->fila($pase->load(self::RELACIONES), $request->user()), 201);
    }

    public function update(Request $request, PaseInspectoria $pase)
    {
        $this->vigente($pase);
        $datos = $this->validar($request, $pase);

        DB::transaction(function () use ($datos, $pase) {
            $this->sinSalidaAbierta($datos, $pase);
            $pase->update($datos);
        });

        return $this->fila($pase->fresh(self::RELACIONES), $request->user());
    }

    /** El estudiante que salió vuelve en la misma jornada. */
    public function regreso(Request $request, PaseInspectoria $pase)
    {
        $this->vigente($pase);
        abort_unless($pase->tipo === Inspectoria::SALIDA, 422, 'Solo una salida puede tener regreso.');
        abort_if((bool) $pase->hora_regreso, 409, "El regreso ya se registró a las {$pase->hora_regreso}.");
        $datos = $request->validate(['hora' => ['required', 'date_format:H:i']]);
        if ($datos['hora'] <= $pase->hora) {
            throw ValidationException::withMessages(['hora' => "El regreso debe ser posterior a la salida ({$pase->hora})."]);
        }
        $pase->update(['hora_regreso' => $datos['hora']]);

        return $this->fila($pase->fresh(self::RELACIONES), $request->user());
    }

    public function anular(Request $request, PaseInspectoria $pase)
    {
        $this->vigente($pase);
        $datos = $request->validate(['motivo' => ['required', 'string', 'min:5', 'max:300']]);
        $pase->update(['anulado_por' => $request->user()->id, 'anulado_en' => now(), 'motivo_anulacion' => trim($datos['motivo'])]);

        return $this->fila($pase->fresh(self::RELACIONES), $request->user());
    }

    // ── Reglas ──

    private function vigente(PaseInspectoria $pase): void
    {
        abort_if((bool) $pase->anulado_en, 409, 'La autorización está anulada.');
    }

    private function validar(Request $request, ?PaseInspectoria $pase = null): array
    {
        $salida = $request->input('tipo') === Inspectoria::SALIDA;
        $conPersona = $salida && $request->input('retira_relacion') !== Inspectoria::SOLO;
        $motivos = $salida ? Inspectoria::MOTIVOS[Inspectoria::SALIDA] : Inspectoria::MOTIVOS[Inspectoria::INGRESO];

        $datos = $request->validate([
            'curso_id' => ['required', 'integer'],
            'estudiante_id' => ['required', 'integer'],
            'tipo' => ['required', Rule::in($pase ? [$pase->tipo] : array_keys(Inspectoria::TIPOS))],
            'motivo' => ['required', Rule::in(array_keys($motivos))],
            'fecha' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'hora' => ['required', 'date_format:H:i'],
            'justificado' => ['boolean'],
            'retira_relacion' => [Rule::requiredIf($salida), 'nullable', Rule::in(array_keys(Inspectoria::RELACIONES))],
            'retira_nombre' => [Rule::requiredIf($conPersona), 'nullable', 'string', 'max:150'],
            'retira_documento' => [Rule::requiredIf($conPersona), 'nullable', 'string', 'max:30'],
            // Se confirma en cada autorización; no se guarda: sin ella no hay pase
            'identidad_verificada' => $conPersona ? ['accepted'] : ['nullable'],
            'observacion' => [Rule::requiredIf($request->input('motivo') === 'otro' || ($salida && ! $conPersona)), 'nullable', 'string', 'max:1000'],
        ], [
            'fecha.before_or_equal' => 'La autorización no puede tener una fecha futura.',
            'retira_relacion.required' => 'Indica quién retira al estudiante.',
            'retira_nombre.required' => 'Indica el nombre de quien retira al estudiante.',
            'retira_documento.required' => 'Indica el RUN o documento de quien retira al estudiante.',
            'identidad_verificada.accepted' => 'Confirma que verificaste la identidad de quien retira al estudiante.',
            'observacion.required' => $request->input('motivo') === 'otro'
                ? 'Detalla el motivo en la observación.'
                : 'Indica en la observación cómo autorizó el apoderado que se retire solo(a).',
        ]);
        unset($datos['identidad_verificada']);

        $datos['justificado'] = ! $salida && ($datos['justificado'] ?? false);
        if (! $conPersona) {
            $datos['retira_nombre'] = $datos['retira_documento'] = null;
        }
        if (! $salida) {
            $datos['retira_relacion'] = null;
        }

        $curso = Curso::find($datos['curso_id']);
        if (! $curso) {
            throw ValidationException::withMessages(['curso_id' => 'El curso no existe en este colegio.']);
        }
        if ((int) substr($datos['fecha'], 0, 4) !== (int) $curso->anio) {
            throw ValidationException::withMessages(['fecha' => "La fecha debe ser del año escolar del curso ({$curso->anio})."]);
        }
        // Al corregir un pase del mismo estudiante no importa si después se dio de baja
        $mismo = $pase && $pase->curso_id === $curso->id && $pase->estudiante_id === (int) $datos['estudiante_id'];
        if (! $mismo && ! Matricula::where('curso_id', $curso->id)->where('estudiante_id', $datos['estudiante_id'])->activas()->exists()) {
            throw ValidationException::withMessages(['estudiante_id' => 'El estudiante no tiene matrícula activa en el curso.']);
        }
        if ($pase?->hora_regreso && $datos['hora'] >= $pase->hora_regreso) {
            throw ValidationException::withMessages(['hora' => "La salida debe ser anterior al regreso ({$pase->hora_regreso})."]);
        }

        return $datos;
    }

    /** Quien salió y no ha vuelto no puede salir otra vez ni ingresar con un pase nuevo: se registra su regreso. */
    private function sinSalidaAbierta(array $datos, ?PaseInspectoria $pase = null): void
    {
        // Una salida ya cerrada con su regreso puede corregirse aunque después haya otra abierta
        if ($pase?->hora_regreso) {
            return;
        }
        $abierta = PaseInspectoria::vigentes()->where('estudiante_id', $datos['estudiante_id'])
            ->where('tipo', Inspectoria::SALIDA)->whereDate('fecha', $datos['fecha'])->whereNull('hora_regreso')
            ->when($pase, fn ($q) => $q->whereKeyNot($pase->id))
            ->when($datos['tipo'] === Inspectoria::INGRESO, fn ($q) => $q->where('hora', '<=', $datos['hora']))
            ->lockForUpdate()->first();
        if ($abierta) {
            throw ValidationException::withMessages(['estudiante_id' => "El estudiante salió a las {$abierta->hora} y no tiene regreso: regístralo en esa salida."]);
        }
    }

    /** Avisos de retiro anticipado que las familias enviaron por la libreta para esos días y aún no tienen salida. */
    private function avisos(string $desde, string $hasta, Collection $pases): array
    {
        $entradas = LibretaEntrada::where('tipo', 'retiro')
            ->whereDate('fecha_evento', '>=', $desde)->whereDate('fecha_evento', '<=', $hasta)
            ->with(['estudiante:id,run,nombres,apellido_paterno,apellido_materno', 'autor:id,name'])
            ->orderBy('fecha_evento')->orderBy('hora_evento')->get();
        $matriculas = Matricula::activas()->whereIn('estudiante_id', $entradas->pluck('estudiante_id'))
            ->with('curso:id,nivel,letra,anio')->get();
        $salidas = $pases->where('tipo', Inspectoria::SALIDA)->whereNull('anulado_en')
            ->map(fn (PaseInspectoria $p) => $p->estudiante_id.'|'.$p->fecha->format('Y-m-d'))->flip();

        return $entradas->map(function (LibretaEntrada $e) use ($matriculas, $salidas) {
            $fecha = $e->fecha_evento->format('Y-m-d');
            $curso = $matriculas->first(fn ($m) => $m->estudiante_id === $e->estudiante_id && $m->curso?->anio === $e->fecha_evento->year)?->curso;
            if (! $curso || ! $e->estudiante || $salidas->has("{$e->estudiante_id}|{$fecha}")) {
                return null;
            }

            return [
                'id' => $e->id,
                'fecha' => $fecha,
                'hora' => $e->hora_evento ? substr($e->hora_evento, 0, 5) : null,
                'estudiante_id' => $e->estudiante_id,
                'estudiante' => $e->estudiante->nombre_completo,
                'curso_id' => $curso->id,
                'curso' => $curso->nombre,
                'mensaje' => $e->mensaje,
                'autor' => $e->autor?->name,
            ];
        })->filter()->values()->all();
    }

    private function fila(PaseInspectoria $p, User $user): array
    {
        $vigente = ! $p->anulado_en;

        return [
            'id' => $p->id,
            'tipo' => $p->tipo,
            'fecha' => $p->fecha->format('Y-m-d'),
            'hora' => $p->hora,
            'hora_regreso' => $p->hora_regreso,
            'motivo' => $p->motivo,
            'motivo_label' => Inspectoria::motivo($p->tipo, $p->motivo),
            'justificado' => $p->justificado,
            'curso_id' => $p->curso_id,
            'curso' => $p->curso?->nombre,
            'colegio_id' => $p->colegio_id,
            'colegio' => $p->curso?->colegio?->nombre,
            'estudiante_id' => $p->estudiante_id,
            'estudiante' => $p->estudiante?->nombre_completo,
            'run' => $p->estudiante?->run,
            'retira_relacion' => $p->retira_relacion,
            'retira_relacion_label' => Inspectoria::RELACIONES[$p->retira_relacion] ?? null,
            'retira_nombre' => $p->retira_nombre,
            'retira_documento' => $user->tienePermiso(self::VER) ? $p->retira_documento : null,
            'observacion' => $p->observacion,
            'autorizado_por' => $p->autorizadoPor?->name,
            'anulado' => ! $vigente,
            'anulado_por' => $p->anuladoPor?->name,
            'motivo_anulacion' => $p->motivo_anulacion,
            'puede_editar' => $vigente && $user->tienePermiso(self::EDITAR),
            'puede_anular' => $vigente && $user->tienePermiso(self::ELIMINAR),
            'puede_regreso' => $vigente && $p->tipo === Inspectoria::SALIDA && ! $p->hora_regreso && $user->tienePermiso(self::CREAR),
        ];
    }
}

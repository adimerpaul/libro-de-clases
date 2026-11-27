<?php

namespace App\Http\Controllers;

use App\Models\Asignacion;
use App\Models\Colegio;
use App\Models\Curso;
use App\Models\EvaluacionNota;
use App\Models\Matricula;
use App\Models\Nota;
use App\Models\ObjetivoAprendizaje;
use App\Models\User;
use App\Support\ColegioActual;
use App\Support\EscalaNotas;
use App\Support\PeriodosEvaluacion;
use App\Support\PlanillaNotas;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Planilla de notas del libro (una por asignación = curso + asignatura).
 * - Docente (clases.dictar): ve y digita las notas de su carga.
 * - notas.ver: consulta todas · notas.crear: agrega evaluaciones en cualquier asignatura ·
 *   notas.editar: corrige notas y evaluaciones de cualquier asignatura · notas.eliminar: borra evaluaciones ajenas.
 * Toda nota queda auditada (owen-it/laravel-auditing).
 */
class NotasLibroController extends Controller
{
    /** Asignaciones del año que el usuario puede abrir. */
    public function asignaciones(Request $request)
    {
        $user = $request->user();
        $anio = (int) ($request->anio ?: now()->year);

        $asignaciones = Asignacion::with(['curso', 'asignatura:id,nombre,codigo,color', 'docente:id,name', 'colegio:id,nombre'])
            ->whereHas('curso', fn ($q) => $q->where('anio', $anio))
            ->when(! $user->tienePermiso('notas.ver'), fn ($q) => $q->where('docente_id', $user->id))
            ->withCount('evaluacionesNotas')
            ->get();
        $orden = Curso::ordenar($asignaciones->pluck('curso')->unique('id'))->pluck('id')->flip();

        return $asignaciones
            ->sortBy([
                fn ($a, $b) => $orden[$a->curso_id] <=> $orden[$b->curso_id],
                fn ($a, $b) => strcmp($a->asignatura->nombre, $b->asignatura->nombre),
            ])
            ->map(fn (Asignacion $a) => [
                'id' => $a->id,
                'curso' => ['id' => $a->curso->id, 'nombre' => $a->curso->nombre, 'nivel' => $a->curso->nivel],
                'asignatura' => $a->asignatura,
                'docente' => $a->docente?->name,
                'evaluaciones' => $a->evaluaciones_notas_count,
                'propia' => $a->docente_id === $user->id,
                // Sin colegio elegido (usuario global) se distingue de qué colegio es cada curso
                'colegio' => ColegioActual::id() ? null : $a->colegio?->nombre,
            ])->values();
    }

    public function show(Request $request, Asignacion $asignacion)
    {
        $this->puedeVer($request->user(), $asignacion);

        return $this->planilla($request->user(), $asignacion);
    }

    /** OA vigentes del nivel y asignatura de la planilla (para asociarlos a una evaluación). */
    public function oa(Request $request, Asignacion $asignacion)
    {
        $this->puedeVer($request->user(), $asignacion);

        return ObjetivoAprendizaje::vigentes()
            ->where('nivel', $asignacion->curso->nivel)->where('asignatura_id', $asignacion->asignatura_id)
            ->orderBy('codigo')->get(['id', 'codigo', 'unidad', 'texto']);
    }

    /** Guarda en lote las notas digitadas: [{evaluacion_id, estudiante_id, nota|null}] (null borra). */
    public function guardar(Request $request, Asignacion $asignacion)
    {
        $user = $request->user();
        $this->puede($user, $asignacion, 'editar');

        $datos = $request->validate([
            'notas' => ['required', 'array', 'max:3000'],
            'notas.*.evaluacion_id' => ['required', 'integer'],
            'notas.*.estudiante_id' => ['required', 'integer'],
            'notas.*.nota' => ['nullable', 'numeric', 'between:1,7', 'regex:/^\d(\.\d)?$/'],
        ], [
            'notas.*.nota.between' => 'Las notas van de 1,0 a 7,0.',
            'notas.*.nota.regex' => 'La nota lleva un solo decimal (p. ej. 6,5).',
        ]);

        $evaluaciones = EvaluacionNota::where('asignacion_id', $asignacion->id)->pluck('id')->flip();
        $activos = Matricula::where('curso_id', $asignacion->curso_id)->activas()->pluck('estudiante_id')->flip();
        foreach ($datos['notas'] as $n) {
            abort_unless($evaluaciones->has($n['evaluacion_id']), 422, 'Una de las evaluaciones no es de esta asignatura.');
            abort_unless($activos->has($n['estudiante_id']), 422, 'Solo se registran notas de estudiantes con matrícula activa en el curso.');
        }

        DB::transaction(function () use ($datos, $user) {
            foreach ($datos['notas'] as $n) {
                $actual = Nota::where('evaluacion_id', $n['evaluacion_id'])->where('estudiante_id', $n['estudiante_id'])->first();
                if ($n['nota'] === null || $n['nota'] === '') {
                    $actual?->delete();
                } elseif (! $actual) {
                    Nota::create(['evaluacion_id' => $n['evaluacion_id'], 'estudiante_id' => $n['estudiante_id'], 'nota' => $n['nota'], 'registrado_por_id' => $user->id]);
                } elseif ((float) $actual->nota !== (float) $n['nota']) {
                    $actual->update(['nota' => $n['nota'], 'registrado_por_id' => $user->id]);
                }
            }
        });

        return $this->planilla($user, $asignacion);
    }

    public function storeEvaluacion(Request $request, Asignacion $asignacion)
    {
        $user = $request->user();
        $this->puede($user, $asignacion, 'crear');
        EvaluacionNota::create($this->validarEvaluacion($request, $asignacion) + [
            'asignacion_id' => $asignacion->id,
            'docente_id' => $user->id,
        ]);

        return $this->planilla($user, $asignacion);
    }

    public function updateEvaluacion(Request $request, EvaluacionNota $evaluacion)
    {
        $user = $request->user();
        $asignacion = $evaluacion->asignacion;
        $this->puede($user, $asignacion, 'editar');
        $evaluacion->update($this->validarEvaluacion($request, $asignacion));

        return $this->planilla($user, $asignacion);
    }

    public function destroyEvaluacion(Request $request, EvaluacionNota $evaluacion)
    {
        $user = $request->user();
        $asignacion = $evaluacion->asignacion;
        $this->puede($user, $asignacion, 'eliminar');
        $evaluacion->delete();

        return $this->planilla($user, $asignacion);
    }

    // ── Reglas ────────────────────────────────────────────────

    private function propia(User $user, Asignacion $a): bool
    {
        return $a->docente_id === $user->id && $user->tienePermiso('clases.dictar');
    }

    private function puedeVer(User $user, Asignacion $a): void
    {
        abort_unless($this->propia($user, $a) || $user->tienePermiso('notas.ver'), 403, 'Esta asignatura no está en su carga docente.');
    }

    /** $accion: crear | editar | eliminar. La carga propia siempre; la ajena, con notas.<accion>. */
    private function puede(User $user, Asignacion $a, string $accion): void
    {
        abort_unless($this->propia($user, $a) || $user->tienePermiso("notas.{$accion}"), 403, 'No tiene permiso para modificar las notas de esta asignatura.');
    }

    private function validarEvaluacion(Request $request, Asignacion $asignacion): array
    {
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:150'],
            'fecha' => ['nullable', 'date'],
            // Período según el régimen del colegio (semestres o trimestres)
            'periodo' => ['required', Rule::in(array_keys(PeriodosEvaluacion::periodos(PeriodosEvaluacion::regimenDe(Colegio::find($asignacion->colegio_id)))))],
            'coeficiente' => ['nullable', 'integer', 'between:1,5'],
            'promedia' => ['nullable', 'boolean'],
            'objetivo_aprendizaje_id' => ['nullable', 'integer', 'exists:objetivos_aprendizaje,id,deleted_at,NULL'],
            'descripcion' => ['nullable', 'string', 'max:300'],
        ], [], ['nombre' => 'nombre de la evaluación', 'objetivo_aprendizaje_id' => 'OA', 'periodo' => 'período']);

        if (! empty($datos['objetivo_aprendizaje_id'])) {
            $oa = ObjetivoAprendizaje::find($datos['objetivo_aprendizaje_id']);
            abort_if($oa->asignatura_id !== $asignacion->asignatura_id || $oa->nivel !== $asignacion->curso->nivel, 422, 'El OA no corresponde a la asignatura y nivel del curso.');
        }
        $datos['coeficiente'] ??= 1;
        $datos['promedia'] ??= true;

        return $datos;
    }

    /** Planilla completa: columnas, nómina con notas y promedios (calculados aquí, no en el front). */
    private function planilla(User $user, Asignacion $asignacion): array
    {
        $asignacion->load(['curso', 'asignatura:id,nombre,codigo,color', 'docente:id,name']);
        $p = new PlanillaNotas($asignacion);
        $nomina = Matricula::with('estudiante')->where('curso_id', $asignacion->curso_id)->orderBy('numero_lista')->get();
        $activos = $nomina->where('estado', 'activa')->pluck('estudiante_id');

        $estudiantes = $nomina->map(fn (Matricula $m) => [
            'id' => $m->estudiante_id,
            'numero' => $m->numero_lista,
            'nombre' => $m->estudiante ? trim("{$m->estudiante->apellido_paterno} {$m->estudiante->apellido_materno}, {$m->estudiante->nombres}") : '—',
            'estado' => $m->estado,
            'notas' => (object) $p->notasDe($m->estudiante_id),
            'promedios' => $p->promedios($m->estudiante_id),
        ]);
        $finales = $estudiantes->where('estado', 'activa')->pluck('promedios.final');

        return [
            'asignacion' => [
                'id' => $asignacion->id,
                'curso' => ['id' => $asignacion->curso->id, 'nombre' => $asignacion->curso->nombre, 'nivel' => $asignacion->curso->nivel, 'anio' => $asignacion->curso->anio],
                'asignatura' => $asignacion->asignatura,
                'docente' => $asignacion->docente?->name,
            ],
            'puede' => [
                'crear' => $this->propia($user, $asignacion) || $user->tienePermiso('notas.crear'),
                'editar' => $this->propia($user, $asignacion) || $user->tienePermiso('notas.editar'),
                'eliminar' => $this->propia($user, $asignacion) || $user->tienePermiso('notas.eliminar'),
            ],
            'regimen' => $p->regimen,
            'periodos' => array_values($p->periodos()),
            'aprobacion' => EscalaNotas::NOTA_APROBACION,
            'columnas' => $p->columnas()->map(fn ($c) => $c + ['promedio' => $p->promedioColumna($c['clave'], $activos)])->values(),
            'estudiantes' => $estudiantes->values(),
            'resumen' => [
                'promedio_curso' => EscalaNotas::promedio($finales),
                'bajo_aprobacion' => $finales->filter(fn ($n) => $n !== null && $n < EscalaNotas::NOTA_APROBACION)->count(),
            ],
        ];
    }
}

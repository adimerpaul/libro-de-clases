<?php

namespace App\Http\Controllers;

use App\Models\Asignacion;
use App\Models\Asignatura;
use App\Models\Curso;
use App\Models\NivelMultigrado;
use App\Models\ObjetivoAprendizaje;
use App\Models\Planificacion;
use App\Models\PlanificacionMultigrado;
use App\Models\User;
use App\Support\ColegioActual;
use App\Support\Multigrado;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Aula Multigrado Rural. El docente (clases.dictar) planifica, edita y registra en el libro lo propio,
 * solo en cursos donde dicta la asignatura (multigrado.crear: cualquier curso del colegio).
 * multigrado.ver: todas las del colegio y la cobertura; multigrado.editar: revisión UTP;
 * multigrado.eliminar: borrar las de otros. Microcentro: planificaciones compartidas entre colegios.
 */
class MultigradoController extends Controller
{
    private const RELACIONES = [
        'docente:id,name', 'asignatura:id,nombre,codigo,color', 'revisor:id,name',
        'niveles.curso:id,nivel,letra,anio', 'niveles.objetivo:id,codigo,unidad,texto,indicadores,version_curricular',
    ];

    public function catalogos(Request $request)
    {
        $user = $request->user();
        $conOa = ObjetivoAprendizaje::vigentes()->whereIn('nivel', Multigrado::NIVELES)->distinct()->pluck('asignatura_id');
        $asignaturas = Asignatura::whereIn('id', $conOa)->orderBy('nombre')->get(['id', 'nombre', 'codigo', 'color']);

        return Multigrado::catalogos() + [
            'asignaturas' => $asignaturas,
            'anio' => (int) now()->year,
            'puede' => [
                'ver' => $user->tienePermiso('multigrado.ver'),
                'crear' => $user->tienePermiso('multigrado.crear') || $user->tienePermiso('clases.dictar'),
                'revisar' => $user->tienePermiso('multigrado.editar'),
                'eliminar' => $user->tienePermiso('multigrado.eliminar'),
            ],
        ];
    }

    /** Cursos de 1° a 6° Básico con los que el usuario puede armar un aula, con las asignaturas que dicta en cada uno. */
    public function cursos(Request $request)
    {
        $user = $request->user();
        $anio = (int) ($request->anio ?: now()->year);

        return Curso::ordenar($this->cursosDisponibles($user, $anio)->get())
            ->map(fn (Curso $c) => [
                'id' => $c->id, 'nivel' => $c->nivel, 'letra' => $c->letra, 'nombre' => $c->nombre,
                'color' => Multigrado::color($c->nivel),
                'asignaturas' => $c->asignaciones->where('docente_id', $user->id)->pluck('asignatura_id')->values(),
            ]);
    }

    /** OA oficiales vigentes de un nivel y asignatura. */
    public function oa(Request $request)
    {
        $request->validate([
            'nivel' => ['required', Rule::in(Multigrado::NIVELES)],
            'asignatura_id' => ['required', 'integer'],
        ]);

        return ObjetivoAprendizaje::vigentes()
            ->where('nivel', $request->nivel)->where('asignatura_id', $request->asignatura_id)
            ->orderBy('codigo')
            ->get(['id', 'codigo', 'unidad', 'texto', 'indicadores', 'version_curricular', 'priorizado']);
    }

    /** Actividad, evidencia, criterio y apoyo sugeridos por nivel + bloque de gestión simultánea por defecto. */
    public function sugerencias(Request $request)
    {
        $datos = $request->validate([
            'niveles' => ['required', 'array', 'min:1', 'max:6'],
            'niveles.*' => [Rule::in(Multigrado::NIVELES)],
            'asignatura_id' => ['nullable', 'integer'],
            'hora_inicio' => ['nullable', 'date_format:H:i'],
            'duracion_minutos' => ['nullable', 'integer', 'between:15,360'],
        ]);
        $niveles = collect($datos['niveles'])->unique()->sortBy(fn ($n) => Multigrado::numero($n))->values()->all();
        $asignatura = $request->asignatura_id ? Asignatura::find($request->asignatura_id)?->nombre : null;

        return [
            'niveles' => collect($niveles)->mapWithKeys(fn ($n, $i) => [$n => Multigrado::sugerencia($n, $asignatura, $i, count($niveles))]),
            'momentos' => Multigrado::momentosBase($niveles, $datos['hora_inicio'] ?? '08:30', $datos['duracion_minutos'] ?? 90),
        ];
    }

    public function index(Request $request)
    {
        $request->validate([
            'anio' => ['nullable', 'integer'],
            'estado' => ['nullable', Rule::in(array_keys(Multigrado::ESTADOS))],
            'docente_id' => ['nullable', 'integer'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);
        $user = $request->user();

        return PlanificacionMultigrado::with(self::RELACIONES)
            ->where('anio', (int) ($request->anio ?: now()->year))
            ->when(! $user->tienePermiso('multigrado.ver'), fn ($q) => $q->where('docente_id', $user->id))
            ->when($request->docente_id, fn ($q, $id) => $q->where('docente_id', $id))
            ->when($request->estado, fn ($q, $e) => $q->where('estado', $e))
            ->when($request->q, fn ($q, $t) => $q->where(fn ($w) => $w->where('tema', 'like', "%{$t}%")->orWhere('pregunta', 'like', "%{$t}%")))
            ->orderByDesc('fecha')->orderByDesc('id')
            ->get();
    }

    public function show(Request $request, PlanificacionMultigrado $planificacion)
    {
        $this->puedeVer($request->user(), $planificacion);

        return $planificacion->load(self::RELACIONES);
    }

    public function store(Request $request)
    {
        $user = $request->user();
        abort_unless($user->tienePermiso('multigrado.crear') || $user->tienePermiso('clases.dictar'), 403);
        [$datos, $niveles] = $this->validar($request, $user);

        $plan = DB::transaction(function () use ($datos, $niveles, $user) {
            $plan = PlanificacionMultigrado::create($datos + ['docente_id' => $user->id, 'estado' => 'borrador']);
            $this->sincronizarNiveles($plan, $niveles);

            return $plan;
        });

        return $plan->load(self::RELACIONES);
    }

    public function update(Request $request, PlanificacionMultigrado $planificacion)
    {
        $user = $request->user();
        $this->esPropia($user, $planificacion);
        $this->editable($planificacion);
        [$datos, $niveles] = $this->validar($request, $user);

        DB::transaction(function () use ($planificacion, $datos, $niveles) {
            // Un cambio en lo aprobado vuelve a revisión
            if ($planificacion->estado === 'aprobada') {
                $datos['estado'] = 'enviada';
            }
            $planificacion->update($datos);
            $this->sincronizarNiveles($planificacion, $niveles);
        });

        return $planificacion->refresh()->load(self::RELACIONES);
    }

    public function destroy(Request $request, PlanificacionMultigrado $planificacion)
    {
        $user = $request->user();
        abort_unless($planificacion->docente_id === $user->id || $user->tienePermiso('multigrado.eliminar'), 403, 'Esta planificación es de otro docente.');
        abort_if($planificacion->estado === 'publicada', 423, 'Ya está registrada en el libro de clases: no se elimina.');
        $planificacion->delete();

        return response()->json(['message' => 'Planificación eliminada']);
    }

    /** El docente la envía a UTP para revisión. */
    public function enviar(Request $request, PlanificacionMultigrado $planificacion)
    {
        $this->esPropia($request->user(), $planificacion);
        abort_unless(in_array($planificacion->estado, ['borrador', 'observada'], true), 422, 'Solo se envía un borrador o una planificación con observaciones.');
        $this->exigirOa($planificacion);
        $planificacion->update(['estado' => 'enviada']);

        return $planificacion->load(self::RELACIONES);
    }

    /** Revisión UTP: aprueba u observa. */
    public function revisar(Request $request, PlanificacionMultigrado $planificacion)
    {
        $datos = $request->validate([
            'estado' => ['required', Rule::in(['aprobada', 'observada'])],
            'observacion' => ['nullable', 'required_if:estado,observada', 'string', 'max:3000'],
        ], [], ['observacion' => 'observación']);
        abort_unless(in_array($planificacion->estado, ['enviada', 'aprobada', 'observada'], true), 422, 'La planificación no está enviada a revisión.');

        $planificacion->update([
            'estado' => $datos['estado'],
            'observacion_utp' => $datos['observacion'] ?? null,
            'revisado_por_id' => $request->user()->id,
            'revisado_en' => now(),
        ]);

        return $planificacion->load(self::RELACIONES);
    }

    /**
     * Registra la clase una sola vez y la distribuye al leccionario de cada curso: una clase
     * (planificaciones) por curso, en la asignación del docente, con el OA de ese curso.
     */
    public function publicar(Request $request, PlanificacionMultigrado $planificacion)
    {
        $user = $request->user();
        $this->esPropia($user, $planificacion);
        $this->editable($planificacion);
        $this->exigirOa($planificacion);

        $niveles = $planificacion->niveles()->with('curso')->get();
        $asignaciones = Asignacion::whereIn('curso_id', $niveles->pluck('curso_id'))
            ->where('asignatura_id', $planificacion->asignatura_id)
            ->where('docente_id', $planificacion->docente_id)
            ->get()->keyBy('curso_id');
        $sinCarga = $niveles->reject(fn ($n) => $asignaciones->has($n->curso_id))->map(fn ($n) => $n->curso?->nombre);
        abort_if($sinCarga->isNotEmpty(), 422, 'No tiene la asignatura asignada en: '.$sinCarga->implode(', ').'. Pida a UTP la asignación docente.');

        DB::transaction(function () use ($planificacion, $niveles, $asignaciones, $user) {
            $recursos = collect($planificacion->recursos ?? [])->map(fn ($k) => Multigrado::RECURSOS[$k][1] ?? null)->filter()->implode(', ');
            foreach ($niveles as $n) {
                $leccion = Planificacion::create([
                    'docente_id' => $planificacion->docente_id,
                    'asignacion_id' => $asignaciones[$n->curso_id]->id,
                    'objetivo_aprendizaje_id' => $n->objetivo_aprendizaje_id,
                    'fecha' => $planificacion->fecha,
                    'hora_inicio' => $planificacion->hora_inicio,
                    'duracion_minutos' => $planificacion->duracion_minutos,
                    'titulo' => Str::limit("Multigrado · {$planificacion->tema}", 197),
                    'inicio' => $planificacion->inicio,
                    'desarrollo' => trim(($planificacion->desarrollo ? $planificacion->desarrollo."\n\n" : '')."Actividad {$n->nivel}: {$n->actividad}"),
                    'cierre' => $planificacion->cierre,
                    'evidencia' => $n->evidencia ? Str::limit($n->evidencia, 197) : null,
                    'recursos' => $recursos ?: null,
                    'adecuaciones' => $n->apoyo ? (Multigrado::APOYOS[$n->apoyo] ?? null) : null,
                    'estado' => 'realizada',
                ]);
                $n->update(['leccion_id' => $leccion->id]);
            }
            $planificacion->update(['estado' => 'publicada', 'publicada_por_id' => $user->id, 'publicada_en' => now()]);
        });

        return $planificacion->load(self::RELACIONES);
    }

    /** Comparte (o deja de compartir) la planificación en la Comunidad Microcentro. */
    public function compartir(Request $request, PlanificacionMultigrado $planificacion)
    {
        $this->esPropia($request->user(), $planificacion);
        $datos = $request->validate(['compartir' => ['required', 'boolean']]);
        if ($datos['compartir']) {
            $this->exigirOa($planificacion);
        }
        $planificacion->update(['en_microcentro' => $datos['compartir']]);

        return $planificacion->load(self::RELACIONES);
    }

    /** Planificaciones compartidas por los docentes rurales de todos los colegios (solo lectura). */
    public function microcentro(Request $request)
    {
        $sinColegio = fn ($q) => $q->withoutGlobalScope('colegio');

        return PlanificacionMultigrado::deTodosLosColegios()
            ->where('en_microcentro', true)
            ->when($request->q, fn ($q, $t) => $q->where('tema', 'like', "%{$t}%"))
            ->with([
                'colegio' => $sinColegio, 'docente' => $sinColegio, 'asignatura' => $sinColegio,
                'niveles' => $sinColegio,
            ])
            ->withCount(['copias' => $sinColegio])
            ->orderByDesc('updated_at')
            ->limit(60)
            ->get()
            ->map(fn (PlanificacionMultigrado $p) => [
                'id' => $p->id,
                'tema' => $p->tema,
                'pregunta' => $p->pregunta,
                'contexto' => $p->contexto,
                'colegio' => $p->colegio?->nombre,
                'docente' => $p->docente?->name,
                'asignatura' => $p->asignatura?->nombre,
                'metodologias' => $p->metodologias ?? [],
                'niveles' => $p->niveles->map(fn ($n) => ['nivel' => $n->nivel, 'oa_codigo' => $n->oa_codigo, 'color' => Multigrado::color($n->nivel)])->values(),
                'copias' => $p->copias_count,
                'propia' => $p->docente_id === $request->user()->id,
                'actualizada' => $p->updated_at?->toDateString(),
            ]);
    }

    /** Duplica una planificación del Microcentro como borrador propio, con los cursos del mismo nivel. */
    public function duplicar(Request $request, int $id)
    {
        $user = $request->user();
        abort_unless($user->tienePermiso('multigrado.crear') || $user->tienePermiso('clases.dictar'), 403);
        $origen = PlanificacionMultigrado::deTodosLosColegios()->findOrFail($id);
        abort_unless($origen->en_microcentro || $origen->colegio_id === ColegioActual::id(), 404);
        $niveles = NivelMultigrado::withoutGlobalScope('colegio')->where('planificacion_id', $origen->id)->orderBy('orden')->get();

        abort_unless(Asignatura::whereKey($origen->asignatura_id)->exists(), 422, 'La asignatura de esa planificación no existe en su colegio.');

        $anio = (int) now()->year;
        $cursos = $this->cursosDisponibles($user, $anio)->get();
        $filas = [];
        foreach ($niveles as $n) {
            $curso = $cursos->first(fn ($c) => $c->nivel === $n->nivel && $this->dictaEn($user, $c, $origen->asignatura_id));
            if ($curso) {
                $filas[] = ['curso_id' => $curso->id] + $n->only(['objetivo_aprendizaje_id', 'actividad', 'evidencia', 'apoyo', 'criterio']);
            }
        }
        abort_if(count($filas) < 2, 422, 'Necesita al menos dos cursos de esos niveles en su carga de '.Asignatura::find($origen->asignatura_id)->nombre.' para adaptarla.');

        $plan = DB::transaction(function () use ($origen, $filas, $user, $anio) {
            $plan = PlanificacionMultigrado::create([
                ...$origen->only(['asignatura_id', 'duracion_minutos', 'tema', 'pregunta', 'contexto', 'inicio', 'desarrollo', 'cierre', 'momentos', 'metodologias', 'recursos', 'producto']),
                'hora_inicio' => $origen->hora_inicio,
                'docente_id' => $user->id,
                'anio' => $anio,
                'fecha' => now()->toDateString(),
                'estado' => 'borrador',
                'origen_id' => $origen->id,
            ]);
            $this->sincronizarNiveles($plan, $this->conCursos($filas));

            return $plan;
        });

        return $plan->load(self::RELACIONES);
    }

    /** Matriz UTP de cobertura por curso (OA del nivel, planificados, trabajados, evaluados). */
    public function cobertura(Request $request)
    {
        $request->validate(['anio' => ['nullable', 'integer'], 'asignatura_id' => ['nullable', 'integer']]);
        $user = $request->user();
        $anio = (int) ($request->anio ?: now()->year);
        $cursos = Curso::where('anio', $anio)->whereIn('nivel', Multigrado::NIVELES)
            ->visiblesPara($user, 'multigrado.ver')->get();

        return Multigrado::cobertura($cursos, $request->asignatura_id ? (int) $request->asignatura_id : null, $anio);
    }

    // ── Reglas ────────────────────────────────────────────────

    private function cursosDisponibles(User $user, int $anio)
    {
        return Curso::with('asignaciones:id,curso_id,asignatura_id,docente_id')
            ->where('anio', $anio)->whereIn('nivel', Multigrado::NIVELES)
            ->visiblesPara($user, 'multigrado.crear');
    }

    private function dictaEn(User $user, Curso $curso, int $asignaturaId): bool
    {
        return $user->tienePermiso('multigrado.crear')
            || $curso->asignaciones->contains(fn ($a) => $a->docente_id === $user->id && $a->asignatura_id === $asignaturaId);
    }

    private function puedeVer(User $user, PlanificacionMultigrado $p): void
    {
        abort_unless($p->docente_id === $user->id || $user->tienePermiso('multigrado.ver'), 403, 'Esta planificación es de otro docente.');
    }

    private function esPropia(User $user, PlanificacionMultigrado $p): void
    {
        abort_unless($p->docente_id === $user->id, 403, 'Esta planificación es de otro docente.');
    }

    private function editable(PlanificacionMultigrado $p): void
    {
        abort_if($p->estado === 'publicada', 423, 'Ya está registrada en el libro de clases: no se modifica.');
    }

    private function exigirOa(PlanificacionMultigrado $p): void
    {
        $sinOa = $p->niveles()->whereNull('objetivo_aprendizaje_id')->pluck('nivel');
        abort_if($sinOa->isNotEmpty(), 422, 'Falta elegir el OA de: '.$sinOa->implode(', ').'.');
    }

    /** @return array{0: array, 1: array} datos de la planificación y filas por curso (con su Curso) */
    private function validar(Request $request, User $user): array
    {
        $datos = $request->validate([
            'asignatura_id' => ['required', 'integer', ColegioActual::existe('asignaturas', true)],
            'fecha' => ['required', 'date'],
            'hora_inicio' => ['nullable', 'date_format:H:i'],
            'duracion_minutos' => ['nullable', 'integer', 'between:15,360'],
            'tema' => ['required', 'string', 'max:200'],
            'pregunta' => ['nullable', 'string', 'max:500'],
            'contexto' => ['nullable', 'string', 'max:100'],
            'inicio' => ['nullable', 'string', 'max:5000'],
            'desarrollo' => ['nullable', 'string', 'max:5000'],
            'cierre' => ['nullable', 'string', 'max:5000'],
            'momentos' => ['nullable', 'array', 'max:12'],
            'momentos.*.inicio' => ['nullable', 'date_format:H:i'],
            'momentos.*.fin' => ['nullable', 'date_format:H:i'],
            'momentos.*.grupo' => ['required', 'string', 'max:100'],
            'momentos.*.actividad' => ['nullable', 'string', 'max:500'],
            'momentos.*.resto' => ['nullable', 'string', 'max:300'],
            'metodologias' => ['nullable', 'array'],
            'metodologias.*' => [Rule::in(array_keys(Multigrado::METODOLOGIAS))],
            'recursos' => ['nullable', 'array'],
            'recursos.*' => [Rule::in(array_keys(Multigrado::RECURSOS))],
            'producto' => ['nullable', 'string', 'max:200'],
            'cursos' => ['required', 'array', 'min:2', 'max:6'],
            'cursos.*.curso_id' => ['required', 'integer', 'distinct', ColegioActual::existe('cursos')],
            'cursos.*.objetivo_aprendizaje_id' => ['nullable', 'integer', 'exists:objetivos_aprendizaje,id,deleted_at,NULL'],
            'cursos.*.actividad' => ['nullable', 'string', 'max:2000'],
            'cursos.*.evidencia' => ['nullable', 'string', 'max:300'],
            'cursos.*.apoyo' => ['nullable', Rule::in(array_keys(Multigrado::APOYOS))],
            'cursos.*.criterio' => ['nullable', 'string', 'max:1000'],
        ], [
            'cursos.min' => 'Un aula multigrado combina al menos dos cursos.',
        ], [
            'asignatura_id' => 'asignatura', 'tema' => 'tema articulador', 'pregunta' => 'pregunta articuladora',
            'duracion_minutos' => 'duración', 'momentos.*.grupo' => 'grupo del momento', 'cursos.*.curso_id' => 'curso',
        ]);

        $filas = $this->conCursos($datos['cursos']);
        $cursos = collect($filas)->pluck('curso');

        abort_if($cursos->contains(fn ($c) => ! in_array($c->nivel, Multigrado::NIVELES, true)), 422, 'El aula multigrado combina cursos de 1° a 6° Básico.');
        abort_if($cursos->pluck('nivel')->duplicates()->isNotEmpty(), 422, 'Cada nivel va una sola vez en el aula combinada.');
        abort_if($cursos->pluck('anio')->unique()->count() > 1, 422, 'Los cursos deben ser del mismo año escolar.');

        $sinCarga = $cursos->reject(fn ($c) => $this->dictaEn($user, $c, (int) $datos['asignatura_id']));
        abort_if($sinCarga->isNotEmpty(), 403, 'No dicta esa asignatura en: '.$sinCarga->pluck('nombre')->implode(', ').'.');

        foreach ($filas as $f) {
            if (! empty($f['objetivo_aprendizaje_id'])) {
                $oa = ObjetivoAprendizaje::find($f['objetivo_aprendizaje_id']);
                abort_if($oa->asignatura_id !== (int) $datos['asignatura_id'] || $oa->nivel !== $f['curso']->nivel, 422,
                    "El OA {$oa->codigo} no corresponde a la asignatura y nivel de {$f['curso']->nombre}.");
            }
        }

        $plan = collect($datos)->except('cursos')->all();
        $plan['anio'] = (int) $cursos->first()->anio;
        $plan['duracion_minutos'] ??= 90;
        $plan['metodologias'] = array_values(array_unique($plan['metodologias'] ?? []));
        $plan['recursos'] = array_values(array_unique($plan['recursos'] ?? []));

        return [$plan, $filas];
    }

    /** Agrega a cada fila su Curso, ordenadas por nivel. */
    private function conCursos(array $filas): array
    {
        $cursos = Curso::with('asignaciones:id,curso_id,asignatura_id,docente_id')
            ->whereIn('id', array_column($filas, 'curso_id'))->get()->keyBy('id');

        return collect($filas)
            ->map(fn ($f) => $f + ['curso' => $cursos[$f['curso_id']]])
            ->sortBy(fn ($f) => Multigrado::numero($f['curso']->nivel))
            ->values()->all();
    }

    /** Crea, actualiza o quita los cursos del aula; el OA se guarda con snapshot del catálogo oficial. */
    private function sincronizarNiveles(PlanificacionMultigrado $plan, array $filas): void
    {
        $actuales = $plan->niveles()->get()->keyBy('curso_id');
        $oas = ObjetivoAprendizaje::whereIn('id', array_filter(array_column($filas, 'objetivo_aprendizaje_id')))->get()->keyBy('id');

        foreach ($filas as $i => $f) {
            $oa = $oas[$f['objetivo_aprendizaje_id'] ?? 0] ?? null;
            $datos = [
                'nivel' => $f['curso']->nivel,
                'orden' => $i,
                'objetivo_aprendizaje_id' => $oa?->id,
                'oa_codigo' => $oa?->codigo,
                'oa_texto' => $oa?->texto,
                'oa_version' => $oa?->version_curricular,
                'actividad' => $f['actividad'] ?? null,
                'evidencia' => $f['evidencia'] ?? null,
                'apoyo' => $f['apoyo'] ?? null,
                'criterio' => $f['criterio'] ?? null,
            ];
            $actual = $actuales->pull($f['curso_id']);
            // El snapshot del OA se conserva si el OA no cambió
            if ($actual && $actual->objetivo_aprendizaje_id === $oa?->id && $actual->oa_texto) {
                unset($datos['oa_codigo'], $datos['oa_texto'], $datos['oa_version']);
            }
            $actual ? $actual->update($datos) : $plan->niveles()->create($datos + ['curso_id' => $f['curso_id']]);
        }

        $actuales->each->delete();
    }
}

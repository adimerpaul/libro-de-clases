<?php

namespace App\Http\Controllers;

use App\Models\Asignacion;
use App\Models\AulaEntrega;
use App\Models\AulaSesion;
use App\Models\Curso;
use App\Models\Estudiante;
use App\Models\Matricula;
use App\Models\User;
use App\Support\Permisos;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Aula virtual por curso: sesiones virtuales (enlace a la videoclase) o presenciales, con
 * instrucciones, material y una actividad de entrega escrita. No altera asistencia ni leccionario.
 * - Gestionan (borradores, publicar, entregas): el docente en sus cursos (clases.dictar) y
 *   aula.editar en cualquiera; con aula.crear, también el autor lo suyo.
 * - aula.ver (UTP, Dirección, PIE): solo las sesiones publicadas, sin las entregas.
 * - aula.entregar (rol Estudiante): las publicadas de los cursos donde tiene matrícula activa y
 *   solo su propia entrega. El acceso se comprueba en cada llamada.
 */
class AulaVirtualController extends Controller
{
    private const VER = 'aula.ver';

    private const CREAR = 'aula.crear';

    private const EDITAR = 'aula.editar';

    private const ELIMINAR = 'aula.eliminar';

    /** Cursos que ve el usuario, con lo que puede hacer en cada uno. */
    public function cursos(Request $request)
    {
        $user = $request->user();
        $anio = (int) ($request->anio ?: now()->year);
        $delAnio = fn () => Curso::where('anio', $anio);

        $gestiona = $this->docenteO($user, self::EDITAR) ? $delAnio()->visiblesPara($user, self::EDITAR)->pluck('id') : collect();
        $crea = $this->docenteO($user, self::CREAR) ? $delAnio()->visiblesPara($user, self::CREAR)->pluck('id') : collect();
        $consulta = $user->tienePermiso(self::VER) ? $delAnio()->pluck('id') : collect();
        $estudia = $this->cursosDelEstudiante($user);

        $cursos = $delAnio()->whereIn('id', $gestiona->concat($crea)->concat($consulta)->concat($estudia)->unique())
            ->with(['colegio:id,nombre', 'asignaciones.asignatura:id,nombre'])->get();

        return [
            'anio' => $anio,
            'cursos' => Curso::ordenar($cursos)->map(fn (Curso $c) => [
                'id' => $c->id,
                'nombre' => $c->nombre,
                'colegio' => $c->colegio?->nombre,
                'crea' => $crea->contains($c->id),
                'gestiona' => $gestiona->contains($c->id),
                'estudia' => $estudia->contains($c->id),
                'asignaturas' => $c->asignaciones->pluck('asignatura')->filter()->unique('id')->sortBy('nombre')
                    ->map(fn ($a) => ['id' => $a->id, 'nombre' => $a->nombre])->values(),
            ])->values(),
        ];
    }

    public function index(Request $request, Curso $curso)
    {
        $user = $request->user();
        $this->autorizarVer($user, $curso);
        $gestiona = $this->gestionaCurso($user, $curso);
        $estudianteId = $this->estudianteEn($user, $curso)?->id;

        return $curso->aulaSesiones()
            ->when(! $gestiona, fn ($q) => $q->where(fn ($q) => $q->whereNotNull('publicada_en')
                ->when($user->tienePermiso(self::CREAR), fn ($q) => $q->orWhere('autor_id', $user->id))))
            ->with('asignatura:id,nombre')
            ->when($gestiona, fn ($q) => $q->withCount(['entregas', 'entregas as por_revisar_count' => fn ($e) => $e->whereNull('revisada_en')]))
            ->when($estudianteId, fn ($q, $id) => $q->with(['entregas' => fn ($e) => $e->where('estudiante_id', $id)]))
            ->orderByDesc('fecha')->orderByDesc('id')
            ->simplePaginate(20)
            ->through(fn (AulaSesion $s) => [
                'id' => $s->id,
                'titulo' => $s->titulo,
                'modalidad' => $s->modalidad,
                'fecha' => $s->fecha->format('Y-m-d'),
                'hora_inicio' => $s->hora_inicio,
                'asignatura' => $s->asignatura?->nombre,
                'publicada' => $s->publicada_en !== null,
                'con_actividad' => (bool) $s->actividad,
                'entregas' => $gestiona ? $s->entregas_count : null,
                'por_revisar' => $gestiona ? $s->por_revisar_count : null,
                'mi_entrega' => $estudianteId ? match (true) {
                    $s->entregas->isEmpty() => null,
                    $s->entregas->first()->revisada_en !== null => 'revisada',
                    default => 'enviada',
                } : null,
            ]);
    }

    public function store(Request $request, Curso $curso)
    {
        $user = $request->user();
        abort_unless($this->docenteO($user, self::CREAR) && $this->visible($user, $curso, self::CREAR), 403,
            'Solo puedes crear sesiones en los cursos donde haces clases o eres profesor(a) jefe.');

        $sesion = $curso->aulaSesiones()->create($this->validar($request, $curso) + ['autor_id' => $user->id]);

        return response()->json(['id' => $sesion->id], 201);
    }

    public function show(Request $request, AulaSesion $sesion)
    {
        $user = $request->user();
        $curso = $this->cursoDe($sesion);
        $this->autorizarVer($user, $curso);
        $gestiona = $this->gestiona($user, $sesion, $curso);
        abort_unless($sesion->publicada_en || $gestiona, 404);

        $estudiante = $this->estudianteEn($user, $curso);
        $miEntrega = $estudiante ? $sesion->entregas()->with('revisor:id,name')->where('estudiante_id', $estudiante->id)->first() : null;
        $sesion->load(['asignatura:id,nombre', 'autor:id,name']);

        return [
            'sesion' => [
                'id' => $sesion->id,
                'curso_id' => $sesion->curso_id,
                'curso' => $curso->nombre,
                'asignatura_id' => $sesion->asignatura_id,
                'asignatura' => $sesion->asignatura?->nombre,
                'docente' => $sesion->autor?->name,
                'titulo' => $sesion->titulo,
                'modalidad' => $sesion->modalidad,
                'fecha' => $sesion->fecha->format('Y-m-d'),
                'hora_inicio' => $sesion->hora_inicio,
                'instrucciones' => $sesion->instrucciones,
                'enlace_reunion' => $sesion->enlace_reunion,
                'enlace_material' => $sesion->enlace_material,
                'actividad' => $sesion->actividad,
                'publicada' => $sesion->publicada_en !== null,
            ],
            'puede' => [
                'gestionar' => $gestiona,
                'eliminar' => $this->puedeEliminar($user, $sesion, $gestiona),
                'entregar' => $estudiante && $sesion->publicada_en && $sesion->actividad && ! $miEntrega,
            ],
            'mi_entrega' => $miEntrega ? $this->fila($miEntrega) : null,
            'entregas' => $gestiona ? $sesion->entregas()->with(['estudiante', 'revisor:id,name'])->orderBy('id')
                ->simplePaginate(25)->through(fn (AulaEntrega $e) => $this->fila($e) + ['estudiante' => $e->estudiante?->nombre_completo]) : null,
            'sin_entrega' => $gestiona && $sesion->publicada_en && $sesion->actividad ? $curso->matriculas()->activas()
                ->whereNotIn('estudiante_id', $sesion->entregas()->select('estudiante_id'))
                ->with('estudiante')->orderBy('numero_lista')->get()
                ->map(fn (Matricula $m) => $m->estudiante?->nombre_completo)->filter()->values() : [],
        ];
    }

    public function update(Request $request, AulaSesion $sesion)
    {
        $curso = $this->cursoDe($sesion);
        $this->autorizarGestion($request->user(), $sesion, $curso);
        $datos = $this->validar($request, $curso);

        DB::transaction(function () use ($sesion, $datos) {
            $actual = AulaSesion::lockForUpdate()->findOrFail($sesion->id);
            abort_if($actual->publicada_en !== null, 409, 'La sesión ya está publicada y no se puede modificar.');
            $actual->update($datos);
        }, 3);

        return ['id' => $sesion->id];
    }

    /** Publicación manual e idempotente. */
    public function publicar(Request $request, AulaSesion $sesion)
    {
        $this->autorizarGestion($request->user(), $sesion, $this->cursoDe($sesion));

        DB::transaction(function () use ($sesion) {
            $actual = AulaSesion::lockForUpdate()->findOrFail($sesion->id);
            if ($actual->publicada_en === null) {
                $actual->update(['publicada_en' => now()]);
            }
        }, 3);

        return ['publicada' => true];
    }

    /** El borrador lo borra quien lo gestiona; una publicada (con sus entregas), solo aula.eliminar. */
    public function destroy(Request $request, AulaSesion $sesion)
    {
        $user = $request->user();
        $gestiona = $this->gestiona($user, $sesion, $this->cursoDe($sesion));

        DB::transaction(function () use ($user, $sesion, $gestiona) {
            $actual = AulaSesion::lockForUpdate()->findOrFail($sesion->id);
            abort_unless($this->puedeEliminar($user, $actual, $gestiona), 403, 'No puedes eliminar esta sesión.');
            $actual->delete();
        }, 3);

        return ['message' => 'Sesión eliminada'];
    }

    /** Una entrega por estudiante: reenviar lo mismo se acepta; otro contenido es conflicto (409). */
    public function entregar(Request $request, AulaSesion $sesion)
    {
        $estudiante = $this->estudianteEn($request->user(), $this->cursoDe($sesion));
        abort_unless($estudiante, 403, 'Solo los estudiantes matriculados en el curso pueden entregar.');
        $datos = $request->validate(['respuesta' => ['required', 'string', 'max:6000']]);

        DB::transaction(function () use ($sesion, $estudiante, $datos) {
            // El bloqueo de la sesión serializa las entregas simultáneas del mismo estudiante
            $actual = AulaSesion::whereNotNull('publicada_en')->lockForUpdate()->findOrFail($sesion->id);
            abort_unless($actual->actividad, 422, 'La sesión no tiene actividad.');
            $previa = $actual->entregas()->where('estudiante_id', $estudiante->id)->first();
            if ($previa) {
                abort_if($previa->respuesta !== $datos['respuesta'], 409, 'Ya existe una entrega para esta actividad.');

                return;
            }
            $actual->entregas()->create($datos + ['estudiante_id' => $estudiante->id]);
        }, 3);

        return ['guardada' => true];
    }

    public function retroalimentar(Request $request, AulaEntrega $entrega)
    {
        $sesion = AulaSesion::findOrFail($entrega->sesion_id);
        $this->autorizarGestion($request->user(), $sesion, $this->cursoDe($sesion));
        $datos = $request->validate(['retroalimentacion' => ['required', 'string', 'max:4000']], [], ['retroalimentacion' => 'retroalimentación']);

        $entrega->update($datos + ['revisor_id' => $request->user()->id, 'revisada_en' => now()]);

        return ['guardada' => true];
    }

    // ── Reglas ──

    private function validar(Request $request, Curso $curso): array
    {
        $datos = $request->validate([
            'titulo' => ['required', 'string', 'max:150'],
            'asignatura_id' => ['nullable', 'integer'],
            'modalidad' => ['required', Rule::in(AulaSesion::MODALIDADES)],
            'fecha' => ['required', 'date_format:Y-m-d'],
            'hora_inicio' => ['nullable', 'required_if:modalidad,virtual', 'date_format:H:i'],
            'instrucciones' => ['required', 'string', 'max:6000'],
            'enlace_reunion' => ['nullable', 'required_if:modalidad,virtual', 'url:https', 'max:2048'],
            'enlace_material' => ['nullable', 'url:https', 'max:2048'],
            'actividad' => ['nullable', 'string', 'max:4000'],
        ], [
            'hora_inicio.required_if' => 'Indica la hora de la clase virtual.',
            'enlace_reunion.required_if' => 'Pega el enlace de la videoclase.',
            'enlace_reunion.url' => 'El enlace de la videoclase debe comenzar con https://',
            'enlace_material.url' => 'El enlace del material debe comenzar con https://',
        ], ['titulo' => 'título', 'hora_inicio' => 'hora']);

        // Un campo omitido se vacía: la edición reemplaza el borrador completo
        $datos += array_fill_keys(['asignatura_id', 'hora_inicio', 'enlace_reunion', 'enlace_material', 'actividad'], null);
        if ($datos['modalidad'] === 'presencial') {
            $datos['enlace_reunion'] = null;
        }
        if ((int) substr($datos['fecha'], 0, 4) !== (int) $curso->anio) {
            throw ValidationException::withMessages(['fecha' => "La fecha debe ser del año escolar del curso ({$curso->anio})."]);
        }
        if ($datos['asignatura_id'] && ! Asignacion::where('curso_id', $curso->id)->where('asignatura_id', $datos['asignatura_id'])->exists()) {
            throw ValidationException::withMessages(['asignatura_id' => 'La asignatura no se dicta en el curso.']);
        }

        return $datos;
    }

    private function cursoDe(AulaSesion $sesion): Curso
    {
        return Curso::findOrFail($sesion->curso_id);
    }

    private function docenteO(User $user, string $permiso): bool
    {
        return $user->tienePermiso(Permisos::DICTAR_CLASES) || $user->tienePermiso($permiso);
    }

    private function visible(User $user, Curso $curso, string $permiso): bool
    {
        return Curso::visiblesPara($user, $permiso)->whereKey($curso->id)->exists();
    }

    private function gestionaCurso(User $user, Curso $curso): bool
    {
        return $this->docenteO($user, self::EDITAR) && $this->visible($user, $curso, self::EDITAR);
    }

    private function gestiona(User $user, AulaSesion $sesion, Curso $curso): bool
    {
        return $this->gestionaCurso($user, $curso)
            || ($sesion->autor_id === $user->id && $user->tienePermiso(self::CREAR));
    }

    private function puedeEliminar(User $user, AulaSesion $sesion, bool $gestiona): bool
    {
        return $user->tienePermiso(self::ELIMINAR) || ($gestiona && $sesion->publicada_en === null);
    }

    private function autorizarVer(User $user, Curso $curso): void
    {
        abort_unless($user->tienePermiso(self::VER) || $user->tienePermiso(self::CREAR)
            || $this->gestionaCurso($user, $curso) || $this->estudianteEn($user, $curso), 403, 'No tienes acceso al aula de este curso.');
    }

    private function autorizarGestion(User $user, AulaSesion $sesion, Curso $curso): void
    {
        abort_unless($this->gestiona($user, $sesion, $curso), 403, 'No puedes gestionar las sesiones de este curso.');
    }

    /** Id de los cursos donde el dueño de la cuenta tiene matrícula activa. */
    private function cursosDelEstudiante(User $user): Collection
    {
        return $user->tienePermiso(Permisos::ENTREGAR_AULA)
            ? Matricula::activas()->whereHas('estudiante', fn ($q) => $q->where('user_id', $user->id))->pluck('curso_id')
            : collect();
    }

    /** Ficha del usuario si es estudiante con matrícula activa en el curso. */
    private function estudianteEn(User $user, Curso $curso): ?Estudiante
    {
        return $user->tienePermiso(Permisos::ENTREGAR_AULA)
            ? Estudiante::where('user_id', $user->id)->whereHas('matriculas', fn ($q) => $q->activas()->where('curso_id', $curso->id))->first()
            : null;
    }

    private function fila(AulaEntrega $e): array
    {
        return [
            'id' => $e->id,
            'respuesta' => $e->respuesta,
            'enviada_en' => $e->created_at?->toIso8601String(),
            'retroalimentacion' => $e->retroalimentacion,
            'revisor' => $e->revisor?->name,
            'revisada_en' => $e->revisada_en?->toIso8601String(),
        ];
    }
}

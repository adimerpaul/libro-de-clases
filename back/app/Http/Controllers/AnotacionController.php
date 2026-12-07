<?php

namespace App\Http\Controllers;

use App\Models\Anotacion;
use App\Models\Asignacion;
use App\Models\Curso;
use App\Models\Matricula;
use App\Models\User;
use App\Support\Anotaciones;
use App\Support\Permisos;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Anotaciones positivas y negativas del libro de clases (hoja de vida del estudiante).
 * - anotaciones.ver: todas las del colegio; sin él, el docente ve las de sus cursos (jefatura o carga).
 * - anotaciones.crear: anota en cualquier curso; el docente (clases.dictar), solo en sus cursos.
 * - Quien escribió la anotación la corrige o la borra; con anotaciones.editar / .eliminar, cualquiera.
 * Todo queda auditado (owen-it/laravel-auditing).
 */
class AnotacionController extends Controller
{
    private const VER = 'anotaciones.ver';

    private const CREAR = 'anotaciones.crear';

    public function catalogos(Request $request)
    {
        $user = $request->user();
        $anio = (int) ($request->anio ?: now()->year);

        return Anotaciones::catalogos() + [
            'anio' => $anio,
            'cursos' => Curso::ordenar(Curso::where('anio', $anio)->visiblesPara($user, self::VER)->with('colegio:id,nombre,rbd')->get(['id', 'nivel', 'letra', 'anio', 'colegio_id']))
                ->map(fn (Curso $c) => ['id' => $c->id, 'nombre' => $c->nombre, 'colegio_id' => $c->colegio_id, 'colegio' => $c->colegio?->nombre, 'rbd' => $c->colegio?->rbd])->values(),
            'cursos_anotar' => $this->puedeAnotar($user)
                ? Curso::where('anio', $anio)->visiblesPara($user, self::CREAR)->pluck('id')
                : [],
        ];
    }

    /** Nómina activa y asignaturas del curso, para el formulario. */
    public function nomina(Request $request, Curso $curso)
    {
        $this->cursoAnotable($request->user(), $curso);

        return [
            'estudiantes' => $curso->matriculas()->activas()->with('estudiante:id,run,nombres,apellido_paterno,apellido_materno')
                ->orderBy('numero_lista')->get()
                ->map(fn (Matricula $m) => ['id' => $m->estudiante_id, 'numero_lista' => $m->numero_lista, 'nombre' => $m->estudiante?->nombre_completo])
                ->filter(fn ($e) => $e['nombre'])->values(),
            'asignaturas' => $curso->asignaciones()->with('asignatura:id,nombre')->get()
                ->pluck('asignatura')->filter()->unique('id')->sortBy('nombre')
                ->map(fn ($a) => ['id' => $a->id, 'nombre' => $a->nombre])->values(),
        ];
    }

    public function index(Request $request)
    {
        $user = $request->user();
        $anio = (int) ($request->anio ?: now()->year);
        $cursos = Curso::where('anio', $anio)->visiblesPara($user, self::VER)->pluck('id');

        $anotaciones = Anotacion::whereIn('curso_id', $cursos)
            ->when($request->curso_id, fn ($q, $id) => $q->where('curso_id', $id))
            ->when(in_array($request->tipo, array_keys(Anotaciones::TIPOS), true), fn ($q) => $q->where('tipo', $request->tipo))
            ->when($request->estudiante_id, fn ($q, $id) => $q->where('estudiante_id', $id))
            ->when($request->mias, fn ($q) => $q->where('autor_id', $user->id))
            ->with(['estudiante:id,run,nombres,apellido_paterno,apellido_materno', 'curso:id,nivel,letra,colegio_id', 'curso.colegio:id,nombre,rbd', 'asignatura:id,nombre', 'autor:id,name'])
            ->orderByDesc('fecha')->orderByDesc('id')
            ->get();

        return $anotaciones->map(fn (Anotacion $a) => $this->fila($a, $user))->values();
    }

    public function store(Request $request)
    {
        $user = $request->user();
        $datos = $this->validar($request);
        $this->cursoAnotable($user, Curso::findOrFail($datos['curso_id']));

        $anotacion = Anotacion::create($datos + ['autor_id' => $user->id]);

        return response()->json($this->fila($anotacion->load(['estudiante', 'curso.colegio', 'asignatura', 'autor']), $user), 201);
    }

    public function update(Request $request, Anotacion $anotacion)
    {
        $user = $request->user();
        abort_unless($this->puede($user, $anotacion, Permisos::EDITAR), 403, 'Solo quien escribió la anotación puede corregirla.');
        $datos = $this->validar($request);
        if ((int) $datos['curso_id'] !== $anotacion->curso_id) {
            $this->cursoAnotable($user, Curso::findOrFail($datos['curso_id']));
        }

        $anotacion->update($datos);

        return $this->fila($anotacion->fresh(['estudiante', 'curso.colegio', 'asignatura', 'autor']), $user);
    }

    public function destroy(Request $request, Anotacion $anotacion)
    {
        abort_unless($this->puede($request->user(), $anotacion, Permisos::ELIMINAR), 403, 'Solo quien escribió la anotación puede eliminarla.');
        $anotacion->delete();

        return response()->json(['message' => 'Anotación eliminada']);
    }

    // ── Reglas ──

    private function validar(Request $request): array
    {
        $datos = $request->validate([
            'curso_id' => ['required', 'integer'],
            'estudiante_id' => ['required', 'integer'],
            'asignatura_id' => ['nullable', 'integer'],
            'tipo' => ['required', Rule::in(array_keys(Anotaciones::TIPOS))],
            'categoria' => ['required', Rule::in(array_keys(Anotaciones::CATEGORIAS[$request->tipo] ?? []))],
            'gravedad' => [Rule::requiredIf($request->tipo === 'negativa'), 'nullable', Rule::in(array_keys(Anotaciones::GRAVEDADES))],
            'fecha' => ['required', 'date', 'before_or_equal:today'],
            'descripcion' => ['required', 'string', 'min:5', 'max:2000'],
        ], [
            'gravedad.required' => 'Indica la gravedad de la falta según el reglamento interno.',
            'fecha.before_or_equal' => 'La anotación no puede tener una fecha futura.',
        ]);

        if ($datos['tipo'] === 'positiva') {
            $datos['gravedad'] = null;
        }
        $datos['descripcion'] = trim($datos['descripcion']);

        $curso = Curso::find($datos['curso_id']);
        if (! $curso) {
            throw ValidationException::withMessages(['curso_id' => 'El curso no existe en este colegio.']);
        }
        if ((int) substr($datos['fecha'], 0, 4) !== (int) $curso->anio) {
            throw ValidationException::withMessages(['fecha' => "La fecha debe ser del año escolar del curso ({$curso->anio})."]);
        }
        if (! Matricula::where('curso_id', $curso->id)->where('estudiante_id', $datos['estudiante_id'])->activas()->exists()) {
            throw ValidationException::withMessages(['estudiante_id' => 'El estudiante no tiene matrícula activa en el curso.']);
        }
        if (! empty($datos['asignatura_id']) && ! Asignacion::where('curso_id', $curso->id)->where('asignatura_id', $datos['asignatura_id'])->exists()) {
            throw ValidationException::withMessages(['asignatura_id' => 'La asignatura no se dicta en el curso.']);
        }

        return $datos;
    }

    private function puedeAnotar(User $user): bool
    {
        return $user->tienePermiso(self::CREAR) || $user->tienePermiso(Permisos::DICTAR_CLASES);
    }

    /** Con anotaciones.crear, cualquier curso del colegio; el docente, solo los de su jefatura o carga. */
    private function cursoAnotable(User $user, Curso $curso): void
    {
        abort_unless($this->puedeAnotar($user), 403, 'No tienes permiso para registrar anotaciones.');
        abort_unless(Curso::visiblesPara($user, self::CREAR)->whereKey($curso->id)->exists(), 403, 'Solo puedes anotar en los cursos donde haces clases o eres profesor(a) jefe.');
    }

    /** El autor corrige o borra lo suyo; con anotaciones.<accion>, cualquier anotación visible. */
    private function puede(User $user, Anotacion $anotacion, string $accion): bool
    {
        return $user->tienePermiso(Permisos::de('anotaciones', $accion))
            || ($anotacion->autor_id === $user->id && $this->puedeAnotar($user));
    }

    private function fila(Anotacion $a, User $user): array
    {
        return [
            'id' => $a->id,
            'fecha' => $a->fecha?->format('Y-m-d'),
            'tipo' => $a->tipo,
            'categoria' => $a->categoria,
            'categoria_label' => Anotaciones::categoria($a->tipo, $a->categoria),
            'gravedad' => $a->gravedad,
            'descripcion' => $a->descripcion,
            'curso_id' => $a->curso_id,
            'curso' => $a->curso?->nombre,
            'colegio_id' => $a->curso?->colegio_id,
            'colegio' => $a->curso?->colegio?->nombre,
            'estudiante_id' => $a->estudiante_id,
            'estudiante' => $a->estudiante?->nombre_completo,
            'run' => $a->estudiante?->run,
            'asignatura_id' => $a->asignatura_id,
            'asignatura' => $a->asignatura?->nombre,
            'autor' => $a->autor?->name,
            'creada' => $a->created_at?->toIso8601String(),
            'puede_editar' => $this->puede($user, $a, Permisos::EDITAR),
            'puede_eliminar' => $this->puede($user, $a, Permisos::ELIMINAR),
        ];
    }
}

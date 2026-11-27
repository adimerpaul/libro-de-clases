<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Curso;
use App\Models\User;
use App\Support\ColegioActual;
use App\Support\Niveles;
use App\Support\Permisos;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CursoController extends Controller
{
    public function index(Request $request)
    {
        $cursos = Curso::with(['profesorJefe:id,name', 'colegio:id,rbd,nombre'])
            ->withCount(['asignaciones', 'matriculas as estudiantes_count' => fn ($q) => $q->activas()])
            ->when($request->anio, fn ($q, $anio) => $q->where('anio', $anio))
            ->when(ColegioActual::pedido($request), fn ($q, $colegio) => $q->deTodosLosColegios()->where('cursos.colegio_id', $colegio))
            ->get();

        return Curso::ordenar($cursos);
    }

    public function store(Request $request)
    {
        return Curso::create($this->validar($request))->load(['profesorJefe:id,name', 'colegio:id,rbd,nombre']);
    }

    public function update(Request $request, Curso $curso)
    {
        $curso->update($this->validar($request, $curso));

        return $curso->load(['profesorJefe:id,name', 'colegio:id,rbd,nombre']);
    }

    public function destroy(Curso $curso)
    {
        $curso->delete();

        return response()->json(['message' => 'Curso eliminado']);
    }

    private function validar(Request $request, ?Curso $curso = null): array
    {
        $request->merge(['letra' => mb_strtoupper(trim((string) $request->letra))]);

        // Colegio del curso: un usuario global lo elige en el formulario; el resto, siempre el suyo
        $global = ColegioActual::esGlobal($request->user());
        $colegio = $global && $request->filled('colegio_id')
            ? (int) $request->colegio_id
            : ($curso ? $curso->colegio_id : ColegioActual::paraCrear());

        $datos = $request->validate([
            'colegio_id' => $global ? ['nullable', 'integer', 'exists:colegios,id,deleted_at,NULL'] : ['exclude'],
            'anio' => ['required', 'integer', 'between:2000,2100'],
            'nivel' => ['required', Rule::in(Niveles::TODOS)],
            'letra' => [
                'required', 'string', 'max:2',
                Rule::unique('cursos')->ignore($curso)->withoutTrashed()
                    ->where('anio', $request->anio)->where('nivel', $request->nivel)->where('colegio_id', $colegio),
            ],
            // Profesor jefe: del mismo colegio del curso
            'profesor_jefe_id' => ['nullable', 'integer', ColegioActual::existeUsuario($colegio)],
        ], [
            'letra.unique' => 'Ya existe ese curso en el año indicado en ese colegio.',
            'profesor_jefe_id.exists' => 'El profesor jefe debe pertenecer al colegio del curso.',
        ], ['anio' => 'año', 'colegio_id' => 'colegio']);

        if (! empty($datos['profesor_jefe_id'])
            && ! User::deTodosLosColegios()->find($datos['profesor_jefe_id'])->tienePermiso(Permisos::DICTAR_CLASES)) {
            abort(422, 'El profesor jefe debe tener el permiso Dictar clases.');
        }

        // Cambiar de colegio un curso con nómina o asignaturas dejaría datos cruzados
        if ($curso && (int) $curso->colegio_id !== $colegio
            && ($curso->matriculas()->deTodosLosColegios()->exists() || $curso->asignaciones()->deTodosLosColegios()->exists())) {
            abort(422, 'El curso ya tiene estudiantes o asignaturas: no se puede cambiar de colegio.');
        }

        $datos['colegio_id'] = $colegio;

        return $datos;
    }
}

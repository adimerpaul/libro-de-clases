<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Asignacion;
use App\Models\Curso;
use App\Models\User;
use App\Support\ColegioActual;
use App\Support\Permisos;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Asignación docente: qué docente dicta qué asignatura en qué curso.
 */
class AsignacionController extends Controller
{
    private const RELACIONES = ['curso.colegio:id,rbd,nombre', 'asignatura:id,nombre,codigo,color', 'docente:id,name,email'];

    public function index(Request $request)
    {
        return Asignacion::with(self::RELACIONES)
            // Usuario global: las de un colegio o de un curso fuera del colegio de la sesión (formulario)
            ->when(ColegioActual::esGlobal($request->user()) && ($request->colegio_id || $request->curso_id), fn ($q) => $q->deTodosLosColegios())
            ->when(ColegioActual::pedido($request), fn ($q, $colegio) => $q->where('asignaciones.colegio_id', $colegio))
            ->when($request->curso_id, fn ($q, $id) => $q->where('curso_id', $id))
            ->when($request->docente_id, fn ($q, $id) => $q->where('docente_id', $id))
            ->when($request->anio, fn ($q, $anio) => $q->whereHas('curso', fn ($c) => $c->where('anio', $anio)))
            ->get()
            ->sortBy(fn ($a) => $a->asignatura->nombre)
            ->values();
    }

    public function store(Request $request)
    {
        return Asignacion::create($this->validar($request))->load(self::RELACIONES);
    }

    public function update(Request $request, Asignacion $asignacion)
    {
        $asignacion->update($this->validar($request, $asignacion));

        return $asignacion->load(self::RELACIONES);
    }

    public function destroy(Asignacion $asignacion)
    {
        $asignacion->delete();

        return response()->json(['message' => 'Asignación eliminada']);
    }

    private function validar(Request $request, ?Asignacion $asignacion = null): array
    {
        // El colegio lo da el curso. Un usuario global puede trabajar con cursos de cualquier
        // colegio (el formulario elige el colegio); el resto, solo con los de su colegio.
        $global = ColegioActual::esGlobal($request->user());
        $request->validate([
            'curso_id' => ['required', 'integer', $global ? Rule::exists('cursos', 'id')->withoutTrashed() : ColegioActual::existe('cursos')],
        ], [], ['curso_id' => 'curso']);
        $colegio = (int) Curso::deTodosLosColegios()->whereKey($request->curso_id)->value('colegio_id');

        $datos = $request->validate([
            'curso_id' => ['required', 'integer'],
            'asignatura_id' => [
                'required', 'integer',
                // Del catálogo nacional (sin colegio) o propia del colegio del curso
                Rule::exists('asignaturas', 'id')->withoutTrashed()
                    ->where(fn ($q) => $q->where('colegio_id', $colegio)->orWhereNull('colegio_id')),
                Rule::unique('asignaciones')->ignore($asignacion)->withoutTrashed()->where('curso_id', $request->curso_id),
            ],
            'docente_id' => ['required', 'integer', ColegioActual::existeUsuario($colegio)],
            'horas_semanales' => ['nullable', 'integer', 'between:1,45'],
        ], [
            'asignatura_id.unique' => 'Esa asignatura ya tiene docente en este curso.',
            'asignatura_id.exists' => 'La asignatura no está disponible en el colegio del curso.',
            'docente_id.exists' => 'El docente debe pertenecer al colegio del curso.',
        ], [
            'curso_id' => 'curso', 'asignatura_id' => 'asignatura', 'docente_id' => 'docente',
        ]);

        if (! User::deTodosLosColegios()->find($datos['docente_id'])->tienePermiso(Permisos::DICTAR_CLASES)) {
            abort(422, 'El usuario seleccionado no tiene el permiso Dictar clases.');
        }

        return $datos;
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Asignatura;
use App\Models\Curso;
use App\Support\ColegioActual;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AsignaturaController extends Controller
{
    /** Catálogo con los cursos del año que llevan cada asignatura (y quién la dicta). */
    public function index(Request $request)
    {
        $request->validate(['anio' => ['nullable', 'integer', 'min:2000', 'max:2100']]);
        $anio = $request->integer('anio') ?: (int) now()->year;

        $asignaturas = Asignatura::withCount('asignaciones')
            // Usuario global: las de otro colegio (más las del catálogo nacional)
            ->when(ColegioActual::pedido($request), fn ($q, $colegio) => $q->deTodosLosColegios()
                ->where(fn ($q) => $q->where('asignaturas.colegio_id', $colegio)->orWhereNull('asignaturas.colegio_id')))
            ->with(['asignaciones' => fn ($q) => $q->whereHas('curso', fn ($c) => $c->where('anio', $anio))
                ->with(['curso:id,anio,nivel,letra', 'docente:id,name'])])
            ->orderBy('nombre')
            ->get();

        return $asignaturas->map(function (Asignatura $a) {
            $cursos = Curso::ordenar($a->asignaciones->pluck('curso')->filter())
                ->map(function (Curso $c) use ($a) {
                    $asig = $a->asignaciones->firstWhere('curso_id', $c->id);

                    return [
                        'id' => $c->id,
                        'nombre' => $c->nombre,
                        'docente' => $asig->docente?->name,
                        'horas_semanales' => $asig->horas_semanales,
                    ];
                });

            return collect($a->toArray())->except('asignaciones')->put('cursos', $cursos)->all();
        });
    }

    public function store(Request $request)
    {
        return Asignatura::create($this->validar($request));
    }

    public function update(Request $request, Asignatura $asignatura)
    {
        $this->soloPropia($asignatura);
        $asignatura->update($this->validar($request, $asignatura));

        return $asignatura;
    }

    public function destroy(Asignatura $asignatura)
    {
        $this->soloPropia($asignatura);
        if ($asignatura->asignaciones()->exists()) {
            return response()->json([
                'message' => 'La asignatura tiene docentes asignados en cursos. Quite esas asignaciones o desactívela.',
            ], 409);
        }

        $asignatura->delete();

        return response()->json(['message' => 'Asignatura eliminada']);
    }

    /** Las del catálogo nacional (sin colegio) son comunes: solo un usuario global las modifica. */
    private function soloPropia(Asignatura $asignatura): void
    {
        abort_if($asignatura->colegio_id === null && ! ColegioActual::esGlobal(), 403, 'Es una asignatura del catálogo nacional, común a todos los colegios: solo el administrador global la modifica.');
    }

    private function validar(Request $request, ?Asignatura $asignatura = null): array
    {
        $request->merge(['codigo' => mb_strtoupper(trim((string) $request->codigo))]);

        // Única entre las del colegio y las del catálogo nacional (sin colegio)
        $colegio = $asignatura ? $asignatura->colegio_id : ColegioActual::id();
        $unica = fn () => Rule::unique('asignaturas')->ignore($asignatura)->withoutTrashed()
            ->where(fn ($q) => $colegio ? $q->where(fn ($q) => $q->where('colegio_id', $colegio)->orWhereNull('colegio_id')) : $q);

        return $request->validate([
            'nombre' => ['required', 'string', 'max:100', $unica()],
            'codigo' => ['required', 'string', 'max:10', $unica()],
            'color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'activo' => ['boolean'],
        ], [], ['codigo' => 'código']);
    }
}

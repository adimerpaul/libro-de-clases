<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Colegio;
use App\Models\Curso;
use App\Models\Estudiante;
use App\Models\EvaluacionNota;
use App\Models\User;
use App\Support\ColegioActual;
use App\Support\PeriodosEvaluacion;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Colegios (establecimientos por RBD). Un usuario global (sin colegio fijo) los
 * administra todos; quien pertenece a un colegio solo ve y edita el suyo.
 */
class ColegioController extends Controller
{
    public function index(Request $request)
    {
        $colegios = $this->visibles($request)->orderBy('region')->orderBy('comuna')->orderBy('nombre')->get();

        // Conteos sin el filtro de colegio de la sesión (cada fila cuenta lo suyo)
        $contar = fn (string $modelo) => $modelo::deTodosLosColegios()->whereIn('colegio_id', $colegios->pluck('id'))
            ->selectRaw('colegio_id, count(*) as total')->groupBy('colegio_id')->pluck('total', 'colegio_id');
        $usuarios = $contar(User::class);
        $cursos = $contar(Curso::class);
        $estudiantes = $contar(Estudiante::class);

        return $colegios->map(fn (Colegio $c) => [
            ...$c->toArray(),
            'usuarios_count' => (int) ($usuarios[$c->id] ?? 0),
            'cursos_count' => (int) ($cursos[$c->id] ?? 0),
            'estudiantes_count' => (int) ($estudiantes[$c->id] ?? 0),
        ])->values();
    }

    /** Lista corta para selectores (barra superior, formulario de usuarios). */
    public function opciones(Request $request)
    {
        return $this->visibles($request)->where('activo', true)->orderBy('nombre')->get()->map->resumen();
    }

    public function store(Request $request)
    {
        $this->soloGlobal($request);

        return response()->json(Colegio::create($this->validar($request)), 201);
    }

    public function update(Request $request, Colegio $colegio)
    {
        $this->propio($request, $colegio);
        $antes = PeriodosEvaluacion::regimenDe($colegio);
        $colegio->update($this->validar($request, $colegio));

        // Otro régimen (semestral ↔ trimestral): cada evaluación con fecha pasa al período que le corresponde
        $regimen = PeriodosEvaluacion::regimenDe($colegio);
        if ($regimen !== $antes) {
            EvaluacionNota::deTodosLosColegios()->where('colegio_id', $colegio->id)->get()
                ->each(fn (EvaluacionNota $e) => $e->update([
                    'periodo' => $e->fecha ? PeriodosEvaluacion::periodoDe($e->fecha, $regimen) : min($e->periodo, count(PeriodosEvaluacion::periodos($regimen))),
                ]));
        }

        return $colegio;
    }

    public function destroy(Request $request, Colegio $colegio)
    {
        $this->soloGlobal($request);

        $enUso = User::deTodosLosColegios()->where('colegio_id', $colegio->id)->exists()
            || Curso::deTodosLosColegios()->where('colegio_id', $colegio->id)->exists()
            || Estudiante::deTodosLosColegios()->where('colegio_id', $colegio->id)->exists();
        if ($enUso) {
            return response()->json(['message' => 'El colegio tiene usuarios, cursos o estudiantes. Desactívelo en lugar de eliminarlo.'], 409);
        }

        $colegio->delete();

        return response()->json(['message' => 'Colegio eliminado']);
    }

    private function visibles(Request $request)
    {
        $user = $request->user();

        return Colegio::query()->when(! ColegioActual::esGlobal($user), fn ($q) => $q->whereKey(ColegioActual::colegiosDe($user)));
    }

    private function soloGlobal(Request $request): void
    {
        abort_unless(ColegioActual::esGlobal($request->user()), 403, 'Solo un administrador global puede crear o eliminar colegios.');
    }

    private function propio(Request $request, Colegio $colegio): void
    {
        $user = $request->user();
        abort_unless(ColegioActual::esGlobal($user) || (int) $user->colegio_id === $colegio->id, 403, 'Solo puede editar su propio colegio.');
    }

    private function validar(Request $request, ?Colegio $colegio = null): array
    {
        if (is_string($request->niveles)) {
            $request->merge(['niveles' => array_values(array_filter(array_map('trim', explode('|', $request->niveles))))]);
        }

        return $request->validate([
            'rbd' => ['required', 'integer', 'between:1,999999', Rule::unique('colegios')->ignore($colegio)->withoutTrashed()],
            'nombre' => ['required', 'string', 'max:200'],
            'direccion' => ['nullable', 'string', 'max:200'],
            'comuna' => ['nullable', 'string', 'max:100'],
            'region' => ['nullable', 'string', 'max:100'],
            'dependencia' => ['nullable', 'string', 'max:100'],
            'sostenedor' => ['nullable', 'string', 'max:200'],
            'niveles' => ['nullable', 'array'],
            'niveles.*' => ['string', 'max:150'],
            'ficha_mineduc' => ['nullable', 'url', 'max:300'],
            'referencia_visual' => ['nullable', 'url', 'max:300'],
            'matricula_referencial' => ['nullable', 'integer', 'min:0'],
            'regimen_evaluacion' => ['sometimes', 'required', Rule::in(array_keys(PeriodosEvaluacion::REGIMENES))],
            'es_demo' => ['boolean'],
            'activo' => ['boolean'],
        ], ['rbd.unique' => 'Ya existe un colegio con ese RBD.'], ['rbd' => 'RBD', 'matricula_referencial' => 'matrícula']);
    }
}

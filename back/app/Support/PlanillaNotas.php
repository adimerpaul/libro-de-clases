<?php

namespace App\Support;

use App\Models\Asignacion;
use App\Models\Calificacion;
use App\Models\Colegio;
use App\Models\EvaluacionNota;
use App\Models\Instrumento;
use App\Models\Nota;
use Illuminate\Support\Collection;

/**
 * Planilla de notas de una asignación (curso + asignatura), como la hoja "Evaluaciones" del
 * libro físico: una columna por evaluación y, por estudiante, promedio de cada período y anual.
 *
 * Columnas = evaluaciones de la planilla (notas_evaluaciones, se digitan aquí) + instrumentos del
 * módulo Evaluaciones con notas (calificaciones, se registran allá; aquí solo se leen).
 * Los períodos (semestres o trimestres) los fija el régimen del colegio (PeriodosEvaluacion).
 * Promedio del período = promedio ponderado por coeficiente de las columnas que promedian;
 * promedio anual = promedio de los períodos con notas. Todo a un decimal.
 */
class PlanillaNotas
{
    /** @var Collection<int, array> */
    private Collection $columnas;

    /** [estudiante_id => [clave => nota]] */
    private array $notas = [];

    /** semestral | trimestral (del colegio de la asignación) */
    public readonly string $regimen;

    public function __construct(public readonly Asignacion $asignacion)
    {
        $this->regimen = PeriodosEvaluacion::regimenDe(Colegio::find($asignacion->colegio_id));
        $this->cargar();
    }

    /** [n => ['numero', 'nombre', 'corto']] */
    public function periodos(): array
    {
        return PeriodosEvaluacion::periodos($this->regimen);
    }

    private function cargar(): void
    {
        $evaluaciones = EvaluacionNota::where('asignacion_id', $this->asignacion->id)
            ->with('objetivo:id,codigo')->get();
        $instrumentos = Instrumento::where('asignacion_id', $this->asignacion->id)
            ->where(fn ($q) => $q->where('estado', 'listo')->orWhereHas('calificaciones'))
            ->with('objetivo:id,codigo')->get();

        $this->columnas = $evaluaciones->map(fn (EvaluacionNota $e) => [
            'clave' => "e{$e->id}",
            'tipo' => 'evaluacion',
            'tipo_instrumento' => null,
            'id' => $e->id,
            'nombre' => $e->nombre,
            'fecha' => $e->fecha?->toDateString(),
            // Un período que no existe en el régimen actual (cambió de trimestral a semestral) va al último
            'periodo' => min($e->periodo, count($this->periodos())),
            'coeficiente' => $e->coeficiente,
            'promedia' => $e->promedia,
            'oa' => $e->objetivo?->codigo,
            'objetivo_aprendizaje_id' => $e->objetivo_aprendizaje_id,
            'descripcion' => $e->descripcion,
        ])->concat($instrumentos->map(fn (Instrumento $i) => [
            'clave' => "i{$i->id}",
            'tipo' => 'instrumento',
            'tipo_instrumento' => $i->tipo,
            'id' => $i->id,
            'nombre' => $i->nombre,
            'fecha' => $i->fecha_aplicacion?->toDateString(),
            'periodo' => PeriodosEvaluacion::periodoDe($i->fecha_aplicacion, $this->regimen),
            'coeficiente' => 1,
            'promedia' => true,
            'oa' => $i->objetivo?->codigo,
            'objetivo_aprendizaje_id' => $i->objetivo_aprendizaje_id,
            'descripcion' => 'Instrumento del módulo Evaluaciones (notas desde el puntaje)',
        ]))
            // Orden del libro: período, fecha (sin fecha al final del período), creación
            ->sortBy([['periodo', 'asc'], fn ($a, $b) => [$a['fecha'] === null, $a['fecha']] <=> [$b['fecha'] === null, $b['fecha']], fn ($a, $b) => strcmp($a['clave'], $b['clave'])])
            ->values();

        foreach (Nota::whereIn('evaluacion_id', $evaluaciones->pluck('id'))->get() as $n) {
            $this->notas[$n->estudiante_id]["e{$n->evaluacion_id}"] = $n->nota;
        }
        foreach (Calificacion::whereIn('instrumento_id', $instrumentos->pluck('id'))->whereNotNull('nota')->get() as $c) {
            $this->notas[$c->estudiante_id]["i{$c->instrumento_id}"] = $c->nota;
        }
    }

    public function columnas(): Collection
    {
        return $this->columnas;
    }

    public function vacia(): bool
    {
        return $this->columnas->isEmpty();
    }

    /** [clave => nota] del estudiante. */
    public function notasDe(int $estudianteId): array
    {
        return $this->notas[$estudianteId] ?? [];
    }

    public function nota(int $estudianteId, string $clave): ?float
    {
        return $this->notas[$estudianteId][$clave] ?? null;
    }

    public function promedioPeriodo(int $estudianteId, int $periodo): ?float
    {
        return EscalaNotas::promedioPonderado($this->columnas
            ->filter(fn ($c) => $c['periodo'] === $periodo && $c['promedia'])
            ->map(fn ($c) => [$this->nota($estudianteId, $c['clave']), $c['coeficiente']]));
    }

    /** ['periodos' => [n => promedio], 'final' => promedio anual] del estudiante. */
    public function promedios(int $estudianteId): array
    {
        $periodos = [];
        foreach (array_keys($this->periodos()) as $n) {
            $periodos[$n] = $this->promedioPeriodo($estudianteId, $n);
        }

        return ['periodos' => $periodos, 'final' => EscalaNotas::promedio($periodos)];
    }

    /** Promedio del curso en una columna (solo estudiantes indicados). */
    public function promedioColumna(string $clave, iterable $estudianteIds): ?float
    {
        return EscalaNotas::promedio(collect($estudianteIds)->map(fn ($id) => $this->nota($id, $clave)));
    }

    /** Planillas con columnas de todas las asignaciones de un curso, por nombre de asignatura. */
    public static function delCurso(int $cursoId): Collection
    {
        return Asignacion::where('curso_id', $cursoId)->with('asignatura:id,nombre,codigo', 'docente:id,name')->get()
            ->map(fn (Asignacion $a) => new self($a))
            ->reject(fn (self $p) => $p->vacia())
            ->sortBy(fn (self $p) => $p->asignacion->asignatura?->nombre)
            ->values();
    }
}

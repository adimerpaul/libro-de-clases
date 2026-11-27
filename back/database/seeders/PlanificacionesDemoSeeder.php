<?php

namespace Database\Seeders;

use App\Models\Asignacion;
use App\Models\ObjetivoAprendizaje;
use App\Models\Planificacion;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Clases FICTICIAS para el leccionario y las planificaciones del Libro de Clases: en cada
 * asignación del año (todos los colegios) que aún no tiene planificaciones, dos clases
 * realizadas en semanas pasadas y dos planificadas (esta semana y la siguiente), con OA
 * oficiales de la misma asignatura y nivel. Se omite la asignatura sin OA en ese nivel.
 * Determinístico e idempotente.
 */
class PlanificacionesDemoSeeder extends Seeder
{
    private const HORAS = ['08:00', '09:45', '11:30', '14:00', '15:30'];

    private const MOMENTOS = [
        ['Activación de conocimientos previos con una pregunta desafiante (10 min).', 'Modelado docente y trabajo colaborativo en grupos pequeños con andamiaje (60 min).', 'Ticket de salida y metacognición: ¿qué aprendí hoy? (15 min).', 'Ticket de salida'],
        ['Lluvia de ideas a partir de una imagen o situación cotidiana (10 min).', 'Estaciones de aprendizaje con material concreto y guía de trabajo (60 min).', 'Plenario breve y registro en el cuaderno (15 min).', 'Guía resuelta'],
        ['Lectura breve y pregunta problematizadora (10 min).', 'Resolución de problemas en parejas con retroalimentación docente (60 min).', 'Autoevaluación con pauta sencilla (15 min).', 'Pauta de autoevaluación'],
    ];

    public function run(): void
    {
        $anio = (int) now()->year;
        $lunes = now()->startOfWeek();

        // OA vigentes por asignatura y nivel (catálogo nacional)
        $oas = ObjetivoAprendizaje::query()
            ->where(fn ($q) => $q->whereNull('vigente_hasta')->orWhere('vigente_hasta', '>=', now()->toDateString()))
            ->orderBy('codigo')->get(['id', 'asignatura_id', 'nivel', 'codigo', 'texto'])
            ->groupBy(fn ($o) => "{$o->asignatura_id}|{$o->nivel}");

        $conPlanes = Planificacion::deTodosLosColegios()->distinct()->pluck('asignacion_id')->flip();

        Asignacion::deTodosLosColegios()
            ->with(['curso' => fn ($q) => $q->deTodosLosColegios(), 'asignatura'])
            ->whereHas('curso', fn ($q) => $q->deTodosLosColegios()->where('anio', $anio))
            ->orderBy('id')
            ->chunk(200, function ($asignaciones) use ($oas, $conPlanes, $lunes) {
                DB::transaction(function () use ($asignaciones, $oas, $conPlanes, $lunes) {
                    foreach ($asignaciones as $a) {
                        if ($conPlanes->has($a->id) || ! $a->curso || ! $a->asignatura) {
                            continue;
                        }
                        // "3° Medio TP" usa los OA de 3° Medio de su especialidad
                        $nivel = str_replace(' TP', '', $a->curso->nivel);
                        $lista = $oas->get("{$a->asignatura_id}|{$a->curso->nivel}") ?? $oas->get("{$a->asignatura_id}|{$nivel}");
                        if (! $lista || $lista->isEmpty()) {
                            continue;
                        }
                        $this->clases($a, $lista->values(), $lunes);
                    }
                });
            });
    }

    /** Semanas -2 y -1 realizadas; 0 y +1 planificadas. Día y hora según la asignación. */
    private function clases(Asignacion $a, $oas, Carbon $lunes): void
    {
        $dia = $a->id % 5;
        $hora = self::HORAS[($a->id * 3) % count(self::HORAS)];

        foreach ([-2, -1, 0, 1] as $i => $semana) {
            $oa = $oas[($a->id + $i) % $oas->count()];
            [$inicio, $desarrollo, $cierre, $evidencia] = self::MOMENTOS[($a->id + $i) % count(self::MOMENTOS)];

            Planificacion::create([
                'docente_id' => $a->docente_id,
                'asignacion_id' => $a->id,
                'objetivo_aprendizaje_id' => $oa->id,
                'fecha' => $lunes->copy()->addWeeks($semana)->addDays($dia)->toDateString(),
                'hora_inicio' => $hora,
                'duracion_minutos' => 90,
                'titulo' => $a->asignatura->nombre.' · '.$oa->codigo,
                'inicio' => $inicio,
                'desarrollo' => $desarrollo,
                'cierre' => $cierre,
                'evidencia' => $evidencia,
                'adecuaciones' => 'Instrucciones graduadas y apoyo visual para quien lo requiera (DUA).',
                'estado' => $semana < 0 ? 'realizada' : 'planificada',
            ]);
        }
    }
}

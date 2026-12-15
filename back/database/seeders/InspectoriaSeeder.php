<?php

namespace Database\Seeders;

use App\Models\Curso;
use App\Models\PaseInspectoria;
use App\Models\User;
use Illuminate\Database\Seeder;

/** Pases demo (ficticios) de Inspectoría: ingresos y salidas de hoy y de días anteriores. Se omite si ya hay. */
class InspectoriaSeeder extends Seeder
{
    /** [días atrás, tipo, hora, motivo, justificado, relación, regreso] */
    private const DEMO = [
        [0, 'ingreso', '08:25', 'atraso', false, null, null],
        [0, 'salida', '11:10', 'control_medico', false, 'tutor', null],
        [1, 'ingreso', '09:40', 'control_medico', true, null, null],
        [2, 'salida', '10:30', 'tramite', false, 'tutor', '12:15'],
        [5, 'salida', '12:40', 'enfermedad', false, 'tutor', null],
    ];

    public function run(): void
    {
        $inspector = User::where('email', 'inspectoria@demo.cl')->first();
        if (! $inspector || PaseInspectoria::exists()) {
            return;
        }
        $cursos = Curso::where('anio', now()->year)->where('colegio_id', $inspector->colegio_id)
            ->with(['matriculas' => fn ($q) => $q->activas()->orderBy('numero_lista')->with('estudiante')])->get()
            ->filter(fn (Curso $c) => $c->matriculas->count() >= count(self::DEMO))->take(4);

        foreach ($cursos as $curso) {
            foreach (self::DEMO as $i => [$dias, $tipo, $hora, $motivo, $justificado, $relacion, $regreso]) {
                $fecha = now()->subDays($dias);
                if ($fecha->year !== $curso->anio) {
                    continue;
                }
                $estudiante = $curso->matriculas[$i]->estudiante;
                PaseInspectoria::create([
                    'curso_id' => $curso->id,
                    'estudiante_id' => $estudiante->id,
                    'tipo' => $tipo,
                    'motivo' => $motivo,
                    'fecha' => $fecha->toDateString(),
                    'hora' => $hora,
                    'justificado' => $justificado,
                    'retira_relacion' => $relacion,
                    'retira_nombre' => $relacion ? ($estudiante->apoderado_nombre ?: 'Apoderado(a) demo') : null,
                    'retira_documento' => $relacion ? ($estudiante->apoderado_run ?: '11111111-1') : null,
                    'hora_regreso' => $regreso,
                    'autorizado_por' => $inspector->id,
                ]);
            }
        }
    }
}

<?php

namespace Database\Seeders;

use App\Models\Anotacion;
use App\Models\Curso;
use Illuminate\Database\Seeder;

/** Anotaciones demo (ficticias) en los cursos del año: unas positivas y algunas negativas por curso. */
class AnotacionesSeeder extends Seeder
{
    private const DEMO = [
        ['positiva', 'participacion', null, 'Participa activamente en la clase y ayuda a sus compañeros a resolver los ejercicios.'],
        ['positiva', 'companerismo', null, 'Acompaña a un compañero que se sentía mal y avisa oportunamente al docente.'],
        ['positiva', 'esfuerzo', null, 'Mejora notablemente la entrega de sus trabajos y muestra constancia durante el mes.'],
        ['negativa', 'incumplimiento', 'leve', 'No presenta los materiales solicitados para la clase por segunda vez en la semana.'],
        ['negativa', 'celular', 'leve', 'Usa el celular durante la explicación pese a que se le pidió guardarlo.'],
        ['negativa', 'falta_respeto', 'grave', 'Responde de forma irrespetuosa al docente frente al curso.'],
    ];

    public function run(): void
    {
        $cursos = Curso::where('anio', now()->year)->with(['matriculas' => fn ($q) => $q->activas()->orderBy('numero_lista'), 'asignaciones'])->get();

        foreach ($cursos as $curso) {
            $asignaciones = $curso->asignaciones->whereNotNull('docente_id')->values();
            if ($curso->matriculas->isEmpty() || $asignaciones->isEmpty()) {
                continue;
            }
            foreach (self::DEMO as $i => [$tipo, $categoria, $gravedad, $texto]) {
                $matricula = $curso->matriculas[($i * 3) % $curso->matriculas->count()];
                $asignacion = $asignaciones[$i % $asignaciones->count()];
                Anotacion::create([
                    'curso_id' => $curso->id,
                    'estudiante_id' => $matricula->estudiante_id,
                    'asignatura_id' => $asignacion->asignatura_id,
                    'autor_id' => $asignacion->docente_id,
                    'tipo' => $tipo,
                    'categoria' => $categoria,
                    'gravedad' => $gravedad,
                    'fecha' => now()->subDays(3 + $i * 9)->max(now()->startOfYear())->toDateString(),
                    'descripcion' => $texto,
                ]);
            }
        }
    }
}

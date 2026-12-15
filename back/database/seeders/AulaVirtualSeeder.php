<?php

namespace Database\Seeders;

use App\Models\AulaSesion;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Aula virtual DEMO (datos ficticios) en un curso de docente@demo.cl: una sesión presencial con
 * entrega comentada, una virtual y un borrador. estudiante@demo.cl (clave demo123, rol Estudiante)
 * queda vinculado al segundo de la lista. Se omite si ya hay sesiones.
 */
class AulaVirtualSeeder extends Seeder
{
    public function run(): void
    {
        $docente = User::where('email', 'docente@demo.cl')->first();
        if (! $docente || AulaSesion::exists()) {
            return;
        }

        $asignacion = $docente->asignaciones()
            ->whereHas('curso', fn ($q) => $q->where('anio', now()->year)->whereHas('matriculas', fn ($m) => $m->activas()))
            ->with('curso')->get()->sortBy(fn ($a) => $a->curso->nombre === '2° Medio B' ? 0 : 1)->first();
        if (! $asignacion) {
            return;
        }
        $curso = $asignacion->curso;
        $nomina = $curso->matriculas()->activas()->with('estudiante')->orderBy('numero_lista')->limit(2)->get();

        $estudiante = $nomina->last()->estudiante;
        $cuenta = User::firstOrCreate(['email' => 'estudiante@demo.cl'], [
            'name' => trim("{$estudiante->nombres} {$estudiante->apellido_paterno} {$estudiante->apellido_materno}"),
            'password' => 'demo123', 'colegio_id' => $curso->colegio_id,
        ]);
        $cuenta->syncRoles(['Estudiante']);
        $estudiante->forceFill(['user_id' => $cuenta->id])->save();

        $fecha = fn (int $dias) => now()->addDays($dias)->max(now()->startOfYear())->min(now()->endOfYear())->toDateString();
        $base = ['curso_id' => $curso->id, 'asignatura_id' => $asignacion->asignatura_id, 'autor_id' => $docente->id];

        $presencial = AulaSesion::create($base + [
            'titulo' => 'Trabajo en parejas: la recta numérica', 'modalidad' => 'presencial', 'fecha' => $fecha(-3),
            'instrucciones' => "En parejas, dibujen una recta numérica de 0 a 2.\n1. Marquen los medios y los cuartos.\n2. Comparen sus resultados con otra pareja.",
            'actividad' => '¿Dónde ubicarías 5/4? Explica cómo lo decidiste.',
            'publicada_en' => now()->subDays(3),
        ]);
        AulaSesion::create($base + [
            'titulo' => 'Clase a distancia: resolución de problemas', 'modalidad' => 'virtual', 'fecha' => $fecha(2), 'hora_inicio' => '09:00',
            'enlace_reunion' => 'https://example.org/', 'enlace_material' => 'https://example.org/',
            'instrucciones' => 'Abre la guía antes de la videoclase. Los enlaces de esta demo apuntan a un sitio de ejemplo.',
            'actividad' => 'Elige un problema de la guía y explica paso a paso cómo lo resolviste.',
            'publicada_en' => now(),
        ]);
        AulaSesion::create($base + [
            'titulo' => 'Preparación de la evaluación', 'modalidad' => 'presencial', 'fecha' => $fecha(7),
            'instrucciones' => 'Repaso de los contenidos de la unidad con la guía de ejercicios.',
        ]);

        if ($nomina->count() > 1) {
            $presencial->entregas()->create([
                'estudiante_id' => $nomina->first()->estudiante_id,
                'respuesta' => 'Un cuarto a la derecha del 1, porque 5/4 es 4/4 más 1/4.',
                'retroalimentacion' => 'Muy buena justificación. Para la próxima, acompáñala con el dibujo de la recta.',
                'revisor_id' => $docente->id, 'revisada_en' => now(),
            ]);
        }
    }
}

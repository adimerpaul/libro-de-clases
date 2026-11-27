<?php

namespace Database\Seeders;

use App\Models\Asignacion;
use App\Models\Asignatura;
use App\Models\ObjetivoAprendizaje;
use App\Models\PlanificacionMultigrado;
use App\Models\User;
use App\Support\Multigrado;
use Illuminate\Database\Seeder;

/**
 * DEMO Aula Multigrado (solo datos ficticios): la docente de Ciencias de 1° a 6° Básico
 * (vrojas@demo.cl) combina 1°–4° Básico con un tema común, y comparte en el Microcentro
 * otra planificación de 5°–6°. Usa OA oficiales del catálogo.
 */
class MultigradoSeeder extends Seeder
{
    public function run(): void
    {
        $docente = User::where('email', 'vrojas@demo.cl')->first();
        $cie = Asignatura::where('codigo', 'CIE')->first();
        if (! $docente || ! $cie) {
            return;
        }
        $anio = (int) now()->year;
        $asignaciones = Asignacion::with('curso')->where('docente_id', $docente->id)->where('asignatura_id', $cie->id)
            ->whereHas('curso', fn ($q) => $q->where('anio', $anio)->whereIn('nivel', Multigrado::NIVELES))
            ->get()->keyBy(fn ($a) => $a->curso->nivel);

        $this->plan($docente, $cie, $asignaciones, ['1° Básico', '2° Básico', '3° Básico', '4° Básico'], [
            'tema' => 'Los seres vivos de nuestro entorno rural',
            'pregunta' => '¿Qué podemos observar, explicar y aprender de nuestro entorno para responder desde distintos niveles de profundidad?',
            'contexto' => 'Bosque / campo / entorno cercano',
            'metodologias' => ['estaciones', 'tutoria', 'territorio'],
            'recursos' => ['guia_comun', 'territorial', 'ficha'],
            'producto' => 'Mural / mapa del ecosistema cercano',
            'estado' => 'enviada',
            'en_microcentro' => false,
        ]);
        $this->plan($docente, $cie, $asignaciones, ['5° Básico', '6° Básico'], [
            'tema' => 'Agua y territorio: el estero de nuestra escuela',
            'pregunta' => '¿Cómo cambia el agua de nuestro estero durante el año y qué la afecta?',
            'contexto' => 'Río / lago / costa',
            'metodologias' => ['abp', 'autonomo'],
            'recursos' => ['guia_comun', 'rubrica'],
            'producto' => 'Informe y presentación a la comunidad',
            'estado' => 'aprobada',
            'en_microcentro' => true,
        ]);
    }

    private function plan(User $docente, Asignatura $cie, $asignaciones, array $niveles, array $datos): void
    {
        $niveles = array_values(array_filter($niveles, fn ($n) => $asignaciones->has($n)));
        if (count($niveles) < 2 || PlanificacionMultigrado::where('tema', $datos['tema'])->exists()) {
            return;
        }

        $plan = PlanificacionMultigrado::create($datos + [
            'colegio_id' => $asignaciones[$niveles[0]]->curso->colegio_id,
            'docente_id' => $docente->id,
            'asignatura_id' => $cie->id,
            'anio' => (int) now()->year,
            'fecha' => now()->addWeekdays(2)->toDateString(),
            'hora_inicio' => '08:30',
            'duracion_minutos' => 90,
            'inicio' => 'Exploración breve del entorno (imagen u objeto real). Activación de conocimientos previos y criterios de éxito.',
            'desarrollo' => 'Trabajo por grupos de nivel en estaciones, con momentos de atención focalizada del docente.',
            'cierre' => 'Socialización intercurso, evidencia diferenciada y reflexión metacognitiva.',
            'momentos' => Multigrado::momentosBase($niveles),
        ]);

        foreach ($niveles as $i => $nivel) {
            $oa = ObjetivoAprendizaje::vigentes()->where('nivel', $nivel)->where('asignatura_id', $cie->id)->orderBy('codigo')->first();
            $plan->niveles()->create(Multigrado::sugerencia($nivel, $cie->nombre, $i, count($niveles)) + [
                'curso_id' => $asignaciones[$nivel]->curso_id,
                'nivel' => $nivel,
                'orden' => $i,
                'objetivo_aprendizaje_id' => $oa?->id,
                'oa_codigo' => $oa?->codigo,
                'oa_texto' => $oa?->texto,
                'oa_version' => $oa?->version_curricular,
            ]);
        }
    }
}

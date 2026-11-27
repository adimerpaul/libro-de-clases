<?php

namespace App\Support;

use App\Models\Curso;
use App\Models\Instrumento;
use App\Models\NivelMultigrado;
use App\Models\ObjetivoAprendizaje;
use App\Models\PlanificacionMultigrado;
use Illuminate\Support\Collection;

/**
 * Aula Multigrado Rural (aulamultigrado/app.js, Ecosistema 4.3): un docente atiende varios
 * cursos de 1° a 6° Básico en la misma clase. Una planificación articulada = tema común +
 * un OA oficial, actividad, evidencia y criterio por curso. Catálogos y cálculos solo aquí.
 */
class Multigrado
{
    /** Niveles que pueden combinarse en un aula multigrado. */
    public const NIVELES = ['1° Básico', '2° Básico', '3° Básico', '4° Básico', '5° Básico', '6° Básico'];

    /** Color de cada nivel (columnas y matriz de cobertura). */
    public const COLORES = [
        '1° Básico' => '#1f7a57', '2° Básico' => '#2878b5', '3° Básico' => '#8257b5',
        '4° Básico' => '#c56b19', '5° Básico' => '#b54d66', '6° Básico' => '#657a23',
    ];

    public const ESTADOS = [
        'borrador' => 'Borrador',
        'enviada' => 'Enviada a UTP',
        'observada' => 'Con observaciones',
        'aprobada' => 'Aprobada por UTP',
        'publicada' => 'Registrada en el libro',
    ];

    public const CONTEXTOS = [
        'Bosque / campo / entorno cercano', 'Agricultura y huerto', 'Río / lago / costa',
        'Comunidad y patrimonio local', 'Oficios rurales', 'Flora y fauna local',
    ];

    /** Apoyo del docente a cada grupo durante el bloque. */
    public const APOYOS = [
        'mediacion' => 'Mayor mediación docente',
        'autonomo' => 'Trabajo autónomo guiado + desafío',
        'tutoria' => 'Tutoría entre pares',
    ];

    /** clave => [título, descripción, nota, ícono Font Awesome] */
    public const METODOLOGIAS = [
        'estaciones' => ['Estaciones de aprendizaje', 'El aula rota por experiencias breves; el docente concentra apoyo directo en un grupo mientras otros trabajan con autonomía.', 'Ideal para 60–90 min · 3 a 5 estaciones', 'fas fa-puzzle-piece'],
        'tutoria' => ['Tutoría entre pares', 'Estudiantes de cursos mayores apoyan procesos acotados de los menores con roles y criterios explícitos.', 'Fortalece comunicación y comunidad', 'fas fa-people-group'],
        'abp' => ['Aprendizaje basado en proyectos', 'Una pregunta territorial común articula OA distintos y productos diferenciados por curso.', 'Interdisciplinario · varias sesiones', 'fas fa-diagram-project'],
        'autonomo' => ['Trabajo autónomo guiado', 'Secuencias claras, autocorrectivas o con pauta, que liberan tiempo docente para atención focalizada.', 'Rutinas visuales + checklist', 'fas fa-list-check'],
        'territorio' => ['Exploración del territorio', 'Patio, huerto, bosque, río, comunidad u oficio local se transforman en fuente de observación y aprendizaje.', 'Aprendizaje situado', 'fas fa-seedling'],
        'dua' => ['DUA multigrado', 'Múltiples formas de representación, participación y expresión, con apoyos graduados para diversidad de edades y necesidades.', 'Compatible PIE / co-docencia', 'fas fa-universal-access'],
    ];

    /** clave => [tipo, título, descripción, ícono Font Awesome] */
    public const RECURSOS = [
        'guia_comun' => ['Guía común', 'Exploración del entorno', 'Una hoja de ruta compartida para observar, preguntar, registrar y comunicar.', 'far fa-compass'],
        'territorial' => ['Material territorial', 'Tarjetas flora y fauna local', 'Tarjetas para clasificar, describir y construir relaciones según nivel.', 'fas fa-leaf'],
        'estaciones' => ['Estaciones', 'Kit de 4 estaciones', 'Observación, clasificación, lectura breve y desafío de aplicación.', 'fas fa-shapes'],
        'presentacion' => ['Presentación', 'Presentación de apoyo', 'Activación, imágenes, preguntas y cierre para todo el grupo.', 'fas fa-person-chalkboard'],
        'ficha' => ['Ficha diferenciada', 'Niveles de desafío', 'Misma situación, distinta complejidad cognitiva por curso.', 'far fa-file-lines'],
        'rubrica' => ['Evaluación', 'Rúbrica común diferenciada', 'Producto compartido con criterios de logro específicos por nivel.', 'fas fa-bullseye'],
    ];

    /** Sugerencias de actividad por tipo de asignatura y nivel (1–6); el docente las edita. */
    private const ACTIVIDADES = [
        'ciencias' => [
            1 => 'Observar y dibujar 3 seres vivos del entorno. Nombrar una característica visible.',
            2 => 'Clasificar seres vivos observados según características y lugar donde viven.',
            3 => 'Describir estructuras de plantas/animales y explicar una función observable.',
            4 => 'Construir una red simple de relaciones del ecosistema local y explicar qué ocurriría si cambia un elemento.',
            5 => 'Registrar evidencia, comparar adaptaciones y formular una explicación basada en observaciones.',
            6 => 'Analizar interacciones, proponer una pregunta investigable y comunicar conclusiones con evidencia.',
        ],
        'lenguaje' => [
            1 => 'Escuchar/leer un texto breve y representar la idea principal mediante dibujo y frase.',
            2 => 'Identificar personajes, secuencia y vocabulario clave.',
            3 => 'Inferir información y justificar con una evidencia del texto.',
            4 => 'Comparar puntos de vista y construir una respuesta argumentada.',
            5 => 'Analizar estructura y propósito comunicativo.',
            6 => 'Producir una síntesis crítica con evidencia textual.',
        ],
        'matematica' => [
            1 => 'Resolver una situación concreta con material manipulable y representar el procedimiento.',
            2 => 'Resolver y explicar la estrategia usando representación pictórica o simbólica.',
            3 => 'Comparar dos estrategias de resolución y justificar una elección.',
            4 => 'Modelar la situación, resolver y verificar el resultado.',
            5 => 'Generalizar una relación y representar datos o patrones.',
            6 => 'Resolver un desafío abierto y argumentar la eficiencia del procedimiento.',
        ],
    ];

    private const CRITERIOS = [
        1 => 'Reconoce y comunica características observables.',
        2 => 'Clasifica y explica el criterio utilizado.',
        3 => 'Relaciona y explica con ejemplos.',
        4 => 'Explica relaciones y anticipa consecuencias.',
        5 => 'Analiza y comunica conclusiones usando evidencia.',
        6 => 'Analiza, argumenta y comunica conclusiones usando evidencia.',
    ];

    public static function numero(string $nivel): int
    {
        return (int) $nivel;
    }

    public static function color(string $nivel): string
    {
        return self::COLORES[$nivel] ?? '#365f7e';
    }

    /** Actividad, evidencia, criterio y apoyo sugeridos para un nivel (posición = orden dentro del aula). */
    public static function sugerencia(string $nivel, ?string $asignatura, int $posicion = 0, int $total = 1): array
    {
        $n = max(1, min(6, self::numero($nivel)));
        $a = mb_strtolower($asignatura ?? '');
        $tipo = match (true) {
            str_contains($a, 'lengua') || str_contains($a, 'lenguaje') => 'lenguaje',
            str_contains($a, 'matem') => 'matematica',
            str_contains($a, 'ciencia') => 'ciencias',
            default => null,
        };

        return [
            'actividad' => $tipo ? self::ACTIVIDADES[$tipo][$n]
                : 'Resolver una tarea contextualizada'.($asignatura ? " de {$asignatura}" : '')." con un nivel de desafío adecuado a {$nivel}.",
            'evidencia' => $n <= 2 ? 'Registro gráfico + explicación oral' : ($n <= 4 ? 'Ficha breve + producto colaborativo' : 'Producto + explicación con evidencia'),
            'criterio' => self::CRITERIOS[$n],
            'apoyo' => $posicion < (int) ceil($total / 2) ? 'mediacion' : 'autonomo',
        ];
    }

    /** Bloque de gestión simultánea por defecto: grupo A = niveles menores, grupo B = mayores. */
    public static function momentosBase(array $niveles, string $hora = '08:30', int $minutos = 90): array
    {
        $mitad = (int) ceil(count($niveles) / 2);
        $grupoA = implode('–', array_slice($niveles, 0, $mitad)) ?: 'Grupo A';
        $grupoB = implode('–', array_slice($niveles, $mitad)) ?: 'Grupo B';
        $tramos = [
            [15, 'Todo el grupo', 'Activación común: pregunta territorial, imágenes/objeto real y propósito.', 'Docente guía a todos'],
            [20, $grupoA, 'Modelado y práctica guiada con el docente.', "{$grupoB}: estación autónoma"],
            [20, $grupoB, 'Profundización con el docente.', "{$grupoA}: material manipulable / ficha guiada"],
            [15, 'Tutoría entre pares', 'Parejas intercurso comparten hallazgos y revisan criterios.', 'Docente monitorea'],
            [20, 'Todo el grupo', 'Cierre común, evidencia por nivel y metacognición.', 'Síntesis + próxima acción'],
        ];

        // Escala los tramos a la duración del bloque
        $factor = $minutos / 90;
        [$h, $m] = array_map('intval', explode(':', $hora));
        $t = $h * 60 + $m;
        $fmt = fn (int $x) => sprintf('%02d:%02d', intdiv($x, 60) % 24, $x % 60);

        return array_map(function ($tr) use (&$t, $factor, $fmt) {
            $ini = $t;
            $t += max(5, (int) round($tr[0] * $factor / 5) * 5);

            return ['inicio' => $fmt($ini), 'fin' => $fmt($t), 'grupo' => $tr[1], 'actividad' => $tr[2], 'resto' => $tr[3]];
        }, $tramos);
    }

    public static function catalogos(): array
    {
        $lista = fn (array $c) => array_map(fn ($k, $v) => ['value' => $k, 'label' => $v], array_keys($c), $c);

        return [
            'niveles' => array_map(fn ($n) => ['nivel' => $n, 'color' => self::color($n)], self::NIVELES),
            'estados' => $lista(self::ESTADOS),
            'contextos' => self::CONTEXTOS,
            'apoyos' => $lista(self::APOYOS),
            'metodologias' => array_map(fn ($k, $m) => ['value' => $k, 'titulo' => $m[0], 'descripcion' => $m[1], 'nota' => $m[2], 'icono' => $m[3]], array_keys(self::METODOLOGIAS), self::METODOLOGIAS),
            'recursos' => array_map(fn ($k, $r) => ['value' => $k, 'tipo' => $r[0], 'titulo' => $r[1], 'descripcion' => $r[2], 'icono' => $r[3]], array_keys(self::RECURSOS), self::RECURSOS),
        ];
    }

    /**
     * Cobertura curricular de los cursos indicados (vista UTP): por curso, OA vigentes del nivel
     * (de la asignatura, si se indica), OA planificados en el aula multigrado, trabajados
     * (registrados en el libro) y evaluados (instrumentos del curso con ese OA).
     */
    public static function cobertura(Collection $cursos, ?int $asignaturaId, int $anio): array
    {
        $filas = [];
        $articulados = collect();

        foreach (Curso::ordenar($cursos) as $curso) {
            $oaNivel = ObjetivoAprendizaje::vigentes()->where('nivel', $curso->nivel)
                ->when($asignaturaId, fn ($q) => $q->where('asignatura_id', $asignaturaId))
                ->pluck('id');

            $niveles = NivelMultigrado::where('curso_id', $curso->id)
                ->whereNotNull('objetivo_aprendizaje_id')
                ->whereHas('planificacion', fn ($q) => $q->where('anio', $anio)
                    ->when($asignaturaId, fn ($q) => $q->where('asignatura_id', $asignaturaId)))
                ->with('planificacion:id,estado')
                ->get(['id', 'planificacion_id', 'objetivo_aprendizaje_id']);

            $planificados = $niveles->pluck('objetivo_aprendizaje_id')->unique();
            $trabajados = $niveles->filter(fn ($n) => $n->planificacion?->estado === 'publicada')->pluck('objetivo_aprendizaje_id')->unique();
            $evaluados = Instrumento::whereHas('asignacion', fn ($q) => $q->where('curso_id', $curso->id))
                ->whereIn('objetivo_aprendizaje_id', $planificados)
                ->distinct()->pluck('objetivo_aprendizaje_id');
            $articulados = $articulados->merge($planificados);

            $total = $oaNivel->count();
            $filas[] = [
                'curso_id' => $curso->id,
                'curso' => $curso->nombre,
                'nivel' => $curso->nivel,
                'color' => self::color($curso->nivel),
                'oa_nivel' => $total,
                'planificados' => $planificados->count(),
                'trabajados' => $trabajados->count(),
                'evaluados' => $evaluados->count(),
                'pendientes' => max(0, $total - $trabajados->count()),
                'cobertura' => $total ? (int) round(100 * $trabajados->count() / $total) : 0,
            ];
        }

        $planes = PlanificacionMultigrado::where('anio', $anio)
            ->when($asignaturaId, fn ($q) => $q->where('asignatura_id', $asignaturaId))
            ->whereHas('niveles', fn ($q) => $q->whereIn('curso_id', $cursos->pluck('id')));

        return [
            'filas' => $filas,
            'planificaciones' => (clone $planes)->count(),
            'publicadas' => (clone $planes)->where('estado', 'publicada')->count(),
            'articulados' => $articulados->unique()->count(),
            'pendientes' => array_sum(array_column($filas, 'pendientes')),
        ];
    }
}

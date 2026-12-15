<?php

namespace App\Support;

use App\Models\AlertaBienestar;
use App\Models\Anotacion;
use App\Models\Curso;
use App\Models\DiagnosticoSocioemocional;
use App\Models\LibretaEntrada;
use App\Models\Matricula;
use App\Models\NivelMultigrado;
use App\Models\PaseInspectoria;
use App\Models\PieCaso;
use App\Models\Planificacion;
use App\Models\SesionSocioemocional;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Compila TODO el libro de clases de un curso (asistencia, leccionario, calificaciones,
 * PIE, formación socioemocional, entrevistas y comunicaciones) en secciones con un
 * formato común. Lo usan la vista hojeable y el PDF, que así muestran exactamente lo
 * mismo; el PDF es el respaldo que se firma.
 *
 * Sección: ['clave', 'titulo', 'pestana', 'resumen' => [[k, v]], 'nota', 'modo' => pares|continuo,
 *           'tablas' => [['titulo', 'columnas' => [[label, align]], 'filas' => [[celda…]]]]]
 * Celda: texto, o ['t' => texto, 'c' => rojo|verde|ambar|gris] para destacar.
 * "pares": tabla[0] en la hoja izquierda y tabla[1] en la derecha, con las mismas filas.
 * "continuo": una tabla que sigue de hoja en hoja.
 */
class LibroCurso
{
    private const MESES = [3 => 'Mar', 4 => 'Abr', 5 => 'May', 6 => 'Jun', 7 => 'Jul', 8 => 'Ago', 9 => 'Sep', 10 => 'Oct', 11 => 'Nov', 12 => 'Dic', 1 => 'Ene', 2 => 'Feb'];

    private Collection $nomina;

    public function __construct(private Curso $curso, private User $user)
    {
        // Nómina completa (retirados incluidos: el libro conserva su registro)
        $this->nomina = $curso->matriculas->sortBy('numero_lista')->values();
    }

    /** @return array<int, array<string, mixed>> */
    public function secciones(): array
    {
        return array_values(array_filter([
            $this->asistenciaMensual(),
            $this->asistencia(),
            $this->leccionario(),
            $this->planificaciones(),
            $this->resumenNotas(),
            ...$this->notasPorAsignatura(),
            $this->pie(),
            $this->sesionesSocioemocionales(),
            $this->bienestar(),
            $this->anotaciones(),
            $this->inspectoria(),
            $this->entrevistas(),
        ]));
    }

    /** Firmas del cierre y huella (SHA-256) del contenido, para verificar el respaldo. */
    public function firmas(array $secciones): array
    {
        $jefe = $this->curso->profesorJefe?->name;

        return [
            'firmantes' => [
                ['cargo' => 'Profesor(a) jefe', 'nombre' => $jefe],
                ['cargo' => 'Jefe(a) de UTP', 'nombre' => $this->primeroConRol('UTP')],
                ['cargo' => 'Director(a)', 'nombre' => $this->primeroConRol('Dirección')],
            ],
            'hash' => hash('sha256', json_encode([
                'curso' => [$this->curso->id, $this->curso->nombre, $this->curso->anio],
                'nomina' => $this->nomina->map(fn ($m) => [$m->numero_lista, $m->estudiante?->run, $m->estado])->all(),
                'secciones' => $secciones,
            ], JSON_UNESCAPED_UNICODE)),
        ];
    }

    // ── Asistencia ─────────────────────────────────────────────

    private const NOMBRES_MES = [1 => 'Enero', 2 => 'Febrero', 3 => 'Marzo', 4 => 'Abril', 5 => 'Mayo', 6 => 'Junio', 7 => 'Julio', 8 => 'Agosto', 9 => 'Septiembre', 10 => 'Octubre', 11 => 'Noviembre', 12 => 'Diciembre'];

    /** Inicial del día (Carbon::dayOfWeek: 0 = domingo), como el encabezado del libro físico. */
    private const LETRAS_DIA = ['D', 'L', 'M', 'W', 'J', 'V', 'S'];

    /**
     * Hoja de asistencia del libro físico: a la izquierda la "Nómina para registro de asistencia
     * diaria" y a la derecha la "Asistencia mensual (control de subvenciones)" con los días 1–31,
     * el total mensual de cada estudiante y los totales diarios (asistentes, inasistentes, matrícula).
     *
     * Marca por día: p = presente, a = presente con atraso, x = ausente, '' = no lectivo o sin matrícula ese día.
     * Día lectivo = día hábil con lista tomada o marcas RFID en el curso (Student360).
     */
    private function asistenciaMensual(): array
    {
        $anio = $this->curso->anio;
        $diario = Student360::diario($this->curso->id, $anio);

        // Marzo hasta el mes actual (todo el año si ya pasó) y cualquier otro mes con registros
        $hoy = now();
        $hasta = $anio < $hoy->year ? 12 : ($anio > $hoy->year ? 3 : max(3, $hoy->month));
        $meses = collect(range(3, $hasta))
            ->merge(collect(array_keys($diario))->map(fn ($d) => (int) substr($d, 5, 2)))
            ->unique()->sort()->values();

        // Matriculado ese día: ya ingresó y no se ha retirado (un retiro sin fecha no cuenta en ningún día)
        $vigente = fn (Matricula $m, string $fecha) => (! $m->fecha_matricula || $m->fecha_matricula->format('Y-m-d') <= $fecha)
            && ($m->fecha_retiro ? $m->fecha_retiro->format('Y-m-d') > $fecha : $m->estado === 'activa');

        $hojas = $meses->map(function (int $mes) use ($anio, $diario, $vigente) {
            $dias = [];
            for ($d = 1, $n = Carbon::create($anio, $mes, 1)->daysInMonth; $d <= $n; $d++) {
                $c = Carbon::create($anio, $mes, $d);
                $fecha = $c->format('Y-m-d');
                $dias[] = ['d' => $d, 'fecha' => $fecha, 'letra' => self::LETRAS_DIA[$c->dayOfWeek],
                    'tipo' => isset($diario[$fecha]) ? 'lectivo' : ($c->isWeekend() ? 'finde' : 'habil')];
            }

            $totales = ['asist' => [], 'inasist' => [], 'matric' => []];
            $filas = $this->nomina->map(function (Matricula $m) use ($dias, $diario, $vigente, &$totales) {
                $marcas = [];
                foreach ($dias as $i => $dia) {
                    if ($dia['tipo'] !== 'lectivo' || ! $vigente($m, $dia['fecha'])) {
                        $marcas[] = '';

                        continue;
                    }
                    $estado = $diario[$dia['fecha']][$m->estudiante_id] ?? null;
                    $marcas[] = $estado === 'atraso' ? 'a' : ($estado ? 'p' : 'x');
                    $k = $estado ? 'asist' : 'inasist';
                    $totales[$k][$i] = ($totales[$k][$i] ?? 0) + 1;
                    $totales['matric'][$i] = ($totales['matric'][$i] ?? 0) + 1;
                }
                $asist = count(array_filter($marcas, fn ($x) => $x === 'p' || $x === 'a'));
                $inasist = count(array_keys($marcas, 'x', true));

                return ['n' => $m->numero_lista, 'marcas' => $marcas, 'asist' => $asist, 'inasist' => $inasist, 'dias' => $asist + $inasist];
            })->values();

            // Totales diarios solo en días lectivos (null = celda vacía)
            $porDia = fn (string $k) => array_map(fn ($dia, $i) => $dia['tipo'] === 'lectivo' ? ($totales[$k][$i] ?? 0) : null, $dias, array_keys($dias));

            return [
                'mes' => $mes,
                'nombre' => self::NOMBRES_MES[$mes],
                'dias' => array_map(fn ($d) => ['d' => $d['d'], 'letra' => $d['letra'], 'tipo' => $d['tipo']], $dias),
                'lectivos' => count(array_filter($dias, fn ($d) => $d['tipo'] === 'lectivo')),
                'filas' => $filas->all(),
                'totales' => [
                    'asist' => $porDia('asist'), 'inasist' => $porDia('inasist'), 'matric' => $porDia('matric'),
                    'suma_asist' => $filas->sum('asist'), 'suma_inasist' => $filas->sum('inasist'), 'suma_matric' => $filas->sum('dias'),
                ],
            ];
        });

        $conDias = $hojas->sum('totales.suma_matric');

        return [
            'clave' => 'asistencia',
            'titulo' => 'Asistencia mensual',
            'pestana' => 'ASIST.',
            'resumen' => [
                ['Meses del registro', $hojas->count()],
                ['Días lectivos registrados', $hojas->sum('lectivos')],
                ['Asistencias / inasistencias', $hojas->sum('totales.suma_asist').' / '.$hojas->sum('totales.suma_inasist')],
                ['Asistencia media del curso', $conDias ? $this->pct($hojas->sum('totales.suma_asist') * 100 / $conDias) : '—'],
            ],
            'nota' => '• presente · • ámbar: presente con atraso · X ausente. Asistencia tomada por el curso; en los días sin lista, según las marcas de los lectores de acceso (primera entrada del día). La asistencia oficial la valida el establecimiento.',
            'modo' => 'asistencia',
            'nomina' => $this->nomina->map(function (Matricula $m) {
                $e = $m->estudiante;

                return [
                    'n' => $m->numero_lista,
                    'matricula' => $m->id,
                    'ingreso' => $m->fecha_matricula?->format('d/m'),
                    'retiro' => $m->fecha_retiro?->format('d/m'),
                    'apellidos' => $e ? trim("{$e->apellido_paterno} {$e->apellido_materno}") : '—',
                    'nombres' => $e?->nombres ?? '—',
                    'sexo' => $e?->sexo,
                    'run' => $this->run($e?->run),
                    'nacimiento' => $e?->fecha_nacimiento?->format('d/m/y'),
                    'domicilio' => $e?->direccion,
                    'activa' => $m->estado === 'activa',
                ];
            })->all(),
            'meses' => $hojas->all(),
            'tablas' => [],
        ];
    }

    /** Resumen anual de asistencia (porcentaje del año y de cada mes por estudiante). */
    private function asistencia(): array
    {
        $anio = $this->curso->anio;
        $anual = Student360::asistencia($this->nomina, $anio);
        $porEstudiante = $this->nomina->mapWithKeys(fn ($m) => [$m->estudiante_id => collect(Student360::mensual($m->estudiante_id, $this->curso->id, $anio))->keyBy('mes')]);
        $meses = collect(self::MESES)->keys()->filter(fn ($mes) => $porEstudiante->contains(fn ($c) => $c->has($mes)))->values();
        $lectivos = collect($anual)->max('lectivos') ?? 0;

        $izq = $this->nomina->map(function ($m) use ($anual) {
            $a = $anual[$m->estudiante_id] ?? null;
            $p = $a['porcentaje'] ?? null;

            return [
                $m->numero_lista,
                $this->nombre($m),
                $a ? "{$a['dias']}/{$a['lectivos']}" : '—',
                $p === null ? '—' : ['t' => $this->pct($p), 'c' => $p < Student360::ASISTENCIA_PROMOCION ? 'rojo' : ($p < Student360::ASISTENCIA_RIESGO ? 'ambar' : 'verde')],
                $a['atrasos'] ?? 0,
                $m->estado !== 'activa' ? ['t' => ucfirst($m->estado), 'c' => 'gris'] : ($p !== null && $p < Student360::ASISTENCIA_PROMOCION ? ['t' => 'Bajo 85 %', 'c' => 'rojo'] : 'Regular'),
            ];
        });
        $der = $this->nomina->map(fn ($m) => [$m->numero_lista, ...$meses->map(function ($mes) use ($porEstudiante, $m) {
            $fila = $porEstudiante[$m->estudiante_id]->get($mes);

            return $fila && $fila['porcentaje'] !== null ? $this->pct($fila['porcentaje']) : '—';
        })->all()]);

        $activos = collect($anual)->only($this->nomina->where('estado', 'activa')->pluck('estudiante_id')->all());
        $conDato = $activos->whereNotNull('porcentaje');

        return [
            'clave' => 'asistencia-anual',
            'titulo' => 'Asistencia · resumen anual',
            'pestana' => null,
            'resumen' => [
                ['Días lectivos registrados', $lectivos],
                ['Asistencia promedio del curso', $conDato->count() ? $this->pct($conDato->avg('porcentaje')) : '—'],
                ['Estudiantes bajo 85 %', $conDato->where('porcentaje', '<', Student360::ASISTENCIA_PROMOCION)->count()],
                ['Atrasos del año', $activos->sum('atrasos')],
            ],
            'nota' => 'Asistencia tomada por el curso; en los días sin lista, según las marcas de los lectores de acceso (primera entrada del día). La asistencia oficial la valida el establecimiento.',
            'modo' => 'pares',
            'tablas' => [
                ['titulo' => 'Asistencia anual', 'columnas' => [['N°', 'c'], ['Estudiante', 'l'], ['Días', 'c'], ['%', 'c'], ['Atrasos', 'c'], ['Situación', 'l']], 'filas' => $izq->all()],
                ['titulo' => 'Asistencia mensual (%)', 'columnas' => [['N°', 'c'], ...$meses->map(fn ($mes) => [self::MESES[$mes], 'c'])->all()], 'filas' => $der->all()],
            ],
        ];
    }

    // ── Leccionario (registro de clases) ───────────────────────

    private function leccionario(): array
    {
        $clases = Planificacion::whereHas('asignacion', fn ($q) => $q->where('curso_id', $this->curso->id))
            ->whereYear('fecha', $this->curso->anio)
            ->where('estado', '!=', 'borrador')
            ->with(['asignacion.asignatura:id,nombre,codigo', 'docente:id,name', 'objetivo:id,codigo'])
            ->orderBy('fecha')->orderBy('hora_inicio')
            ->get();

        return [
            'clave' => 'leccionario',
            'titulo' => 'Leccionario · registro de clases',
            'pestana' => 'LECCION.',
            'resumen' => [
                ['Clases registradas', $clases->count()],
                ['Realizadas', $clases->where('estado', 'realizada')->count()],
                ['Planificadas (por realizar)', $clases->where('estado', 'planificada')->count()],
                ['Con OA declarado', $clases->whereNotNull('objetivo_aprendizaje_id')->count()],
            ],
            'nota' => 'Contenidos y actividades de cada clase según la planificación docente, con el OA trabajado.',
            'modo' => 'continuo',
            'tablas' => [[
                'titulo' => 'Clases del año',
                'columnas' => [['Fecha', 'c'], ['Hora', 'c'], ['Asignatura', 'l'], ['OA', 'c'], ['Contenido / actividad', 'l'], ['Docente', 'l'], ['Estado', 'c']],
                'filas' => $clases->map(fn (Planificacion $p) => [
                    $p->fecha?->format('d-m'),
                    $p->hora_inicio ? substr($p->hora_inicio, 0, 5) : '—',
                    $p->asignacion?->asignatura?->nombre ?? '—',
                    $p->objetivo?->codigo ?? '—',
                    $p->titulo,
                    $p->docente?->name ?? '—',
                    $p->estado === 'realizada' ? ['t' => 'Realizada', 'c' => 'verde'] : ['t' => 'Planificada', 'c' => 'ambar'],
                ])->all(),
            ]],
        ];
    }

    // ── Planificación de clases (detalle) ──────────────────────

    /**
     * Detalle de cada clase planificada del curso (inicio, desarrollo, cierre, evidencia), más
     * las planificaciones multigrado que incluyen al curso y aún no se registran en el libro
     * (al registrarse pasan a ser clases del leccionario y aparecen arriba).
     */
    private function planificaciones(): array
    {
        $clases = Planificacion::whereHas('asignacion', fn ($q) => $q->where('curso_id', $this->curso->id))
            ->whereYear('fecha', $this->curso->anio)
            ->where('estado', '!=', 'borrador')
            ->with(['asignacion.asignatura:id,nombre', 'objetivo:id,codigo'])
            ->get();

        $multigrado = NivelMultigrado::where('curso_id', $this->curso->id)
            ->whereHas('planificacion', fn ($q) => $q->where('anio', $this->curso->anio)
                ->whereIn('estado', ['enviada', 'observada', 'aprobada']))
            ->with('planificacion.asignatura:id,nombre', 'planificacion.niveles:id,planificacion_id,nivel')
            ->get();

        $estado = fn (string $e) => match ($e) {
            'realizada' => ['t' => 'Realizada', 'c' => 'verde'],
            'aprobada' => ['t' => 'Aprobada UTP', 'c' => 'verde'],
            'observada' => ['t' => 'Observada', 'c' => 'rojo'],
            'enviada' => ['t' => 'En revisión', 'c' => 'ambar'],
            default => ['t' => 'Planificada', 'c' => 'ambar'],
        };
        $texto = fn (?string $t) => $t ? Str::limit(trim(preg_replace('/\s+/', ' ', $t)), 260) : '—';

        $filas = $clases->map(fn (Planificacion $p) => [
            'orden' => $p->fecha?->format('Y-m-d').' '.$p->hora_inicio,
            'fila' => [
                $p->fecha?->format('d-m'),
                ($p->asignacion?->asignatura?->nombre ?? '—').' · '.($p->objetivo?->codigo ?? 'sin OA'),
                $p->titulo.($p->evidencia ? " · Evidencia: {$p->evidencia}" : ''),
                $texto($p->inicio), $texto($p->desarrollo), $texto($p->cierre),
                $estado($p->estado),
            ],
        ])->concat($multigrado->map(function (NivelMultigrado $n) use ($estado, $texto) {
            $m = $n->planificacion;
            $niveles = $m->niveles->pluck('nivel')->implode(' + ');

            return [
                'orden' => $m->fecha?->format('Y-m-d').' '.$m->hora_inicio,
                'fila' => [
                    $m->fecha?->format('d-m'),
                    ($m->asignatura?->nombre ?? '—').' · '.($n->oa_codigo ?? 'sin OA'),
                    "Multigrado ({$niveles}): {$m->tema}".($n->evidencia ? " · Evidencia: {$n->evidencia}" : ''),
                    $texto($m->inicio),
                    $texto(trim(($m->desarrollo ? $m->desarrollo.' ' : '')."Actividad del curso: {$n->actividad}")),
                    $texto($m->cierre),
                    $estado($m->estado),
                ],
            ];
        }))->sortBy('orden')->pluck('fila')->values();

        return [
            'clave' => 'planificaciones',
            // Filas altas (texto de inicio/desarrollo/cierre): [primera hoja, siguientes] en la vista hojeable
            'filas_hoja' => [2, 3],
            'titulo' => 'Planificación de clases',
            'pestana' => 'PLANIF.',
            'resumen' => [
                ['Clases planificadas', $clases->count()],
                ['Por realizar', $clases->where('estado', 'planificada')->count()],
                ['Multigrado (sin registrar)', $multigrado->count()],
                ['Con OA declarado', $clases->whereNotNull('objetivo_aprendizaje_id')->count() + $multigrado->whereNotNull('objetivo_aprendizaje_id')->count()],
            ],
            'nota' => 'Inicio, desarrollo y cierre de cada clase según la planificación docente. Las planificaciones multigrado aparecen aquí hasta que se registran en el libro.',
            'modo' => 'continuo',
            'tablas' => [[
                'titulo' => 'Planificaciones del año',
                'columnas' => [['Fecha', 'c'], ['Asignatura · OA', 'l'], ['Clase y evidencia', 'l'], ['Inicio', 'l'], ['Desarrollo', 'l'], ['Cierre', 'l'], ['Estado', 'c']],
                'filas' => $filas->all(),
            ]],
        ];
    }

    // ── Calificaciones ─────────────────────────────────────────

    /** Planillas de notas del curso (App\Support\PlanillaNotas), una por asignatura con evaluaciones. */
    private function calificaciones(): Collection
    {
        return once(fn () => PlanillaNotas::delCurso($this->curso->id));
    }

    private function resumenNotas(): ?array
    {
        $planillas = $this->calificaciones();
        if ($planillas->isEmpty()) {
            return null;
        }

        $promedios = $this->nomina->mapWithKeys(fn ($m) => [$m->estudiante_id => $planillas->map(
            fn (PlanillaNotas $p) => $p->promedios($m->estudiante_id)['final']
        )]);

        return [
            'clave' => 'notas',
            'titulo' => 'Calificaciones · resumen del año',
            'pestana' => 'NOTAS',
            'resumen' => [
                ['Asignaturas con notas', $planillas->count()],
                ['Evaluaciones registradas', $planillas->sum(fn ($p) => $p->columnas()->count())],
                ['Promedio del curso', $this->nota(EscalaNotas::promedio($promedios->map(fn ($p) => EscalaNotas::promedio($p->filter()))->filter()))],
            ],
            'nota' => 'Escala 1,0 a 7,0. Promedio anual de cada asignatura = promedio de sus períodos (semestres o trimestres, según el régimen del colegio); promedio general = promedio de los promedios por asignatura (App\Support\PlanillaNotas).',
            'modo' => 'pares',
            'tablas' => [
                [
                    'titulo' => 'Promedio anual por asignatura',
                    'columnas' => [['N°', 'c'], ['Estudiante', 'l'], ...$planillas->map(fn ($p) => [$p->asignacion->asignatura->codigo, 'c'])->values()->all()],
                    'filas' => $this->nomina->map(fn ($m) => [$m->numero_lista, $this->nombre($m), ...$promedios[$m->estudiante_id]->map(fn ($p) => $this->celdaNota($p))->values()->all()])->all(),
                ],
                [
                    'titulo' => 'Promedio general',
                    'columnas' => [['N°', 'c'], ['Promedio', 'c'], ['Bajo 4,0', 'c'], ['Situación', 'l']],
                    'filas' => $this->nomina->map(function ($m) use ($promedios) {
                        $p = $promedios[$m->estudiante_id]->filter();
                        $general = EscalaNotas::promedio($p);
                        $bajo = $p->filter(fn ($n) => $n < EscalaNotas::NOTA_APROBACION)->count();

                        return [$m->numero_lista, $this->celdaNota($general), $bajo ?: '—',
                            $m->estado !== 'activa' ? ['t' => ucfirst($m->estado), 'c' => 'gris'] : ($general === null ? '—' : ($bajo ? ['t' => "{$bajo} asignatura(s) bajo 4,0", 'c' => 'rojo'] : ['t' => 'Al día', 'c' => 'verde']))];
                    })->all(),
                ],
            ],
        ];
    }

    /** Hoja "Evaluaciones" de cada asignatura, como el libro físico: N1…Nn a la izquierda, promedios a la derecha. */
    private function notasPorAsignatura(): array
    {
        return $this->calificaciones()->map(function (PlanillaNotas $p) {
            $cols = $p->columnas();
            $asig = $p->asignacion->asignatura;

            return [
                'clave' => 'notas-'.$asig->codigo,
                'titulo' => "Calificaciones · {$asig->nombre}",
                'pestana' => null,
                'resumen' => $cols->map(fn ($c, $k) => ['N'.($k + 1), $c['nombre']
                    .($c['fecha'] ? ' · '.date('d-m', strtotime($c['fecha'])) : '')
                    .' · '.$p->periodos()[$c['periodo']]['corto']
                    .($c['coeficiente'] > 1 ? " · coef. {$c['coeficiente']}" : '')
                    .($c['promedia'] ? '' : ' · no promedia')
                    .($c['oa'] ? " · {$c['oa']}" : '')])->values()->all(),
                'nota' => null,
                'modo' => 'pares',
                'tablas' => [
                    [
                        'titulo' => 'Notas por evaluación',
                        'columnas' => [['N°', 'c'], ['Estudiante', 'l'], ...$cols->map(fn ($c, $k) => ['N'.($k + 1), 'c'])->values()->all()],
                        'filas' => $this->nomina->map(fn ($m) => [$m->numero_lista, $this->nombre($m),
                            ...$cols->map(fn ($c) => $this->celdaNota($p->nota($m->estudiante_id, $c['clave'])))->values()->all()])->all(),
                    ],
                    [
                        'titulo' => 'Promedios',
                        'columnas' => [['N°', 'c'], ...array_map(fn ($per) => [$per['corto'], 'c'], array_values($p->periodos())), ['Anual', 'c']],
                        'filas' => $this->nomina->map(function ($m) use ($p) {
                            $pr = $p->promedios($m->estudiante_id);

                            return [$m->numero_lista, ...array_map(fn ($n) => $this->celdaNota($n), array_values($pr['periodos'])), $this->celdaNota($pr['final'])];
                        })->all(),
                    ],
                ],
            ];
        })->values()->all();
    }

    // ── PIE ────────────────────────────────────────────────────

    private function pie(): array
    {
        $casos = PieCaso::where('anio', $this->curso->anio)
            ->whereIn('estudiante_id', $this->nomina->pluck('estudiante_id'))
            ->with('responsable:id,name')->get()->keyBy('estudiante_id');
        $puedeVer = $this->user->tienePermiso(Permisos::de('pie', Permisos::VER));

        $filas = $puedeVer
            ? $this->nomina->filter(fn ($m) => $casos->has($m->estudiante_id))->map(function ($m) use ($casos) {
                $c = $casos[$m->estudiante_id];

                return [$m->numero_lista, $this->nombre($m), $c->diagnostico, ucfirst($c->tipo_nee ?? '—'),
                    implode(', ', $c->apoyos ?? []) ?: '—', $c->horas_semanales ?: '—', $c->responsable?->name ?? '—',
                    Pie::ESTADOS[$c->estado] ?? $c->estado];
            })->values()->all()
            : [];

        return [
            'clave' => 'pie',
            'titulo' => 'Programa de Integración Escolar (PIE)',
            'pestana' => 'PIE',
            'resumen' => [
                ['Estudiantes en PIE', $casos->count()],
                ['NEE transitorias', $casos->where('tipo_nee', Pie::TRANSITORIA)->count()],
                ['NEE permanentes', $casos->where('tipo_nee', Pie::PERMANENTE)->count()],
            ],
            'nota' => $puedeVer
                ? 'Registro de estudiantes con NEE, apoyos y responsables (Decreto 170). Información sensible: solo para el equipo de aula y PIE.'
                : 'Detalle reservado al equipo PIE (permiso pie.ver). Se informa solo la cantidad de estudiantes.',
            'modo' => 'continuo',
            'tablas' => [[
                'titulo' => 'Estudiantes del programa',
                'columnas' => [['N°', 'c'], ['Estudiante', 'l'], ['Diagnóstico', 'l'], ['NEE', 'c'], ['Apoyos', 'l'], ['Hrs.', 'c'], ['Responsable', 'l'], ['Estado', 'c']],
                'filas' => $filas,
            ]],
        ];
    }

    // ── Formación socioemocional ──────────────────────────────

    private function sesionesSocioemocionales(): array
    {
        $sesiones = SesionSocioemocional::where('curso_id', $this->curso->id)->with('responsable:id,name')->orderBy('fecha')->get();
        $diagnosticos = DiagnosticoSocioemocional::where('curso_id', $this->curso->id)->where('anio', $this->curso->anio)->get();
        $competencias = array_keys(Socioemocional::COMPETENCIAS);

        $resumen = [['Sesiones del año', $sesiones->count()], ['Realizadas', $sesiones->where('estado', 'realizada')->count()]];
        foreach (Socioemocional::PERIODOS as $periodo => $nombre) {
            $del = $diagnosticos->where('periodo', $periodo);
            if ($del->isNotEmpty()) {
                $resumen[] = ["{$nombre} ({$del->count()} est.)", collect($competencias)
                    ->map(fn ($c) => Socioemocional::COMPETENCIAS[$c][0].' '.(Socioemocional::promedio($del->pluck($c)->filter(fn ($v) => $v !== null)) ?? '—').'%')
                    ->implode(' · ')];
            }
        }

        return [
            'clave' => 'socioemocional',
            'titulo' => 'Formación socioemocional',
            'pestana' => 'SOCIOEMOC.',
            'resumen' => $resumen,
            'nota' => 'Sesiones del plan socioemocional del curso y logro promedio del diagnóstico por competencia (CASEL).',
            'modo' => 'continuo',
            'tablas' => [[
                'titulo' => 'Sesiones y talleres',
                'columnas' => [['Fecha', 'c'], ['Sesión', 'l'], ['Tipo', 'l'], ['Competencia', 'l'], ['Responsable', 'l'], ['Estado', 'c']],
                'filas' => $sesiones->map(fn (SesionSocioemocional $s) => [
                    $s->fecha?->format('d-m'), $s->titulo, $s->tipo, Socioemocional::COMPETENCIAS[$s->competencia][0] ?? $s->competencia,
                    $s->responsable?->name ?? '—', Socioemocional::ESTADOS_SESION[$s->estado] ?? $s->estado,
                ])->all(),
            ]],
        ];
    }

    /** Alertas de bienestar / protocolo DEC: detalle solo con "emocional.ver" (sin la descripción del episodio). */
    private function bienestar(): array
    {
        $alertas = AlertaBienestar::where('anio', $this->curso->anio)
            ->whereIn('estudiante_id', $this->nomina->pluck('estudiante_id'))
            ->with('responsable:id,name')->orderBy('fecha')->get();
        $puedeVer = $this->user->tienePermiso(Permisos::de('emocional', Permisos::VER));
        $lista = $this->nomina->keyBy('estudiante_id');

        return [
            'clave' => 'bienestar',
            'titulo' => 'Bienestar y protocolo DEC',
            'pestana' => null,
            'resumen' => [
                ['Alertas del año', $alertas->count()],
                ['Abiertas', $alertas->whereIn('estado', Socioemocional::ABIERTAS)->count()],
                ['Con familia contactada', $alertas->where('familia_contactada', true)->count()],
            ],
            'nota' => $puedeVer
                ? 'Seguimiento individual de bienestar. No se incluye la descripción de los episodios (dato sensible); el detalle está en el módulo de Educación emocional.'
                : 'Detalle reservado al equipo de convivencia y bienestar (permiso emocional.ver). Se informan solo los totales.',
            'modo' => 'continuo',
            'tablas' => [[
                'titulo' => 'Alertas de bienestar',
                'columnas' => [['Fecha', 'c'], ['N°', 'c'], ['Estudiante', 'l'], ['Tipo', 'l'], ['Intensidad', 'c'], ['Responsable', 'l'], ['Estado', 'c']],
                'filas' => $puedeVer ? $alertas->map(fn (AlertaBienestar $a) => [
                    $a->fecha?->format('d-m'), $lista[$a->estudiante_id]->numero_lista ?? '—',
                    $lista->has($a->estudiante_id) ? $this->nombre($lista[$a->estudiante_id]) : '—',
                    Socioemocional::TIPOS_ALERTA[$a->tipo] ?? $a->tipo, ucfirst($a->intensidad), $a->responsable?->name ?? '—',
                    in_array($a->estado, Socioemocional::ABIERTAS, true) ? ['t' => Socioemocional::ESTADOS_ALERTA[$a->estado] ?? $a->estado, 'c' => 'ambar'] : ['t' => 'Cerrada', 'c' => 'gris'],
                ])->all() : [],
            ]],
        ];
    }

    // ── Anotaciones (hoja de vida) ─────────────────────────────

    /** Anotaciones positivas y negativas del año, con el balance por estudiante. */
    private function anotaciones(): array
    {
        $anotaciones = Anotacion::where('curso_id', $this->curso->id)
            ->with(['asignatura:id,nombre', 'autor:id,name'])
            ->orderBy('fecha')->orderBy('id')->get();
        $lista = $this->nomina->keyBy('estudiante_id');
        $negativas = $anotaciones->where('tipo', 'negativa');

        return [
            'clave' => 'anotaciones',
            'titulo' => 'Anotaciones · hoja de vida',
            'pestana' => 'ANOTAC.',
            'resumen' => [
                ['Anotaciones positivas', $anotaciones->where('tipo', 'positiva')->count()],
                ['Anotaciones negativas', $negativas->count()],
                ['Faltas graves o gravísimas', $negativas->whereIn('gravedad', ['grave', 'gravisima'])->count()],
                ['Estudiantes con anotaciones', $anotaciones->pluck('estudiante_id')->unique()->count()],
            ],
            'nota' => 'Observaciones registradas por docentes y equipo directivo. Las negativas indican su gravedad según el Reglamento Interno.',
            'modo' => 'continuo',
            'tablas' => [[
                'titulo' => 'Registro de anotaciones',
                'columnas' => [['Fecha', 'c'], ['N°', 'c'], ['Estudiante', 'l'], ['Tipo', 'c'], ['Categoría', 'l'], ['Asignatura', 'l'], ['Observación', 'l'], ['Registra', 'l']],
                'filas' => $anotaciones->map(fn (Anotacion $a) => [
                    $a->fecha?->format('d-m'), $lista[$a->estudiante_id]->numero_lista ?? '—',
                    $lista->has($a->estudiante_id) ? $this->nombre($lista[$a->estudiante_id]) : '—',
                    $a->tipo === 'positiva'
                        ? ['t' => 'Positiva', 'c' => 'verde']
                        : ['t' => 'Negativa'.($a->gravedad ? ' · '.(Anotaciones::GRAVEDADES[$a->gravedad] ?? $a->gravedad) : ''), 'c' => $a->gravedad === 'leve' ? 'ambar' : 'rojo'],
                    Anotaciones::categoria($a->tipo, $a->categoria) ?? '—',
                    $a->asignatura?->nombre ?? '—',
                    Str::limit(trim(preg_replace('/\s+/', ' ', $a->descripcion)), 260),
                    $a->autor?->name ?? '—',
                ])->all(),
            ]],
        ];
    }

    /** Registro diario de Inspectoría: ingresos y salidas autorizados (los anulados quedan a la vista, no suman). */
    private function inspectoria(): array
    {
        $pases = PaseInspectoria::where('curso_id', $this->curso->id)
            ->with('autorizadoPor:id,name')->orderBy('fecha')->orderBy('hora')->orderBy('id')->get();
        $vigentes = $pases->whereNull('anulado_en');
        $ingresos = $vigentes->where('tipo', Inspectoria::INGRESO);
        $salidas = $vigentes->where('tipo', Inspectoria::SALIDA);
        $lista = $this->nomina->keyBy('estudiante_id');

        return [
            'clave' => 'inspectoria',
            'titulo' => 'Inspectoría · ingresos y salidas autorizados',
            'pestana' => 'INSPECT.',
            'resumen' => [
                ['Ingresos autorizados', $ingresos->count()],
                ['Ingresos justificados', $ingresos->where('justificado', true)->count()],
                ['Salidas autorizadas', $salidas->count()],
                ['Salidas con regreso', $salidas->whereNotNull('hora_regreso')->count()],
            ],
            'nota' => 'Ingresos fuera de horario y salidas durante la jornada autorizados por Inspectoría. No modifica la asistencia.',
            'filas_hoja' => [7, 11],
            'modo' => 'continuo',
            'tablas' => [[
                'titulo' => 'Registro diario',
                'columnas' => [['Fecha', 'c'], ['Hora', 'c'], ['N°', 'c'], ['Estudiante', 'l'], ['Tipo', 'c'], ['Motivo', 'l'], ['Retira / regreso', 'l'], ['Autoriza', 'l']],
                'filas' => $pases->map(fn (PaseInspectoria $p) => [
                    $p->fecha->format('d-m'), $p->hora, $lista[$p->estudiante_id]->numero_lista ?? '—',
                    $lista->has($p->estudiante_id) ? $this->nombre($lista[$p->estudiante_id]) : '—',
                    $p->anulado_en
                        ? ['t' => Inspectoria::TIPOS[$p->tipo].' · anulada', 'c' => 'gris']
                        : ['t' => Inspectoria::TIPOS[$p->tipo].($p->justificado ? ' · justificado' : ''), 'c' => $p->tipo === Inspectoria::SALIDA ? 'ambar' : 'verde'],
                    Str::limit(Inspectoria::motivo($p->tipo, $p->motivo).($p->observacion ? ': '.trim(preg_replace('/\s+/', ' ', $p->observacion)) : ''), 160),
                    $p->tipo === Inspectoria::INGRESO ? '—' : implode(' · ', array_filter([
                        $p->retira_nombre,
                        $p->retira_relacion === Inspectoria::SOLO ? 'Se retira solo(a)' : (Inspectoria::RELACIONES[$p->retira_relacion] ?? null),
                        $p->hora_regreso ? "Regresa {$p->hora_regreso}" : null,
                    ])),
                    $p->autorizadoPor?->name ?? '—',
                ])->all(),
            ]],
        ];
    }

    // ── Entrevistas y comunicaciones (libreta) ────────────────

    private function entrevistas(): array
    {
        $entradas = LibretaEntrada::whereIn('estudiante_id', $this->nomina->pluck('estudiante_id'))
            ->whereYear('created_at', $this->curso->anio)
            ->with(['autor:id,name', 'respondidoPor:id,name'])->orderBy('created_at')->get();
        $lista = $this->nomina->keyBy('estudiante_id');

        return [
            'clave' => 'entrevistas',
            'titulo' => 'Entrevistas, citaciones y comunicaciones',
            'pestana' => 'ENTREV.',
            'resumen' => [
                ['Citaciones / entrevistas', $entradas->where('tipo', 'citacion')->count()],
                ['Justificaciones de la familia', $entradas->where('tipo', 'justificacion')->count()],
                ['Retiros anticipados avisados', $entradas->where('tipo', 'retiro')->count()],
                ['Acuerdos firmados', $entradas->where('tipo', 'acuerdo')->whereNotNull('respuesta')->count()],
            ],
            'nota' => 'Registro de la Libreta del Estudiante: emisor, fecha y respuesta o firma de la familia.',
            'modo' => 'continuo',
            'tablas' => [[
                'titulo' => 'Registro del año',
                'columnas' => [['Fecha', 'c'], ['N°', 'c'], ['Estudiante', 'l'], ['Tipo', 'l'], ['Asunto', 'l'], ['Emisor', 'l'], ['Respuesta / firma', 'l']],
                'filas' => $entradas->map(fn (LibretaEntrada $e) => [
                    $e->created_at?->format('d-m'), $lista[$e->estudiante_id]->numero_lista ?? '—',
                    $lista->has($e->estudiante_id) ? $this->nombre($lista[$e->estudiante_id]) : '—',
                    Libreta::TIPOS[$e->tipo][0] ?? $e->tipo, $e->asunto, $e->autor?->name ?? '—',
                    $e->respuesta
                        ? ['t' => (Libreta::respuestas($e->tipo)[$e->respuesta] ?? 'Lectura confirmada').' · '.($e->respondidoPor?->name ?? ''), 'c' => in_array($e->respuesta, ['no_asistira', 'no_autoriza'], true) ? 'rojo' : 'verde']
                        : ($e->requiere_respuesta ? ['t' => 'Pendiente', 'c' => 'ambar'] : ($e->leido_en ? 'Leída' : '—')),
                ])->all(),
            ]],
        ];
    }

    // ── Utilidades ─────────────────────────────────────────────

    private function nombre(Matricula $m): string
    {
        $e = $m->estudiante;

        return $e ? trim("{$e->apellido_paterno} {$e->apellido_materno}, {$e->nombres}") : '—';
    }

    /** 12345678-5 → 12.345.678-5 */
    private function run(?string $v): string
    {
        if (! $v) {
            return '—';
        }
        [$cuerpo, $dv] = array_pad(explode('-', $v), 2, '');

        return number_format((int) $cuerpo, 0, ',', '.').($dv !== '' ? "-{$dv}" : '');
    }

    private function pct(float $p): string
    {
        return str_replace('.', ',', (string) round($p, 1)).' %';
    }

    private function nota($n): string
    {
        return $n === null ? '—' : number_format((float) $n, 1, ',', '');
    }

    private function celdaNota($n): string|array
    {
        return $n === null ? '—' : ['t' => $this->nota($n), 'c' => $n < EscalaNotas::NOTA_APROBACION ? 'rojo' : ''];
    }

    private function primeroConRol(string $rol): ?string
    {
        return User::whereIn('id', DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('roles.name', $rol)->where('model_type', User::class)->pluck('model_id'))
            ->orderBy('id')->value('name');
    }
}

<?php

namespace App\Support;

use App\Models\Anotacion;
use App\Models\Asignacion;
use App\Models\Curso;
use App\Models\DiagnosticoSocioemocional;
use App\Models\Matricula;
use App\Models\PaseInspectoria;
use App\Models\PieCaso;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Certificados y constancias en PDF (pdf/certificados.blade.php): catálogo y contenido de cada hoja.
 * El catálogo de referencia son los 34 documentos de secretaria_digital/catalogo.json (C01–C34);
 * aquí están solo los que tienen datos reales en Liber. Los demás (talleres, práctica TP, egreso,
 * promoción, personalidad, capacitaciones…) se agregan cuando exista el módulo que registre el dato:
 * no se emite un documento sin fuente.
 *
 * Cada hoja: ['texto' => frase tras "certifica que NOMBRE, RUN …," (**negrita**), 'tablas' => [[titulo, columnas, filas]], 'nota'].
 */
class Certificados
{
    /**
     * tipo => [código de referencia, título, categoría, permiso propio].
     * Sin permiso propio basta ver el libro del curso (libros.ver o el docente en sus cursos);
     * con él, se exige ese permiso, que vale para todos los cursos del colegio.
     */
    public const ESTUDIANTE = [
        'alumno_regular' => ['C04', 'Certificado de alumno regular', 'Matrícula y trayectoria', null],
        'matricula' => ['C07', 'Certificado de matrícula', 'Matrícula y trayectoria', null],
        'permanencia' => ['C17', 'Certificado de permanencia en el establecimiento', 'Matrícula y trayectoria', null],
        'retiro' => ['C16', 'Constancia de retiro del establecimiento', 'Matrícula y trayectoria', null],
        'notas' => ['C01', 'Certificado de calificaciones', 'Académicos', null],
        'concentracion' => ['C02', 'Certificado de concentración de notas', 'Académicos', Permisos::VER_LIBROS],
        'rendimiento' => ['C05', 'Informe anual de rendimiento académico', 'Académicos', null],
        'asistencia' => ['C13', 'Certificado de asistencia', 'Asistencia', null],
        'atrasos' => ['C14', 'Certificado de atrasos', 'Asistencia', null],
        'inasistencias' => ['C15', 'Certificado de inasistencias', 'Asistencia', null],
        'inspectoria' => [null, 'Certificado de ingresos y salidas', 'Asistencia', null],
        'salidas' => ['C18', 'Constancia de retiro durante la jornada escolar', 'Asistencia', null],
        'desarrollo' => ['C21', 'Informe de desarrollo personal y social', 'Desarrollo e inclusión', 'emocional.ver'],
        'participacion_pie' => ['C23', 'Constancia de participación en el PIE', 'Desarrollo e inclusión', 'pie.ver'],
        'avance_pie' => ['C25', 'Informe de avances del Plan de Apoyo Individual', 'Desarrollo e inclusión', 'pie.ver'],
        'convivencia' => ['C27', 'Informe de seguimiento de convivencia escolar', 'Desarrollo e inclusión', 'anotaciones.ver'],
    ];

    public const FUNCIONARIO = [
        'jefatura' => ['C32', 'Certificado de jefatura de curso', 'Funcionarios', 'docentes.ver'],
        'carga_horaria' => ['C33', 'Certificado de carga horaria docente', 'Funcionarios', 'docentes.ver'],
    ];

    private const CIERRE = 'Se extiende el presente documento a solicitud del(la) interesado(a), para los fines que estime conveniente.';

    /** @var array<int, Collection> planillas de notas por curso */
    private array $planillas = [];

    /** @var array<int, array> registro diario de asistencia por curso */
    private array $diario = [];

    public function __construct(private Curso $curso, private CarbonInterface $fecha) {}

    public static function titulo(string $tipo): string
    {
        return (self::ESTUDIANTE + self::FUNCIONARIO)[$tipo][1];
    }

    public static function puede(User $user, string $tipo): bool
    {
        $permiso = (self::ESTUDIANTE + self::FUNCIONARIO)[$tipo][3];

        return $permiso
            ? $user->tienePermiso($permiso)
            : $user->tienePermiso(Permisos::VER_LIBROS) || $user->tienePermiso(Permisos::DICTAR_CLASES);
    }

    /** Opciones que puede emitir el usuario: [['value', 'label', 'categoria'], …]. */
    public static function opciones(User $user, array $catalogo = self::ESTUDIANTE): array
    {
        return collect($catalogo)->filter(fn ($c, $tipo) => self::puede($user, $tipo))
            ->map(fn ($c, $tipo) => ['value' => $tipo, 'label' => $c[1], 'categoria' => $c[2]])->values()->all();
    }

    /** Contenido de la hoja de un estudiante, o null si no hay registros que certificar. */
    public function estudiante(string $tipo, Matricula $m): ?array
    {
        return match ($tipo) {
            'alumno_regular' => $this->alumnoRegular($m),
            'matricula' => $this->matricula($m),
            'permanencia' => $this->permanencia($m),
            'retiro' => $this->retiro($m),
            'notas' => $this->notas($m),
            'concentracion' => $this->concentracion($m),
            'rendimiento' => $this->rendimiento($m),
            'asistencia' => $this->asistencia($m),
            'atrasos' => $this->dias($m, 'atrasos'),
            'inasistencias' => $this->dias($m, 'ausencias'),
            'inspectoria' => $this->pases($m, false),
            'salidas' => $this->pases($m, true),
            'desarrollo' => $this->desarrollo($m),
            'participacion_pie' => $this->participacionPie($m),
            'avance_pie' => $this->avancePie($m),
            'convivencia' => $this->convivencia($m),
        };
    }

    // ── Matrícula y trayectoria ─────────────────────────────────

    private function alumnoRegular(Matricula $m): array
    {
        $alumno = $this->alumno($m);
        $c = $this->curso;
        $desde = $m->fecha_matricula;
        $texto = $m->estado === 'activa'
            ? "es {$alumno} regular de **{$c->nombre}** ({$c->nivel}) durante el año escolar **{$c->anio}**, con número de lista {$m->numero_lista}"
                .($desde ? " y matrícula desde el {$this->corta($desde)}" : '').'.'
            : "fue {$alumno} regular de **{$c->nombre}** ({$c->nivel}) en el año escolar **{$c->anio}**"
                .($desde ? " desde el {$this->corta($desde)}" : '')." hasta el {$this->corta($m->fecha_retiro)}, fecha de su {$this->baja($m)}.";

        return ['texto' => $texto, 'cierre' => self::CIERRE];
    }

    private function matricula(Matricula $m): array
    {
        $filas = [
            ['Año escolar', (string) $this->curso->anio],
            ['Curso y nivel', "{$this->curso->nombre} ({$this->curso->nivel})"],
            ['Número de matrícula', (string) $m->id],
            ['Número de lista', (string) ($m->numero_lista ?? '—')],
            ['Fecha de matrícula', $this->corta($m->fecha_matricula)],
            ['Estado', ucfirst($m->estado)],
        ];
        if ($m->estado !== 'activa') {
            $filas[] = ['Fecha de '.$this->baja($m), $this->corta($m->fecha_retiro)];
        }

        return [
            'texto' => "registra en este establecimiento la siguiente matrícula para el año escolar **{$this->curso->anio}**:",
            'tablas' => [[null, ['Antecedente', 'Registro'], $filas]],
            'cierre' => self::CIERRE,
        ];
    }

    private function permanencia(Matricula $m): array
    {
        $historial = $this->historial($m);
        $anios = $historial->pluck('curso.anio')->unique()->count();

        return [
            'texto' => "registra matrícula en este establecimiento en **{$anios}** año(s) escolar(es), según el siguiente detalle:",
            'tablas' => [[null, ['Año', 'Curso', 'Desde', 'Hasta', 'Estado'], $historial->map(fn (Matricula $h) => [
                (string) $h->curso->anio, $h->curso->nombre, $this->corta($h->fecha_matricula), $this->corta($h->fecha_retiro), ucfirst($h->estado),
            ])->all()]],
            'nota' => 'Considera las matrículas registradas en Liber; los años anteriores a su uso constan en los archivos del establecimiento.',
            'cierre' => self::CIERRE,
        ];
    }

    private function retiro(Matricula $m): ?array
    {
        if ($m->estado === 'activa') {
            return null;
        }
        $desde = $m->fecha_matricula ? ", con matrícula desde el {$this->corta($m->fecha_matricula)}," : '';

        return [
            'texto' => "quien fue {$this->alumno($m)} de **{$this->curso->nombre}** en el año escolar **{$this->curso->anio}**{$desde} "
                ."registra su **{$this->baja($m)}** del establecimiento con fecha **{$this->corta($m->fecha_retiro)}**.",
            'cierre' => self::CIERRE,
        ];
    }

    // ── Académicos ──────────────────────────────────────────────

    private function notas(Matricula $m): array
    {
        return [
            'texto' => "{$this->vinculo($m)}, registra al {$this->larga($this->fecha)} las siguientes calificaciones (escala de 1,0 a 7,0):",
            'tablas' => [$this->tablaNotas($m)],
            'nota' => 'Promedio anual de cada asignatura = promedio de sus períodos; promedio general = promedio de los promedios anuales. Calificaciones parciales a la fecha de emisión: no constituyen el certificado anual de estudios.',
        ];
    }

    private function concentracion(Matricula $m): ?array
    {
        $tablas = $this->historial($m)
            ->filter(fn (Matricula $h) => $this->planillas($h->curso_id)->contains(fn (PlanillaNotas $p) => $p->promedios($m->estudiante_id)['final'] !== null))
            ->map(fn (Matricula $h) => $this->tablaNotas($h, "{$h->curso->anio} · {$h->curso->nombre}"))
            ->values()->all();

        return $tablas ? [
            'texto' => "registra en este establecimiento la siguiente concentración de notas (escala de 1,0 a 7,0) al {$this->larga($this->fecha)}:",
            'tablas' => $tablas,
            'nota' => 'Considera las calificaciones registradas en Liber. Documento institucional: no reemplaza la concentración de notas oficial que emite el Mineduc.',
        ] : null;
    }

    private function rendimiento(Matricula $m): array
    {
        $a = $this->resumenAsistencia($m);
        $ids = $this->curso->matriculas->where('estado', 'activa')->pluck('estudiante_id');
        [$titulo, $columnas, $filas] = $this->tablaNotas($m, 'Calificaciones');
        $planillas = $this->planillas($this->curso->id);
        if ($planillas->isNotEmpty()) {
            $columnas[] = 'Prom. curso';
            foreach ($filas as $i => $fila) {
                $p = $planillas[$i] ?? null;
                $filas[$i][] = $p ? $this->nota(EscalaNotas::promedio($ids->map(fn ($id) => $p->promedios($id)['final']))) : '';
            }
        }

        return [
            'texto' => "{$this->vinculo($m)}, presenta al {$this->larga($this->fecha)} el siguiente rendimiento académico:",
            'tablas' => [
                [$titulo, $columnas, $filas],
                ['Asistencia', ['Días asistidos', 'Días lectivos', 'Porcentaje', 'Atrasos'], [[(string) $a['dias'], (string) $a['lectivos'], $this->pct($a['porcentaje']), (string) count($a['atrasos'])]]],
            ],
            'nota' => 'Resultados a la fecha de emisión. La situación final y la promoción las resuelve el establecimiento según su Reglamento de Evaluación (Decreto 67).',
        ];
    }

    /** [titulo, columnas, filas] con el promedio por período y anual de cada asignatura del curso de $m. */
    private function tablaNotas(Matricula $m, ?string $titulo = null): array
    {
        $planillas = $this->planillas($m->curso_id);
        $periodos = $planillas->first()?->periodos() ?? [];
        $columnas = ['Asignatura', ...array_values(array_column($periodos, 'corto')), 'Promedio anual'];
        if ($planillas->isEmpty()) {
            return [$titulo, $columnas, [['El curso aún no registra calificaciones', '—']]];
        }

        $finales = collect();
        $filas = $planillas->map(function (PlanillaNotas $p) use ($m, $finales) {
            $pr = $p->promedios($m->estudiante_id);
            $finales->push($pr['final']);

            return [$p->asignacion->asignatura?->nombre ?? '—', ...array_values(array_map($this->nota(...), $pr['periodos'])), $this->nota($pr['final'])];
        })->all();
        $filas[] = ['Promedio general', ...array_fill(0, count($periodos), ''), $this->nota(EscalaNotas::promedio($finales->filter(fn ($n) => $n !== null)))];

        return [$titulo, $columnas, $filas];
    }

    private function planillas(int $cursoId): Collection
    {
        return $this->planillas[$cursoId] ??= PlanillaNotas::delCurso($cursoId);
    }

    // ── Asistencia ──────────────────────────────────────────────

    private const NOTA_ASISTENCIA = 'Según el registro de asistencia del establecimiento (días hábiles con registro en el curso, desde el ingreso del estudiante y hasta su retiro) a la fecha de emisión.';

    private function asistencia(Matricula $m): array
    {
        $a = $this->resumenAsistencia($m);
        $es = $m->estado === 'activa' ? 'es' : 'fue';

        return [
            'texto' => "{$es} {$this->alumno($m)} de **{$this->curso->nombre}** en el año escolar **{$this->curso->anio}** y registra al {$this->larga($this->fecha)} "
                .($a['lectivos']
                    ? "una asistencia de **{$this->pct($a['porcentaje'])}** ({$a['dias']} de {$a['lectivos']} días lectivos) y ".count($a['atrasos']).' atraso(s).'
                    : 'sin días lectivos con registro de asistencia.'),
            'nota' => self::NOTA_ASISTENCIA,
            'cierre' => self::CIERRE,
        ];
    }

    /** Detalle por mes de los días con atraso o de inasistencia. */
    private function dias(Matricula $m, string $clave): array
    {
        $a = $this->resumenAsistencia($m);
        $nombre = $clave === 'atrasos' ? 'atraso(s)' : 'inasistencia(s)';
        $filas = collect($a[$clave])->groupBy(fn ($f) => (int) substr($f, 5, 2))
            ->map(fn ($fechas, $mes) => [AsistenciaMensual::MESES[$mes], (string) $fechas->count(), $fechas->map(fn ($f) => substr($f, 8, 2))->implode(', ')])
            ->values()->all();

        return [
            'texto' => "{$this->vinculo($m)}, registra al {$this->larga($this->fecha)} **".count($a[$clave])."** {$nombre} en {$a['lectivos']} días lectivos.",
            'tablas' => $filas ? [[null, ['Mes', 'Cantidad', 'Días'], $filas]] : [],
            'nota' => self::NOTA_ASISTENCIA,
        ];
    }

    /** Mismo criterio de la hoja mensual del libro: solo cuentan los días en que estaba matriculado. */
    private function resumenAsistencia(Matricula $m): array
    {
        $this->diario[$m->curso_id] ??= Student360::diario($m->curso_id, $this->curso->anio);
        $r = ['dias' => 0, 'lectivos' => 0, 'atrasos' => [], 'ausencias' => []];
        foreach ($this->diario[$m->curso_id] as $dia => $presentes) {
            if (! AsistenciaMensual::matriculado($m, $dia)) {
                continue;
            }
            $r['lectivos']++;
            $estado = $presentes[$m->estudiante_id] ?? null;
            $estado === null ? $r['ausencias'][] = $dia : $r['dias']++;
            if ($estado === 'atraso') {
                $r['atrasos'][] = $dia;
            }
        }

        return $r + ['porcentaje' => $r['lectivos'] ? round($r['dias'] * 100 / $r['lectivos'], 1) : null];
    }

    /** Pases vigentes de Inspectoría; no se imprime el documento de quien retira. */
    private function pases(Matricula $m, bool $soloSalidas): array
    {
        $pases = PaseInspectoria::vigentes()->where('curso_id', $m->curso_id)->where('estudiante_id', $m->estudiante_id)
            ->when($soloSalidas, fn ($q) => $q->where('tipo', Inspectoria::SALIDA))
            ->orderBy('fecha')->orderBy('hora')->get();
        $motivo = fn (PaseInspectoria $p) => Inspectoria::motivo($p->tipo, $p->motivo).($p->justificado ? ' (justificado)' : '');
        $salidas = $pases->where('tipo', Inspectoria::SALIDA)->count();
        $ingresos = $pases->count() - $salidas;

        $tabla = $soloSalidas
            ? [null, ['Fecha', 'Hora', 'Motivo', 'Retira', 'Regreso'], $pases->map(fn ($p) => [
                $p->fecha->format('d-m-Y'), $p->hora, $motivo($p),
                $p->retira_nombre ?: (Inspectoria::RELACIONES[$p->retira_relacion] ?? '—'), $p->hora_regreso ?? '—',
            ])->all()]
            : [null, ['Fecha', 'Hora', 'Tipo', 'Motivo', 'Regreso'], $pases->map(fn ($p) => [
                $p->fecha->format('d-m-Y'), $p->hora, Inspectoria::TIPOS[$p->tipo], $motivo($p), $p->hora_regreso ?? '—',
            ])->all()];

        return [
            'texto' => "{$this->vinculo($m)}, registra en Inspectoría al {$this->larga($this->fecha)} "
                .($soloSalidas ? '' : "**{$ingresos}** ingreso(s) fuera de horario y ")
                ."**{$salidas}** salida(s) durante la jornada, debidamente autorizados.",
            'tablas' => $pases->isEmpty() ? [] : [$tabla],
            'nota' => 'Según las autorizaciones vigentes del registro de Inspectoría a la fecha de emisión; no incluye las anuladas.',
        ];
    }

    // ── Desarrollo e inclusión (sensibles) ──────────────────────

    private function desarrollo(Matricula $m): ?array
    {
        $porPeriodo = DiagnosticoSocioemocional::where('estudiante_id', $m->estudiante_id)->where('anio', $this->curso->anio)
            ->orderBy('fecha')->get()->keyBy('periodo');
        $periodos = array_intersect_key(Socioemocional::PERIODOS, $porPeriodo->all());
        if (! $periodos) {
            return null;
        }
        $fila = fn (string $nombre, callable $valor) => [$nombre, ...array_values(array_map(function ($p) use ($porPeriodo, $valor) {
            $v = $valor($porPeriodo[$p]);

            return $v === null ? '—' : "{$v} %";
        }, array_keys($periodos)))];

        return [
            'texto' => "{$this->vinculo($m)}, presenta los siguientes resultados de desarrollo personal y social (nivel de logro de 0 a 100 %):",
            'tablas' => [
                ['Competencias', ['Competencia', ...array_values($periodos)], collect(Socioemocional::COMPETENCIAS)->map(fn ($c, $k) => $fila($c[0], fn ($d) => $d->{$k}))->values()->all()],
                ['Dimensiones', ['Dimensión', ...array_values($periodos)], collect(Socioemocional::DIMENSIONES)->map(fn ($c, $k) => $fila($c[0], fn ($d) => $d->dimensiones[$k] ?? null))->values()->all()],
            ],
            'nota' => 'Información sensible, de uso formativo: no constituye un diagnóstico clínico ni incide en las calificaciones.',
        ];
    }

    private function casoPie(Matricula $m): ?PieCaso
    {
        return PieCaso::where('estudiante_id', $m->estudiante_id)->where('anio', $this->curso->anio)->with('responsable:id,name')->first();
    }

    /** Solo la participación: ni el diagnóstico ni el tipo de NEE van en la constancia. */
    private function participacionPie(Matricula $m): ?array
    {
        $caso = $this->casoPie($m);
        // En evaluación aún no participa del programa
        if (! $caso || $caso->estado === 'en_evaluacion') {
            return null;
        }
        $egresado = $caso->estado === 'egresado';

        return [
            'texto' => "{$this->vinculo($m)}, ".($egresado ? 'participó' : 'participa').' en el **Programa de Integración Escolar (PIE)** del establecimiento'
                .($caso->fecha_ingreso ? " desde el {$this->corta($caso->fecha_ingreso)}" : '')
                .($egresado && $caso->fecha_egreso ? " hasta el {$this->corta($caso->fecha_egreso)}" : '').'.',
            'nota' => 'Información sensible (Decreto 170): entregar solo al apoderado(a) o a quien este autorice. El diagnóstico no se consigna en esta constancia.',
            'cierre' => self::CIERRE,
        ];
    }

    private function avancePie(Matricula $m): ?array
    {
        $caso = $this->casoPie($m);
        if (! $caso) {
            return null;
        }
        $plan = array_values(array_filter([
            ['Estado', Pie::ESTADOS[$caso->estado] ?? $caso->estado],
            ['Profesional responsable', $caso->responsable?->name],
            ['Apoyos', implode(', ', $caso->apoyos ?? [])],
            ['Horas semanales de apoyo', $caso->horas_semanales ? (string) $caso->horas_semanales : null],
            ['Fortalezas', $caso->fortalezas],
            ['Barreras', $caso->barreras],
            ['Necesidades de apoyo', $caso->necesidades_apoyo],
            ['Acuerdos con la familia', $caso->acuerdos_familia],
        ], fn ($f) => filled($f[1])));
        $seguimientos = $caso->seguimientos()->orderBy('fecha')->orderBy('id')->get();

        return [
            'texto' => "{$this->vinculo($m)}, registra al {$this->larga($this->fecha)} los siguientes avances de su plan de apoyo individual:",
            'tablas' => array_values(array_filter([
                ['Plan de apoyo', ['Ámbito', 'Registro'], $plan],
                $seguimientos->isEmpty() ? null : ['Seguimiento', ['Fecha', 'Actividad', 'Área', 'Avance', 'Acuerdos'], $seguimientos->map(fn ($s) => [
                    $this->corta($s->fecha), $s->tipo, $s->area ?? '—', $s->descripcion ?? '—', $s->acuerdos ?? '—',
                ])->all()],
            ])),
            'nota' => 'Información sensible (Decreto 170): entregar solo al apoderado(a) o a quien este autorice.',
        ];
    }

    /** Sin la descripción de cada anotación: puede nombrar a otros estudiantes. */
    private function convivencia(Matricula $m): array
    {
        $anotaciones = Anotacion::where('estudiante_id', $m->estudiante_id)->where('curso_id', $m->curso_id)
            ->with('asignatura:id,nombre')->orderBy('fecha')->orderBy('id')->get();
        $positivas = $anotaciones->where('tipo', 'positiva')->count();
        $negativas = $anotaciones->count() - $positivas;

        return [
            'texto' => "{$this->vinculo($m)}, registra en su hoja de vida al {$this->larga($this->fecha)} **{$positivas}** anotación(es) positiva(s) y **{$negativas}** negativa(s).",
            'tablas' => $anotaciones->isEmpty() ? [] : [[null, ['Fecha', 'Tipo', 'Categoría', 'Gravedad', 'Asignatura'], $anotaciones->map(fn (Anotacion $a) => [
                $this->corta($a->fecha), Anotaciones::TIPOS[$a->tipo] ?? $a->tipo, Anotaciones::categoria($a->tipo, $a->categoria) ?? '—',
                Anotaciones::GRAVEDADES[$a->gravedad] ?? '—', $a->asignatura?->nombre ?? '—',
            ])->all()]],
            'nota' => 'Información sensible. El detalle de cada anotación consta en la hoja de vida del libro de clases.',
        ];
    }

    // ── Funcionarios ────────────────────────────────────────────

    /** Cursos (jefatura) o asignaciones (carga horaria) del funcionario en el año, en los colegios de la sesión. */
    public static function registrosFuncionario(string $tipo, User $user, int $anio): Collection
    {
        return $tipo === 'jefatura'
            ? Curso::ordenar(Curso::where('profesor_jefe_id', $user->id)->where('anio', $anio)->get())
            : Asignacion::where('docente_id', $user->id)->whereHas('curso', fn ($q) => $q->where('anio', $anio))->with(['curso', 'asignatura:id,nombre'])->get();
    }

    public static function funcionario(string $tipo, Collection $registros, int $anio): array
    {
        if ($tipo === 'jefatura') {
            return [
                'texto' => "registra la jefatura de **{$registros->map(fn (Curso $c) => $c->nombre)->join(', ', ' y ')}** en el año escolar **{$anio}**.",
                'cierre' => self::CIERRE,
            ];
        }
        $horas = $registros->sum('horas_semanales');
        $filas = $registros->sortBy(fn (Asignacion $a) => [Niveles::orden($a->curso->nivel), $a->curso->letra, $a->asignatura?->nombre])
            ->map(fn (Asignacion $a) => [$a->curso->nombre, $a->asignatura?->nombre ?? '—', $a->horas_semanales === null ? '—' : (string) $a->horas_semanales])->values()->all();
        $filas[] = ['Total', '', (string) $horas];

        return [
            'texto' => "registra en el año escolar **{$anio}** una carga de **{$horas}** hora(s) pedagógicas semanales de docencia, según el siguiente detalle:",
            'tablas' => [[null, ['Curso', 'Asignatura', 'Horas semanales'], $filas]],
            'nota' => 'Horas de la asignación docente registrada en Liber («—» = sin horas registradas); no incluye horas no lectivas ni reemplaza el contrato de trabajo.',
            'cierre' => self::CIERRE,
        ];
    }

    // ── Formato ─────────────────────────────────────────────────

    /** Matrículas del estudiante en el mismo colegio, de la más antigua a la más reciente. */
    private function historial(Matricula $m): Collection
    {
        return Matricula::where('estudiante_id', $m->estudiante_id)
            ->whereHas('curso', fn ($q) => $q->where('colegio_id', $this->curso->colegio_id))
            ->with('curso')->get()
            ->sortBy(fn (Matricula $h) => [$h->curso->anio, $h->fecha_matricula?->toDateString(), $h->id])->values();
    }

    private function alumno(Matricula $m): string
    {
        return ['F' => 'alumna', 'M' => 'alumno'][$m->estudiante?->sexo] ?? 'alumno(a)';
    }

    private function vinculo(Matricula $m): string
    {
        return ($m->estado === 'activa' ? 'alumno(a) regular' : 'quien fue alumno(a)')." de **{$this->curso->nombre}** en el año escolar **{$this->curso->anio}**";
    }

    private function baja(Matricula $m): string
    {
        return $m->estado === 'trasladada' ? 'traslado' : 'retiro';
    }

    private function corta($fecha): string
    {
        return $fecha ? Carbon::parse($fecha)->format('d-m-Y') : '—';
    }

    public static function larga(CarbonInterface $f): string
    {
        return $f->day.' de '.mb_strtolower(AsistenciaMensual::MESES[$f->month]).' de '.$f->year;
    }

    /** Nota con coma decimal; en rojo bajo la aprobación. */
    private function nota(?float $n): string|array
    {
        if ($n === null) {
            return '—';
        }
        $texto = number_format($n, 1, ',', '');

        return $n < EscalaNotas::NOTA_APROBACION ? ['t' => $texto, 'c' => 'rojo'] : $texto;
    }

    private function pct(?float $p): string
    {
        return $p === null ? '—' : str_replace('.', ',', (string) $p).' %';
    }
}

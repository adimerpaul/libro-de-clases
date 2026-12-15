<?php

namespace App\Support;

use App\Models\AsistenciaDiaria;
use App\Models\Curso;
use App\Models\Matricula;
use Illuminate\Support\Carbon;

/**
 * Hoja "Asistencia mensual (control de subvenciones)" del libro físico: nómina del curso
 * con un casillero por día del mes, totales por estudiante y por día (asistentes,
 * inasistentes y matrícula del día). Se calcula en código determinístico a partir de las
 * asistencia tomada por una persona (AsistenciaDiaria) y, donde no hay, de las marcas RFID
 * (Student360::diario), que son solo la propuesta del motor.
 *
 * Día lectivo = día hábil del mes en que se pasó lista o al menos un estudiante marcó entrada.
 * Celda: P = presente, T = presente con atraso, A = ausente, null = no lectivo o sin matrícula ese día.
 */
class AsistenciaMensual
{
    public const MESES = [1 => 'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];

    /** Inicial del día de la semana (0 = domingo), como en el libro. */
    private const LETRAS = ['D', 'L', 'M', 'M', 'J', 'V', 'S'];

    public static function hoja(Curso $curso, int $mes): array
    {
        $anio = (int) $curso->anio;
        $inicio = Carbon::create($anio, $mes, 1)->startOfDay();
        $fin = $inicio->copy()->endOfMonth()->startOfDay();
        $prefijo = $inicio->format('Y-m-');

        $diario = array_filter(Student360::diario($curso->id, $anio), fn ($k) => str_starts_with($k, $prefijo), ARRAY_FILTER_USE_KEY);

        $tomada = self::tomada($curso, $inicio, $fin);

        $dias = [];
        for ($d = $inicio->copy(); $d->lte($fin); $d->addDay()) {
            $dias[] = [
                'dia' => $d->day,
                'fecha' => $d->toDateString(),
                'letra' => self::LETRAS[$d->dayOfWeek],
                'finde' => $d->isWeekend(),
                'lectivo' => isset($diario[$d->toDateString()]),
                'editable' => self::sePuedeTomar($d),
                // Quién pasó lista ese día (null = solo marcas de los lectores)
                'tomada_por' => $tomada[$d->toDateString()] ?? null,
            ];
        }

        // Nómina completa (también retirados, como en el libro), sin quienes ingresan después del mes
        $matriculas = Matricula::where('curso_id', $curso->id)
            ->with('estudiante')
            ->get()
            ->filter(fn (Matricula $m) => $m->estudiante && (! $m->fecha_matricula || $m->fecha_matricula->lte($fin)))
            ->sortBy([['numero_lista', 'asc'], [fn ($m) => $m->estudiante->nombre_completo, 'asc']])
            ->values();

        $porDia = array_fill_keys(array_column($dias, 'fecha'), ['asist' => 0, 'inasist' => 0, 'matric' => 0]);

        $filas = $matriculas->values()->map(function (Matricula $m, int $i) use ($dias, $diario, &$porDia) {
            $e = $m->estudiante;
            $celdas = [];
            $asist = $inasist = $atrasos = 0;
            foreach ($dias as $dia) {
                $valor = null;
                if ($dia['lectivo'] && self::matriculado($m, $dia['fecha'])) {
                    $marca = $diario[$dia['fecha']][$e->id] ?? null;
                    $valor = $marca === null ? 'A' : ($marca === 'atraso' ? 'T' : 'P');
                    $porDia[$dia['fecha']]['matric']++;
                    if ($valor === 'A') {
                        $inasist++;
                        $porDia[$dia['fecha']]['inasist']++;
                    } else {
                        $asist++;
                        $atrasos += $valor === 'T' ? 1 : 0;
                        $porDia[$dia['fecha']]['asist']++;
                    }
                }
                $celdas[] = $valor;
            }
            $total = $asist + $inasist;

            return [
                'orden' => $m->numero_lista ?: $i + 1,
                'estudiante_id' => $e->id,
                'ingreso' => $m->fecha_matricula?->toDateString(),
                'retiro' => $m->fecha_retiro?->toDateString(),
                'estado' => $m->estado,
                'apellidos' => trim("{$e->apellido_paterno} {$e->apellido_materno}"),
                'nombres' => $e->nombres,
                'sexo' => $e->sexo,
                'run' => $e->run,
                'fecha_nacimiento' => $e->fecha_nacimiento?->toDateString(),
                'celdas' => $celdas,
                'asist' => $asist,
                'inasist' => $inasist,
                'atrasos' => $atrasos,
                'dias' => $total,
                'porcentaje' => $total ? round($asist * 100 / $total, 1) : null,
            ];
        })->all();

        $totalAsist = array_sum(array_column($porDia, 'asist'));
        $totalInasist = array_sum(array_column($porDia, 'inasist'));

        return [
            'curso' => [
                'id' => $curso->id,
                'nombre' => $curso->nombre,
                'anio' => $anio,
                'profesor_jefe' => $curso->profesorJefe?->name,
                'colegio' => $curso->colegio?->only('id', 'nombre', 'rbd', 'comuna'),
            ],
            'mes' => $mes,
            'mes_nombre' => self::MESES[$mes],
            'dias' => $dias,
            'filas' => $filas,
            'totales_dia' => array_values($porDia),
            'resumen' => [
                'lectivos' => count($diario),
                'estudiantes' => count($filas),
                'asist' => $totalAsist,
                'inasist' => $totalInasist,
                'matric' => $totalAsist + $totalInasist,
                'porcentaje' => $totalAsist + $totalInasist ? round($totalAsist * 100 / ($totalAsist + $totalInasist), 1) : null,
                // Asistencia media diaria (ADA, base de la subvención): asistentes / días lectivos
                'promedio_diario' => count($diario) ? round($totalAsist / count($diario), 1) : null,
            ],
        ];
    }

    /** Se pasa lista en días hábiles, hasta hoy. */
    public static function sePuedeTomar(Carbon $dia): bool
    {
        return ! $dia->isWeekend() && $dia->lte(today());
    }

    /** Última persona que registró la asistencia de cada día: [Y-m-d => nombre]. */
    private static function tomada(Curso $curso, Carbon $inicio, Carbon $fin): array
    {
        return AsistenciaDiaria::where('curso_id', $curso->id)
            ->whereDate('fecha', '>=', $inicio)->whereDate('fecha', '<=', $fin)
            ->with('registradoPor:id,name')
            ->orderBy('updated_at')->orderBy('id')
            ->get()
            ->mapWithKeys(fn (AsistenciaDiaria $a) => [$a->fecha->toDateString() => $a->registradoPor?->name ?? 'Usuario eliminado'])
            ->all();
    }

    /** El estudiante pertenecía al curso ese día (ingresó y aún no se retiraba). */
    public static function matriculado(Matricula $m, string $fecha): bool
    {
        return (! $m->fecha_matricula || $m->fecha_matricula->toDateString() <= $fecha)
            && (! $m->fecha_retiro || $fecha < $m->fecha_retiro->toDateString());
    }

    /** 12345678-5 → 12.345.678-5 */
    public static function run(?string $run): string
    {
        if (! $run) {
            return '';
        }
        [$cuerpo, $dv] = array_pad(explode('-', $run), 2, '');

        return number_format((int) $cuerpo, 0, ',', '.').($dv !== '' ? "-{$dv}" : '');
    }

    /** Símbolo de texto (Excel) de cada celda: check = presente, T = atraso, X = ausente. */
    public static function simbolo(?string $valor): string
    {
        return match ($valor) {
            'P' => '✓',
            'T' => 'T',
            'A' => 'X',
            default => '',
        };
    }
}

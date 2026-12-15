<?php

namespace App\Http\Controllers\Asistencia;

use App\Http\Controllers\Controller;
use App\Models\AsistenciaDiaria;
use App\Models\Curso;
use App\Models\Matricula;
use App\Support\AsistenciaMensual;
use App\Support\ColegioActual;
use App\Support\Permisos;
use App\Support\Xlsx;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Asistencia mensual por curso (hoja "Asistencia mensual · control de subvenciones" del
 * libro físico), con exportación a PDF y Excel. Con "asistencia.ver" se ven todos los
 * cursos del colegio; un docente, los de su carga o jefatura. Aquí también se pasa lista
 * (AsistenciaDiaria): "asistencia.tomar" en cualquier curso; el docente, en los suyos.
 */
class AsistenciaMensualController extends Controller
{
    /** Años y cursos visibles del año (para los filtros). */
    public function filtros(Request $request)
    {
        $anio = (int) ($request->anio ?: now()->year);
        $cursos = Curso::ordenar($this->visibles($request)->where('anio', $anio)
            ->with('colegio:id,nombre')
            ->withCount(['matriculas as estudiantes_count' => fn ($q) => $q->activas()])
            ->get());

        return [
            'anio' => $anio,
            'anios' => $this->visibles($request)->distinct()->orderByDesc('anio')->pluck('anio'),
            'mes' => $anio === (int) now()->year ? (int) now()->month : 3,
            'cursos' => $cursos->map(fn (Curso $c) => [
                'id' => $c->id,
                'nombre' => $c->nombre,
                'colegio' => $c->colegio?->nombre,
                'estudiantes_count' => $c->estudiantes_count,
            ])->values(),
        ];
    }

    public function show(Request $request, int $curso)
    {
        return $this->hoja($request, $this->curso($request, $curso), $this->mes($request));
    }

    /** Pasa lista: guarda el estado de toda la nómina del curso en un día. */
    public function tomar(Request $request, int $curso)
    {
        $curso = $this->cursoParaTomar($request, $curso);
        $fecha = $this->fecha($request, $curso);
        $datos = $request->validate([
            'registros' => ['required', 'array', 'min:1'],
            'registros.*.estudiante_id' => ['required', 'integer', 'distinct'],
            'registros.*.estado' => ['required', Rule::in(AsistenciaDiaria::ESTADOS)],
        ]);

        $nomina = Matricula::where('curso_id', $curso->id)->whereHas('estudiante')->get()
            ->filter(fn (Matricula $m) => AsistenciaMensual::matriculado($m, $fecha->toDateString()))
            ->pluck('estudiante_id')->unique();
        $estados = collect($datos['registros'])->pluck('estado', 'estudiante_id');
        if ($nomina->diff($estados->keys())->isNotEmpty() || $estados->keys()->diff($nomina)->isNotEmpty()) {
            throw ValidationException::withMessages(['registros' => 'La nómina del curso cambió o está incompleta: vuelve a cargar la hoja.']);
        }

        DB::transaction(function () use ($curso, $fecha, $estados, $request) {
            Curso::whereKey($curso->id)->lockForUpdate()->first(); // dos personas pasando lista a la vez
            $previos = $this->delDia($curso, $fecha)->get()->keyBy('estudiante_id');
            foreach ($estados as $estudianteId => $estado) {
                $fila = $previos[$estudianteId] ?? new AsistenciaDiaria([
                    'curso_id' => $curso->id, 'estudiante_id' => $estudianteId, 'fecha' => $fecha->toDateString(),
                ]);
                if ($fila->estado !== $estado) {
                    $fila->fill(['estado' => $estado, 'registrado_por_id' => $request->user()->id])->save();
                }
            }
        });

        return $this->hoja($request, $curso, $fecha->month);
    }

    /** Quita la lista de un día (p. ej. un feriado registrado por error): vuelve a lo que digan los lectores. */
    public function quitar(Request $request, int $curso)
    {
        $curso = $this->cursoParaTomar($request, $curso);
        $fecha = $this->fecha($request, $curso);
        DB::transaction(fn () => $this->delDia($curso, $fecha)->get()->each->delete());

        return $this->hoja($request, $curso, $fecha->month);
    }

    public function pdf(Request $request, int $curso)
    {
        $curso = $this->curso($request, $curso);
        $hoja = AsistenciaMensual::hoja($curso, $this->mes($request));

        $contenido = Pdf::loadView('pdf.asistencia-mensual', [
            'hoja' => $hoja,
            'establecimiento' => ColegioActual::establecimiento($curso->colegio),
            'generado' => now()->format('d-m-Y H:i'),
            'usuario' => $request->user()->name,
        ])->setPaper('legal', 'landscape')->output();

        return response($contenido, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$this->archivo($hoja).'.pdf"',
        ]);
    }

    public function excel(Request $request, int $curso)
    {
        $curso = $this->curso($request, $curso);
        $hoja = AsistenciaMensual::hoja($curso, $this->mes($request));
        $est = ColegioActual::establecimiento($curso->colegio);

        $dias = $hoja['dias'];
        $nDias = count($dias);
        $fijas = 8; // N°, ingreso, retiro, apellidos, nombres, sexo, RUN, fecha nac.
        $ultima = $fijas + $nDias + 4;
        $fecha = fn ($v) => $v ? Carbon::parse($v)->format('d/m/Y') : '';

        $x = new Xlsx("{$hoja['mes_nombre']} {$hoja['curso']['anio']}");
        $x->fila([['ASISTENCIA MENSUAL (CONTROL DE SUBVENCIONES)', Xlsx::TITULO]], 22)->combinar(1, 1, 1, $ultima);
        $x->fila([['Establecimiento: '.($est['nombre'] ?? '').(isset($est['rbd']) ? " · RBD {$est['rbd']}" : ''), Xlsx::NEGRITA]])->combinar(2, 1, 2, $ultima);
        $x->fila([['Curso: '.$hoja['curso']['nombre'].'   ·   Mes: '.$hoja['mes_nombre'].' de '.$hoja['curso']['anio']
            .'   ·   Profesor(a) jefe: '.($hoja['curso']['profesor_jefe'] ?: '—'), Xlsx::NEGRITA]])->combinar(3, 1, 3, $ultima);
        $x->fila([]);

        // Encabezado en dos filas: número del día y su inicial
        $h1 = array_map(fn ($t) => [$t, Xlsx::ENCABEZADO], ['N°', 'Ingreso', 'Retiro', 'Apellidos (paterno - materno)', 'Nombres', 'Sexo', 'R.U.N.', 'Fecha nac.']);
        $h2 = array_fill(0, $fijas, [null, Xlsx::ENCABEZADO]);
        foreach ($dias as $d) {
            $h1[] = [$d['dia'], Xlsx::ENCABEZADO];
            $h2[] = [$d['letra'], Xlsx::ENCABEZADO];
        }
        foreach (['Asist.', 'Inasist.', 'Días', '%'] as $t) {
            $h1[] = [$t, Xlsx::ENCABEZADO];
            $h2[] = [null, Xlsx::ENCABEZADO];
        }
        $x->fila($h1, 18);
        $f1 = $x->filaActual();
        $x->fila($h2);
        for ($c = 1; $c <= $fijas; $c++) {
            $x->combinar($f1, $c, $f1 + 1, $c);
        }
        for ($c = $fijas + $nDias + 1; $c <= $ultima; $c++) {
            $x->combinar($f1, $c, $f1 + 1, $c);
        }

        foreach ($hoja['filas'] as $f) {
            $fila = [
                [$f['orden'], Xlsx::CENTRO], [$fecha($f['ingreso']), Xlsx::CENTRO], [$fecha($f['retiro']), Xlsx::CENTRO],
                [$f['apellidos'], Xlsx::IZQUIERDA], [$f['nombres'], Xlsx::IZQUIERDA], [$f['sexo'], Xlsx::CENTRO],
                [AsistenciaMensual::run($f['run']), Xlsx::CENTRO], [$fecha($f['fecha_nacimiento']), Xlsx::CENTRO],
            ];
            foreach ($f['celdas'] as $i => $v) {
                $fila[] = [AsistenciaMensual::simbolo($v), match (true) {
                    $v === 'A' => Xlsx::AUSENTE,
                    $v === 'T' => Xlsx::ATRASO,
                    $dias[$i]['finde'] => Xlsx::FINDE,
                    default => Xlsx::CENTRO,
                }];
            }
            $fila[] = [$f['asist'], Xlsx::TOTAL];
            $fila[] = [$f['inasist'], Xlsx::TOTAL];
            $fila[] = [$f['dias'], Xlsx::TOTAL];
            $fila[] = [$f['porcentaje'] === null ? '' : $f['porcentaje'], Xlsx::TOTAL];
            $x->fila($fila);
        }

        // Totales por día, como el pie de la hoja del libro
        $r = $hoja['resumen'];
        foreach (['asist' => 'ASIST.', 'inasist' => 'INASIST.', 'matric' => 'MATRÍC.'] as $clave => $titulo) {
            $fila = [[$titulo, Xlsx::TOTAL]];
            for ($c = 2; $c <= $fijas; $c++) {
                $fila[] = [null, Xlsx::TOTAL];
            }
            foreach ($hoja['totales_dia'] as $i => $t) {
                $fila[] = [$dias[$i]['lectivo'] ? $t[$clave] : '', $dias[$i]['finde'] ? Xlsx::FINDE : Xlsx::CENTRO];
            }
            $fila[] = [$clave === 'asist' ? $r['asist'] : '', Xlsx::TOTAL];
            $fila[] = [$clave === 'inasist' ? $r['inasist'] : '', Xlsx::TOTAL];
            $fila[] = [$clave === 'matric' ? $r['matric'] : '', Xlsx::TOTAL];
            $fila[] = [$clave === 'asist' && $r['porcentaje'] !== null ? $r['porcentaje'] : '', Xlsx::TOTAL];
            $x->fila($fila);
            $x->combinar($x->filaActual(), 1, $x->filaActual(), $fijas);
        }

        $x->fila([]);
        $x->fila(["Días lectivos: {$r['lectivos']}   ·   Asistencia del mes: ".($r['porcentaje'] === null ? '—' : "{$r['porcentaje']} %")
            .'   ·   Asistencia media diaria: '.($r['promedio_diario'] ?? '—')]);
        $x->fila(['Simbología: ✓ presente · T presente con atraso · X ausente · gris = sábado/domingo · en blanco = día sin clases o sin matrícula.']);
        $x->fila(['Asistencia tomada por el curso; en los días sin lista, según las marcas de los lectores de acceso (primera entrada del día). La asistencia oficial la valida el establecimiento.']);

        foreach ([1 => 4, 2 => 10, 3 => 10, 4 => 24, 5 => 20, 6 => 5, 7 => 12, 8 => 10] as $c => $ancho) {
            $x->ancho($c, $ancho);
        }
        for ($c = $fijas + 1; $c <= $fijas + $nDias; $c++) {
            $x->ancho($c, 3.4);
        }
        for ($c = $fijas + $nDias + 1; $c <= $ultima; $c++) {
            $x->ancho($c, 7);
        }

        return response($x->generar(), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.$this->archivo($hoja).'.xlsx"',
        ]);
    }

    private function curso(Request $request, int $curso): Curso
    {
        return $this->visibles($request)->with(['profesorJefe:id,name', 'colegio'])->findOrFail($curso);
    }

    private function hoja(Request $request, Curso $curso, int $mes): array
    {
        return AsistenciaMensual::hoja($curso, $mes) + ['puede_tomar' => $this->puedeTomar($request, $curso)];
    }

    private function puedeTomar(Request $request, Curso $curso): bool
    {
        return Curso::visiblesPara($request->user(), Permisos::TOMAR_ASISTENCIA)->whereKey($curso->id)->exists();
    }

    private function cursoParaTomar(Request $request, int $curso): Curso
    {
        $curso = $this->curso($request, $curso);
        abort_unless($this->puedeTomar($request, $curso), 403, 'No puedes tomar la asistencia de este curso.');

        return $curso;
    }

    /** Día hábil del año del curso, hasta hoy. */
    private function fecha(Request $request, Curso $curso): Carbon
    {
        $fecha = Carbon::parse($request->validate(['fecha' => ['required', 'date_format:Y-m-d']])['fecha'])->startOfDay();
        if ($fecha->year !== (int) $curso->anio || ! AsistenciaMensual::sePuedeTomar($fecha)) {
            throw ValidationException::withMessages(['fecha' => 'La asistencia se toma en días hábiles del año del curso, hasta hoy.']);
        }

        return $fecha;
    }

    private function delDia(Curso $curso, Carbon $fecha): Builder
    {
        return AsistenciaDiaria::where('curso_id', $curso->id)->whereDate('fecha', $fecha);
    }

    private function mes(Request $request): int
    {
        return (int) $request->validate(['mes' => ['required', 'integer', 'between:1,12']])['mes'];
    }

    private function archivo(array $hoja): string
    {
        return Str::slug("asistencia {$hoja['curso']['nombre']} {$hoja['mes_nombre']} {$hoja['curso']['anio']}");
    }

    /** Cursos que puede consultar quien pide. */
    private function visibles(Request $request): Builder
    {
        return Curso::visiblesPara($request->user(), Permisos::VER_ASISTENCIA);
    }
}

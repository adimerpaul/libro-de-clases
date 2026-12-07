<?php

namespace App\Http\Controllers\Asistencia;

use App\Http\Controllers\Controller;
use App\Models\Curso;
use App\Support\AsistenciaMensual;
use App\Support\ColegioActual;
use App\Support\Permisos;
use App\Support\Xlsx;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Asistencia mensual por curso (hoja "Asistencia mensual · control de subvenciones" del
 * libro físico), con exportación a PDF y Excel. Con "asistencia.ver" se ven todos los
 * cursos del colegio; un docente, los de su carga o jefatura.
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
        return AsistenciaMensual::hoja($this->curso($request, $curso), $this->mes($request));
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
        $x->fila(['Simbología: • presente · T presente con atraso · X ausente · gris = sábado/domingo · en blanco = día sin clases o sin matrícula.']);
        $x->fila(['Asistencia según las marcas de los lectores RFID (primera entrada de cada día hábil). Es la propuesta del motor; la asistencia oficial la valida el establecimiento.']);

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

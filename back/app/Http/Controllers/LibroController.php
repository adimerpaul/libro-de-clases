<?php

namespace App\Http\Controllers;

use App\Models\Curso;
use App\Models\LibroRespaldo;
use App\Models\PaseInspectoria;
use App\Support\ColegioActual;
use App\Support\LibroCurso;
use App\Support\Permisos;
use App\Support\PlanillaNotas;
use App\Support\Student360;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Libro de clases de cada curso. Con "libros.ver" se ven todos; un docente
 * solo los cursos donde dicta alguna asignatura o es profesor(a) jefe.
 */
class LibroController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $anio = (int) ($request->anio ?: now()->year);

        $cursos = $this->visibles($request)
            ->where('anio', $anio)
            ->with(['profesorJefe:id,name', 'colegio:id,rbd,nombre,comuna', 'asignaciones' => fn ($q) => $q->with('asignatura:id,nombre,codigo,color')->select('id', 'curso_id', 'asignatura_id', 'docente_id')])
            ->withCount(['asignaciones', 'matriculas as estudiantes_count' => fn ($q) => $q->activas()])
            ->get()
            ->each(function (Curso $curso) use ($user) {
                $curso->es_jefatura = $curso->profesor_jefe_id === $user->id;
                // Asignaturas que dicta quien consulta (vacío para UTP / Dirección)
                $curso->mis_asignaturas = $curso->asignaciones->where('docente_id', $user->id)->pluck('asignatura')->values();
                $curso->unsetRelation('asignaciones');
            });

        return Curso::ordenar($cursos);
    }

    /** El libro completo: datos del curso, nómina y todas las secciones (LibroCurso). */
    public function show(Request $request, int $curso)
    {
        $curso = $this->cargar($request, $curso);
        $libro = new LibroCurso($curso, $request->user());
        $secciones = $libro->secciones();

        return $curso->toArray() + [
            'secciones' => $secciones,
            'firmas' => $libro->firmas($secciones),
            'respaldos' => LibroRespaldo::where('curso_id', $curso->id)->with('user:id,name')->latest()->latest('id')->take(5)->get()
                ->map(fn (LibroRespaldo $r) => ['folio' => $r->folio, 'hash' => $r->hash, 'usuario' => $r->user?->name, 'fecha' => $r->created_at->format('Y-m-d H:i')]),
        ];
    }

    /**
     * El libro completo en PDF: lo mismo que la vista (todas las secciones) más la hoja de
     * firmas con el código de verificación. Cada PDF queda registrado como respaldo.
     */
    public function pdf(Request $request, int $curso)
    {
        // dompdf arma todo el libro en memoria: un curso grande con el año completo supera los
        // 128 MB por defecto de PHP (en local, un curso de ~30 estudiantes ya llega a ~110 MB).
        if ($this->bytes(ini_get('memory_limit')) < self::PDF_MEMORIA) {
            ini_set('memory_limit', (self::PDF_MEMORIA / 1048576).'M');
        }
        set_time_limit(180);

        $curso = $this->cargar($request, $curso);
        $libro = new LibroCurso($curso, $request->user());
        $secciones = $libro->secciones();
        $firmas = $libro->firmas($secciones);

        // Reporte de una pestaña (?seccion=asistencia, notas, nomina…): sin portada ni firmas y sin respaldo
        if ($request->filled('seccion')) {
            $clave = (string) $request->query('seccion');
            $grupo = $clave === 'nomina' ? [] : $this->grupo($secciones, $clave);
            abort_if($clave !== 'nomina' && ! $grupo, 404, 'El libro no tiene esa sección.');
            $titulo = $clave === 'nomina' ? 'Identificación y nómina' : $grupo[0]['titulo'];

            $contenido = $this->renderPdf($request, $curso, $grupo, $firmas, null, $titulo);

            return response($contenido, 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="'.Str::slug("{$titulo} {$curso->nombre} {$curso->anio}").'.pdf"',
            ]);
        }

        // El respaldo solo queda si el PDF se generó (su folio va impreso en el PDF)
        [$respaldo, $contenido] = DB::transaction(function () use ($request, $curso, $secciones, $firmas) {
            $numero = LibroRespaldo::withTrashed()->where('curso_id', $curso->id)->count() + 1;
            $respaldo = LibroRespaldo::create([
                'curso_id' => $curso->id,
                'user_id' => $request->user()->id,
                'hash' => $firmas['hash'],
                'folio' => sprintf('LC-%d-%d-%03d', $curso->anio, $curso->id, $numero),
                'secciones' => array_column($secciones, 'clave'),
            ]);

            return [$respaldo, $this->renderPdf($request, $curso, $secciones, $firmas, $respaldo)];
        });

        return response($contenido, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.Str::slug("libro {$curso->nombre} {$curso->anio} {$respaldo->folio}").'.pdf"',
        ]);
    }

    /** Memoria mínima para generar el PDF del libro. */
    private const PDF_MEMORIA = 512 * 1048576;

    /** "128M" / "1G" / "-1" → bytes (-1 = sin límite). */
    private function bytes(string|false $valor): int
    {
        $valor = trim((string) $valor);
        if ($valor === '' || $valor === '-1') {
            return PHP_INT_MAX;
        }
        $n = (int) $valor;

        return match (strtolower(substr($valor, -1))) {
            'g' => $n * 1073741824,
            'm' => $n * 1048576,
            'k' => $n * 1024,
            default => $n,
        };
    }

    /**
     * Secciones de una pestaña del libro: la que tiene esa clave y las siguientes sin pestaña propia
     * (p. ej. "asistencia" + su resumen anual, "notas" + la hoja de cada asignatura), como en la vista.
     */
    private function grupo(array $secciones, string $clave): array
    {
        $grupo = [];
        foreach ($secciones as $s) {
            if ($s['clave'] === $clave) {
                $grupo[] = $s;
            } elseif ($grupo && empty($s['pestana'])) {
                $grupo[] = $s;
            } elseif ($grupo) {
                break;
            }
        }

        return $grupo;
    }

    /**
     * Certificados por estudiante en un solo PDF (una hoja cada uno), firmados por Dirección:
     * alumno regular, asistencia o calificaciones. ?estudiantes[]=ID (vacío = matrícula activa).
     */
    public function certificados(Request $request, int $curso)
    {
        $datos = $request->validate([
            'tipo' => 'required|in:'.implode(',', array_keys(self::CERTIFICADOS)),
            'estudiantes' => 'nullable|array',
            'estudiantes.*' => 'integer',
        ]);
        set_time_limit(180);

        $curso = $this->cargar($request, $curso);
        $matriculas = $curso->matriculas->filter(fn ($m) => empty($datos['estudiantes'])
            ? $m->estado === 'activa'
            : in_array($m->estudiante_id, $datos['estudiantes'], false))->values();
        abort_if($matriculas->isEmpty(), 422, 'Selecciona al menos un estudiante del curso.');

        $tipo = $datos['tipo'];
        $asistencia = $tipo === 'asistencia' ? Student360::asistencia($matriculas, $curso->anio) : [];
        $pases = $tipo === 'inspectoria'
            ? PaseInspectoria::vigentes()->where('curso_id', $curso->id)->whereIn('estudiante_id', $matriculas->pluck('estudiante_id'))
                ->orderBy('fecha')->orderBy('hora')->get()->groupBy('estudiante_id')
            : collect();
        $planillas = $tipo === 'notas' ? PlanillaNotas::delCurso($curso->id) : collect();
        $firmas = (new LibroCurso($curso, $request->user()))->firmas([]);

        $contenido = Pdf::loadView('pdf.certificados', [
            'tipo' => $tipo,
            'tituloCertificado' => self::CERTIFICADOS[$tipo],
            'curso' => $curso,
            'matriculas' => $matriculas,
            'asistencia' => $asistencia,
            'planillas' => $planillas,
            'pases' => $pases,
            'director' => $firmas['firmantes'][2]['nombre'] ?? null,
            'establecimiento' => ColegioActual::establecimiento($curso->colegio),
            'fecha' => now(),
            'usuario' => $request->user()->name,
        ])->setPaper('letter', 'portrait')->setOption('isFontSubsettingEnabled', true)->output();

        return response($contenido, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.Str::slug("certificados {$tipo} {$curso->nombre} {$curso->anio}").'.pdf"',
        ]);
    }

    public const CERTIFICADOS = [
        'alumno_regular' => 'Certificado de alumno regular',
        'asistencia' => 'Certificado de asistencia',
        'notas' => 'Certificado de calificaciones',
        'inspectoria' => 'Certificado de ingresos y salidas',
    ];

    private function renderPdf(Request $request, Curso $curso, array $secciones, array $firmas, ?LibroRespaldo $respaldo, ?string $reporte = null): string
    {
        return Pdf::loadView('pdf.libro', [
            'reporte' => $reporte,
            'curso' => $curso,
            'activas' => $curso->matriculas->where('estado', 'activa'),
            'tramos' => $curso->matriculas->chunk(22),
            'secciones' => $secciones,
            'firmas' => $firmas,
            'respaldo' => $respaldo,
            'establecimiento' => ColegioActual::establecimiento($curso->colegio),
            'generado' => now()->format('d-m-Y H:i'),
            'usuario' => $request->user()->name,
        ])->setPaper('letter', 'landscape')->setOption('isFontSubsettingEnabled', true)->output();
    }

    /** Verifica un código de respaldo impreso en un PDF firmado. */
    public function verificar(Request $request, string $hash)
    {
        $respaldo = LibroRespaldo::where('hash', $hash)->with(['curso', 'user:id,name'])->latest()->first();
        abort_unless($respaldo && $this->visibles($request)->whereKey($respaldo->curso_id)->exists(), 404, 'El código no corresponde a ningún respaldo de sus cursos.');

        return [
            'folio' => $respaldo->folio,
            'curso' => $respaldo->curso->nombre.' '.$respaldo->curso->anio,
            'generado_por' => $respaldo->user?->name,
            'fecha' => $respaldo->created_at->format('Y-m-d H:i'),
            'secciones' => $respaldo->secciones,
        ];
    }

    private function cargar(Request $request, int $curso): Curso
    {
        $curso = $this->visibles($request)
            ->with([
                'profesorJefe:id,name,email',
                'colegio:id,rbd,nombre,comuna,region,dependencia',
                'asignaciones' => fn ($q) => $q->with(['asignatura:id,nombre,codigo,color', 'docente:id,name']),
                'matriculas' => fn ($q) => $q->with('estudiante')->orderBy('numero_lista'),
            ])
            ->findOrFail($curso);

        $curso->setRelation('asignaciones', $curso->asignaciones->sortBy('asignatura.nombre')->values());

        return $curso;
    }

    /** Cursos que puede abrir quien consulta. */
    private function visibles(Request $request): Builder
    {
        return Curso::visiblesPara($request->user(), Permisos::VER_LIBROS);
    }
}

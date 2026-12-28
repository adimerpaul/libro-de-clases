<?php

namespace App\Http\Controllers;

use App\Models\Curso;
use App\Models\Matricula;
use App\Models\User;
use App\Support\AsistenciaMensual;
use App\Support\Certificados;
use App\Support\ColegioActual;
use App\Support\LibroCurso;
use App\Support\Permisos;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Certificados y constancias en PDF, de estudiantes (por curso) y de docentes. Catálogo en App\Support\Certificados. */
class CertificadoController extends Controller
{
    public function catalogos(Request $request)
    {
        $user = $request->user();
        $anio = $request->integer('anio') ?: (int) now()->year;
        $tipos = Certificados::opciones($user);
        $funcionarios = Certificados::opciones($user, Certificados::FUNCIONARIO);

        return [
            'tipos' => $tipos,
            'tipos_funcionario' => $funcionarios,
            'cursos' => $tipos ? Curso::ordenar($this->cursos($user)->where('anio', $anio)->with('colegio:id,nombre')->get())
                ->map(fn (Curso $c) => ['id' => $c->id, 'nombre' => $c->nombre, 'colegio_id' => $c->colegio_id, 'colegio' => $c->colegio?->nombre])->values() : [],
            'docentes' => $funcionarios ? User::permission(Permisos::DICTAR_CLASES)->orderBy('name')->get(['id', 'name']) : [],
        ];
    }

    public function nomina(Request $request, int $curso)
    {
        return $this->cursos($request->user())->findOrFail($curso)->matriculas()->with('estudiante')->orderBy('numero_lista')->get()
            ->filter(fn (Matricula $m) => $m->estudiante)
            ->map(fn (Matricula $m) => ['id' => $m->estudiante_id, 'numero_lista' => $m->numero_lista, 'nombre' => $m->estudiante->nombre_completo, 'estado' => $m->estado])
            ->values();
    }

    /**
     * Un solo PDF con una hoja por estudiante. ?tipo=&estudiantes[]=ID; sin estudiantes, los de matrícula
     * activa (en la constancia de retiro, los retirados) que tengan registros que certificar.
     */
    public function estudiantes(Request $request, int $curso)
    {
        $datos = $request->validate([
            'tipo' => ['required', Rule::in(array_keys(Certificados::ESTUDIANTE))],
            'estudiantes' => 'nullable|array',
            'estudiantes.*' => 'integer',
        ]);
        $tipo = $datos['tipo'];
        abort_unless(Certificados::puede($request->user(), $tipo), 403, 'No tienes permiso para emitir este documento.');
        $this->prepararPdf();

        $curso = $this->cursos($request->user(), $tipo)
            ->with(['colegio', 'profesorJefe:id,name', 'matriculas' => fn ($q) => $q->with('estudiante')->orderBy('numero_lista')])
            ->findOrFail($curso);
        $elegidos = $datos['estudiantes'] ?? [];
        $matriculas = $curso->matriculas->filter(fn (Matricula $m) => $m->estudiante && ($elegidos
            ? in_array($m->estudiante_id, $elegidos, false)
            : ($m->estado === 'activa') === ($tipo !== 'retiro')))->values();
        abort_if($elegidos && $matriculas->isEmpty(), 422, 'Selecciona al menos un estudiante del curso.');

        $certificados = new Certificados($curso, now());
        $comun = $this->emisor($curso, $request->user());
        $sinDatos = [];
        $hojas = [];
        foreach ($matriculas as $m) {
            $contenido = $certificados->estudiante($tipo, $m);
            if (! $contenido) {
                $sinDatos[] = $m->estudiante->nombre_completo;

                continue;
            }
            $e = $m->estudiante;
            $hojas[] = $contenido + $comun + [
                'folio' => "{$curso->anio}-{$curso->id}-{$m->id}",
                'nombre' => trim("{$e->nombres} {$e->apellido_paterno} {$e->apellido_materno}"),
                'run' => $e->run,
            ];
        }
        abort_if($elegidos && $sinDatos, 422, 'Sin registros para este documento: '.implode(' · ', $sinDatos).'.');
        abort_if(! $hojas, 422, 'Ningún estudiante del curso tiene registros para este documento.');

        return $this->pdf($request, $tipo, $hojas, "{$curso->nombre} {$curso->anio}");
    }

    /** Certificado de un docente (?tipo=&anio=): una hoja por colegio donde tiene registros. */
    public function funcionario(Request $request, int $usuario)
    {
        $datos = $request->validate([
            'tipo' => ['required', Rule::in(array_keys(Certificados::FUNCIONARIO))],
            'anio' => 'nullable|integer|between:2000,2100',
        ]);
        $tipo = $datos['tipo'];
        abort_unless(Certificados::puede($request->user(), $tipo), 403, 'No tienes permiso para emitir este documento.');
        $anio = (int) ($datos['anio'] ?? now()->year);
        $docente = User::findOrFail($usuario);

        $registros = Certificados::registrosFuncionario($tipo, $docente, $anio);
        abort_if($registros->isEmpty(), 422, "{$docente->name} no tiene registros para este documento en {$anio}.");
        $this->prepararPdf();

        $hojas = $registros->groupBy('colegio_id')->map(function (Collection $propios) use ($tipo, $anio, $docente, $request) {
            $curso = $tipo === 'jefatura' ? $propios->first() : $propios->first()->curso;

            return Certificados::funcionario($tipo, $propios, $anio) + $this->emisor($curso, $request->user()) + [
                'folio' => "{$anio}-F{$docente->id}-{$curso->colegio_id}",
                'nombre' => $docente->name,
                'run' => $docente->run,
            ];
        })->values()->all();

        return $this->pdf($request, $tipo, $hojas, "{$docente->name} {$anio}");
    }

    /**
     * Cursos para certificar. Un permiso propio del documento (pie.ver, emocional.ver, anotaciones.ver) vale
     * para todo el colegio; el resto sigue la regla del libro (libros.ver o los cursos del docente).
     */
    private function cursos(User $user, ?string $tipo = null): Builder
    {
        $permisos = collect(Certificados::ESTUDIANTE)->when($tipo, fn ($c) => $c->only([$tipo]))->pluck(3)->filter()->unique();
        $todos = $permisos->contains(fn ($p) => $user->tienePermiso($p));

        return $todos ? Curso::query() : Curso::visiblesPara($user, Permisos::VER_LIBROS);
    }

    /** Establecimiento y director(a) que firma. */
    private function emisor(Curso $curso, User $user): array
    {
        $curso->loadMissing(['colegio', 'profesorJefe:id,name', 'matriculas.estudiante']);

        return [
            'establecimiento' => ColegioActual::establecimiento($curso->colegio),
            'director' => (new LibroCurso($curso, $user))->firmas([])['firmantes'][2]['nombre'] ?? null,
        ];
    }

    /** dompdf arma todo en memoria: un curso completo con tablas puede pasar los 128 MB por defecto. */
    private function prepararPdf(): void
    {
        set_time_limit(180);
        $limite = ini_parse_quantity(ini_get('memory_limit'));
        if ($limite > 0 && $limite < 512 * 1048576) {
            ini_set('memory_limit', '512M');
        }
    }

    private function pdf(Request $request, string $tipo, array $hojas, string $detalle): Response
    {
        $titulo = Certificados::titulo($tipo);
        $contenido = Pdf::loadView('pdf.certificados', [
            'titulo' => $titulo,
            'detalle' => $detalle,
            'hojas' => $hojas,
            'fecha' => now(),
            'usuario' => $request->user()->name,
            'run' => fn (?string $run) => AsistenciaMensual::run($run) ?: '—',
        ])->setPaper('letter', 'portrait')->setOption('isFontSubsettingEnabled', true)->output();

        return response($contenido, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.Str::slug("{$titulo} {$detalle}").'.pdf"',
        ]);
    }
}

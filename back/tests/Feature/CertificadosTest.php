<?php

use App\Models\Anotacion;
use App\Models\Asignacion;
use App\Models\Asignatura;
use App\Models\AsistenciaDiaria;
use App\Models\Curso;
use App\Models\DiagnosticoSocioemocional;
use App\Models\Estudiante;
use App\Models\EvaluacionNota;
use App\Models\Matricula;
use App\Models\Nota;
use App\Models\PieCaso;
use App\Models\User;
use App\Support\Certificados;
use App\Support\Permisos;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    Permisos::sincronizar();
    $usuario = fn ($n, ...$permisos) => User::create(['name' => $n, 'email' => "{$n}@demo.cl", 'password' => 'demo123'])->givePermissionTo($permisos);
    $this->utp = $usuario('utp', Permisos::VER_LIBROS, 'docentes.ver');
    $this->docente = $usuario('docente', Permisos::DICTAR_CLASES);
    $this->pie = $usuario('pie', 'pie.ver');
    $this->convivencia = $usuario('convivencia', 'anotaciones.ver', 'emocional.ver');

    $this->anterior = Curso::create(['anio' => 2025, 'nivel' => '4° Básico', 'letra' => 'A']);
    $this->curso = Curso::create(['anio' => 2026, 'nivel' => '5° Básico', 'letra' => 'A', 'profesor_jefe_id' => $this->docente->id]);
    $this->ajeno = Curso::create(['anio' => 2026, 'nivel' => '6° Básico', 'letra' => 'A']);
    $this->lenguaje = Asignatura::create(['nombre' => 'Lenguaje', 'codigo' => 'LEN-T']);
    $this->asignacion = Asignacion::create(['curso_id' => $this->curso->id, 'asignatura_id' => $this->lenguaje->id, 'docente_id' => $this->docente->id, 'horas_semanales' => 8]);

    $est = fn ($n, $run) => Estudiante::create(['nombres' => $n, 'apellido_paterno' => 'Pérez', 'run' => $run, 'fecha_nacimiento' => '2015-01-01', 'sexo' => 'F']);
    $this->ana = $est('Ana', '11111111-1');
    $this->eva = $est('Eva', '22222222-2');
    Matricula::create(['estudiante_id' => $this->ana->id, 'curso_id' => $this->anterior->id, 'numero_lista' => 1, 'fecha_matricula' => '2025-03-03', 'estado' => 'activa']);
    $this->mAna = Matricula::create(['estudiante_id' => $this->ana->id, 'curso_id' => $this->curso->id, 'numero_lista' => 1, 'fecha_matricula' => '2026-03-04', 'estado' => 'activa']);
    $this->mEva = Matricula::create(['estudiante_id' => $this->eva->id, 'curso_id' => $this->curso->id, 'numero_lista' => 2, 'fecha_matricula' => '2026-03-02', 'fecha_retiro' => '2026-03-05', 'estado' => 'retirada', 'motivo_retiro' => 'Motivo reservado']);
});

function hoja(string $tipo, Matricula $m): ?array
{
    return (new Certificados(test()->curso->fresh()->load('matriculas.estudiante'), now()))->estudiante($tipo, $m->fresh());
}

function emitir(User $user, string $tipo, ?Estudiante $e = null, ?Curso $curso = null)
{
    return test()->actingAs($user, 'sanctum')->getJson('/api/certificados/cursos/'.($curso ?? test()->curso)->id.'?'.http_build_query(array_filter(['tipo' => $tipo, 'estudiantes' => $e ? [$e->id] : null])));
}

it('cada perfil ve y emite solo los documentos que le corresponden', function () {
    $tipos = fn ($u) => $this->actingAs($u, 'sanctum')->getJson('/api/certificados/catalogos?anio=2026')->assertOk();

    expect($tipos($this->docente)->json('tipos.*.value'))->toContain('alumno_regular', 'notas')->not->toContain('participacion_pie', 'convivencia', 'desarrollo', 'concentracion')
        ->and($tipos($this->docente)->json('cursos.*.id'))->toBe([$this->curso->id])
        ->and($tipos($this->docente)->json('docentes'))->toBe([])
        ->and($tipos($this->pie)->json('tipos.*.value'))->toBe(['participacion_pie', 'avance_pie'])
        ->and($tipos($this->pie)->json('cursos'))->toHaveCount(2)
        ->and($tipos($this->utp)->json('tipos_funcionario.*.value'))->toBe(['jefatura', 'carga_horaria']);

    emitir($this->docente, 'convivencia', $this->ana)->assertForbidden();
    emitir($this->utp, 'avance_pie', $this->ana)->assertForbidden();
    emitir($this->pie, 'alumno_regular', $this->ana)->assertForbidden();
    emitir($this->docente, 'alumno_regular', null, $this->ajeno)->assertNotFound();
    emitir($this->utp, 'inventado')->assertUnprocessable();
    $this->actingAs($this->docente, 'sanctum')->getJson("/api/certificados/funcionarios/{$this->docente->id}?tipo=jefatura")->assertForbidden();
});

it('matrícula, permanencia y retiro salen del historial del estudiante', function () {
    foreach (['matricula', 'permanencia', 'alumno_regular'] as $tipo) {
        emitir($this->utp, $tipo, $this->ana)->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }
    expect(array_column(hoja('permanencia', $this->mAna)['tablas'][0][2], 0))->toBe(['2025', '2026']);

    // La constancia de retiro es solo para retirados y no publica el motivo
    emitir($this->utp, 'retiro', $this->ana)->assertUnprocessable();
    emitir($this->utp, 'retiro')->assertOk();
    expect(hoja('retiro', $this->mEva)['texto'])->toContain('05-03-2026')->not->toContain('reservado');
});

it('atrasos e inasistencias cuentan solo los días en que estaba matriculado', function () {
    $lista = fn ($fecha, $ana, $eva) => collect([[$this->ana, $ana], [$this->eva, $eva]])->filter(fn ($f) => $f[1])->each(fn ($f) => AsistenciaDiaria::create(
        ['curso_id' => $this->curso->id, 'estudiante_id' => $f[0]->id, 'fecha' => $fecha, 'estado' => $f[1], 'registrado_por_id' => $this->docente->id]));
    $lista('2026-03-03', null, 'P');   // Ana ingresa el 4
    $lista('2026-03-04', 'T', 'A');
    $lista('2026-03-05', 'A', null);   // Eva se retira el 5
    $lista('2026-03-06', 'P', null);

    expect(hoja('asistencia', $this->mAna)['texto'])->toContain('66,7 %')->toContain('2 de 3 días')
        ->and(hoja('atrasos', $this->mAna)['tablas'][0][2])->toBe([['Marzo', '1', '04']])
        ->and(hoja('inasistencias', $this->mAna)['tablas'][0][2])->toBe([['Marzo', '1', '05']])
        ->and(hoja('inasistencias', $this->mEva)['texto'])->toContain('**1** inasistencia(s) en 2 días lectivos');
    emitir($this->utp, 'inasistencias')->assertOk();
});

it('la concentración reúne las notas de cada año y el rendimiento compara con el curso', function () {
    emitir($this->utp, 'concentracion', $this->ana)->assertUnprocessable();

    $previa = Asignacion::create(['curso_id' => $this->anterior->id, 'asignatura_id' => $this->lenguaje->id, 'docente_id' => $this->docente->id]);
    foreach ([[$previa, '2025-04-01', 6.0], [$this->asignacion, '2026-04-01', 3.5]] as [$asignacion, $fecha, $nota]) {
        $ev = EvaluacionNota::create(['asignacion_id' => $asignacion->id, 'docente_id' => $this->docente->id, 'nombre' => 'Prueba', 'fecha' => $fecha, 'periodo' => 1, 'coeficiente' => 1, 'promedia' => true]);
        Nota::create(['evaluacion_id' => $ev->id, 'estudiante_id' => $this->ana->id, 'nota' => $nota, 'registrado_por_id' => $this->docente->id]);
    }
    $tablas = hoja('concentracion', $this->mAna)['tablas'];
    expect(array_column($tablas, 0))->toBe(['2025 · 4° Básico A', '2026 · 5° Básico A'])
        ->and(end($tablas[0][2][0]))->toBe('6,0')
        ->and(end($tablas[1][2][0]))->toBe(['t' => '3,5', 'c' => 'rojo']);
    foreach (['concentracion', 'rendimiento', 'notas'] as $tipo) {
        emitir($this->utp, $tipo, $this->ana)->assertOk();
    }
});

it('los documentos sensibles no revelan diagnóstico ni descripciones', function () {
    emitir($this->pie, 'participacion_pie', $this->ana)->assertUnprocessable();
    $caso = PieCaso::create(['estudiante_id' => $this->ana->id, 'anio' => 2026, 'estado' => 'en_evaluacion', 'diagnostico' => 'Discapacidad visual', 'tipo_nee' => 'permanente', 'fecha_ingreso' => '2026-03-10', 'apoyos' => ['PACI']]);
    emitir($this->pie, 'participacion_pie', $this->ana)->assertUnprocessable();
    $caso->update(['estado' => 'activo']);
    foreach (['participacion_pie', 'avance_pie'] as $tipo) {
        emitir($this->pie, $tipo, $this->ana)->assertOk();
        expect(json_encode(hoja($tipo, $this->mAna), JSON_UNESCAPED_UNICODE))->not->toContain('visual')->not->toContain('permanente');
    }

    Anotacion::create(['estudiante_id' => $this->ana->id, 'curso_id' => $this->curso->id, 'autor_id' => $this->docente->id, 'tipo' => 'negativa', 'categoria' => 'agresion', 'gravedad' => 'grave', 'fecha' => '2026-04-01', 'descripcion' => 'Empujó a Pedro']);
    DiagnosticoSocioemocional::create(['estudiante_id' => $this->ana->id, 'curso_id' => $this->curso->id, 'anio' => 2026, 'periodo' => 'inicial', 'fecha' => '2026-04-01', 'autoconciencia' => 60, 'autorregulacion' => 80]);
    expect(json_encode(hoja('convivencia', $this->mAna)))->toContain('Grave')->not->toContain('Pedro')
        ->and(hoja('desarrollo', $this->mAna)['tablas'][1][2][0])->toBe(['Aprendizaje socioemocional personal', '70 %']);
    emitir($this->convivencia, 'convivencia', $this->ana)->assertOk();
    emitir($this->convivencia, 'desarrollo', $this->ana)->assertOk();
});

it('emite la jefatura y la carga horaria de un docente', function () {
    $pedir = fn ($tipo, $anio) => $this->actingAs($this->utp, 'sanctum')->getJson("/api/certificados/funcionarios/{$this->docente->id}?tipo={$tipo}&anio={$anio}");
    $pedir('jefatura', 2026)->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $pedir('carga_horaria', 2026)->assertOk();
    $pedir('jefatura', 2024)->assertUnprocessable();

    $registros = Certificados::registrosFuncionario('carga_horaria', $this->docente, 2026);
    expect(Certificados::funcionario('carga_horaria', $registros, 2026)['tablas'][0][2])->toBe([['5° Básico A', 'Lenguaje', '8'], ['Total', '', '8']]);
});

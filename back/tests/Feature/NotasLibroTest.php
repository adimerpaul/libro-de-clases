<?php

use App\Models\Asignacion;
use App\Models\Asignatura;
use App\Models\Colegio;
use App\Models\Curso;
use App\Models\Estudiante;
use App\Models\EvaluacionNota;
use App\Models\Matricula;
use App\Models\User;
use App\Support\EscalaNotas;
use App\Support\Permisos;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    Permisos::sincronizar();
    $anio = (int) now()->year;

    $this->docente = User::create(['name' => 'Profe Mate', 'email' => 'mate@demo.cl', 'password' => 'demo123'])->givePermissionTo(Permisos::DICTAR_CLASES);
    $this->otro = User::create(['name' => 'Otro', 'email' => 'otro@demo.cl', 'password' => 'demo123'])->givePermissionTo(Permisos::DICTAR_CLASES);
    $this->utp = User::create(['name' => 'UTP', 'email' => 'utp@demo.cl', 'password' => 'demo123'])->givePermissionTo(['notas.ver', 'notas.crear', 'notas.editar']);
    $this->direccion = User::create(['name' => 'Dir', 'email' => 'dir@demo.cl', 'password' => 'demo123'])->givePermissionTo('notas.ver');

    $curso = Curso::create(['anio' => $anio, 'nivel' => '6° Básico', 'letra' => 'A']);
    $this->asignacion = Asignacion::create(['curso_id' => $curso->id, 'asignatura_id' => Asignatura::create(['nombre' => 'Matemática', 'codigo' => 'MAT-N'])->id, 'docente_id' => $this->docente->id]);

    $est = fn ($n, $run) => Estudiante::create(['nombres' => $n, 'apellido_paterno' => 'Pérez', 'run' => $run, 'fecha_nacimiento' => '2014-01-01']);
    $this->e1 = $est('Ana', '11111111-1');
    $this->e2 = $est('Beto', '22222222-2');
    $this->retirado = $est('Caro', '33333333-3');
    Matricula::create(['estudiante_id' => $this->e1->id, 'curso_id' => $curso->id, 'numero_lista' => 1, 'fecha_matricula' => now()->toDateString(), 'estado' => 'activa']);
    Matricula::create(['estudiante_id' => $this->e2->id, 'curso_id' => $curso->id, 'numero_lista' => 2, 'fecha_matricula' => now()->toDateString(), 'estado' => 'activa']);
    Matricula::create(['estudiante_id' => $this->retirado->id, 'curso_id' => $curso->id, 'numero_lista' => 3, 'fecha_matricula' => now()->toDateString(), 'estado' => 'retirada']);
});

function comoNotas(User $user)
{
    $token = test()->postJson('/api/login', ['email' => $user->email, 'password' => 'demo123'])->json('token');
    app('auth')->forgetGuards();

    return test()->withToken($token);
}

function evaluacion(array $datos = []): int
{
    $res = comoNotas(test()->docente)->postJson('/api/notas/planilla/'.test()->asignacion->id.'/evaluaciones', $datos + [
        'nombre' => 'Prueba fracciones', 'fecha' => now()->year.'-04-10', 'periodo' => 1,
    ])->assertOk();

    return collect($res->json('columnas'))->last()['id'];
}

test('promedio ponderado a un decimal, mitad hacia arriba', function () {
    expect(EscalaNotas::promedioPonderado([[6.0, 1], [5.0, 2]]))->toBe(5.3)
        ->and(EscalaNotas::promedioPonderado([[6.5, 1], [6.0, 1]]))->toBe(6.3)
        ->and(EscalaNotas::promedioPonderado([[null, 1]]))->toBeNull();
});

test('el docente crea evaluaciones, digita notas y la planilla calcula promedios', function () {
    $a = evaluacion();
    $b = evaluacion(['nombre' => 'Diagnóstico', 'promedia' => false]);
    $c = evaluacion(['nombre' => 'Prueba coef. 2', 'coeficiente' => 2]);
    $d = evaluacion(['nombre' => 'Ecuaciones', 'periodo' => 2, 'fecha' => now()->year.'-09-01']);
    $url = '/api/notas/planilla/'.$this->asignacion->id;

    $res = comoNotas($this->docente)->putJson($url, ['notas' => [
        ['evaluacion_id' => $a, 'estudiante_id' => $this->e1->id, 'nota' => 6.0],
        ['evaluacion_id' => $b, 'estudiante_id' => $this->e1->id, 'nota' => 2.0],
        ['evaluacion_id' => $c, 'estudiante_id' => $this->e1->id, 'nota' => 5.0],
        ['evaluacion_id' => $d, 'estudiante_id' => $this->e1->id, 'nota' => 7.0],
        ['evaluacion_id' => $a, 'estudiante_id' => $this->e2->id, 'nota' => 3.4],
    ]])->assertOk();

    $e1 = collect($res->json('estudiantes'))->firstWhere('id', $this->e1->id);
    // 1° semestre: (6,0 + 5,0×2) / 3 = 5,33 → 5,3 (el diagnóstico no promedia); anual: (5,3 + 7,0) / 2 = 6,15 → 6,2
    expect($e1['promedios'])->toEqual(['periodos' => [1 => 5.3, 2 => 7.0], 'final' => 6.2])
        ->and($res->json('regimen'))->toBe('semestral')->and($res->json('periodos'))->toHaveCount(2);

    // Borrar una nota = enviar null
    comoNotas($this->docente)->putJson($url, ['notas' => [['evaluacion_id' => $a, 'estudiante_id' => $this->e2->id, 'nota' => null]]])->assertOk();
    expect(collect(comoNotas($this->docente)->getJson($url)->json('estudiantes'))->firstWhere('id', $this->e2->id)['promedios']['final'])->toBeNull();
});

test('valida la escala y solo estudiantes con matrícula activa', function () {
    $a = evaluacion();
    $url = '/api/notas/planilla/'.$this->asignacion->id;

    comoNotas($this->docente)->putJson($url, ['notas' => [['evaluacion_id' => $a, 'estudiante_id' => $this->e1->id, 'nota' => 7.5]]])->assertUnprocessable();
    comoNotas($this->docente)->putJson($url, ['notas' => [['evaluacion_id' => $a, 'estudiante_id' => $this->e1->id, 'nota' => 6.55]]])->assertUnprocessable();
    comoNotas($this->docente)->putJson($url, ['notas' => [['evaluacion_id' => $a, 'estudiante_id' => $this->retirado->id, 'nota' => 5]]])->assertStatus(422);
});

test('permisos: otro docente no entra, Dirección solo consulta y UTP corrige', function () {
    $a = evaluacion();
    $url = '/api/notas/planilla/'.$this->asignacion->id;
    $nota = ['notas' => [['evaluacion_id' => $a, 'estudiante_id' => $this->e1->id, 'nota' => 5.5]]];

    comoNotas($this->otro)->getJson('/api/notas/asignaciones')->assertOk()->assertJsonCount(0);
    comoNotas($this->otro)->getJson($url)->assertForbidden();
    comoNotas($this->otro)->putJson($url, $nota)->assertForbidden();

    comoNotas($this->direccion)->getJson($url)->assertOk()->assertJsonPath('puede.editar', false);
    comoNotas($this->direccion)->putJson($url, $nota)->assertForbidden();
    comoNotas($this->direccion)->deleteJson("/api/notas/evaluaciones/{$a}")->assertForbidden();

    comoNotas($this->utp)->putJson($url, $nota)->assertOk();
    comoNotas($this->utp)->deleteJson("/api/notas/evaluaciones/{$a}")->assertForbidden(); // sin notas.eliminar
    comoNotas($this->docente)->deleteJson("/api/notas/evaluaciones/{$a}")->assertOk()->assertJsonCount(0, 'columnas');
});

test('las notas aparecen en el libro de clases con promedios por semestre', function () {
    $a = evaluacion();
    comoNotas($this->docente)->putJson('/api/notas/planilla/'.$this->asignacion->id, ['notas' => [
        ['evaluacion_id' => $a, 'estudiante_id' => $this->e1->id, 'nota' => 6.5],
    ]])->assertOk();

    $secciones = collect(comoNotas($this->docente)->getJson('/api/libros/'.$this->asignacion->curso_id)->assertOk()->json('secciones'));
    $hoja = $secciones->firstWhere('clave', 'notas-MAT-N');
    expect($hoja)->not->toBeNull()
        ->and($hoja['tablas'][0]['filas'][0][2]['t'])->toBe('6,5')
        ->and($hoja['tablas'][1]['columnas'][3][0])->toBe('Anual')
        ->and($hoja['tablas'][1]['filas'][0][3]['t'])->toBe('6,5')
        ->and($secciones->firstWhere('clave', 'notas'))->not->toBeNull();
});

test('con régimen trimestral hay tres períodos y al cambiarlo las evaluaciones se reubican por fecha', function () {
    $colegio = Colegio::find($this->asignacion->colegio_id);
    $colegio->update(['regimen_evaluacion' => 'trimestral']);
    $url = '/api/notas/planilla/'.$this->asignacion->id;

    $jun = evaluacion(['nombre' => 'Junio', 'fecha' => now()->year.'-06-10', 'periodo' => 2]);
    $oct = evaluacion(['nombre' => 'Octubre', 'fecha' => now()->year.'-10-10', 'periodo' => 3]);
    $res = comoNotas($this->docente)->putJson($url, ['notas' => [
        ['evaluacion_id' => $jun, 'estudiante_id' => $this->e1->id, 'nota' => 5.0],
        ['evaluacion_id' => $oct, 'estudiante_id' => $this->e1->id, 'nota' => 7.0],
    ]])->assertOk()->assertJsonPath('regimen', 'trimestral')->assertJsonCount(3, 'periodos');
    expect(collect($res->json('estudiantes'))->firstWhere('id', $this->e1->id)['promedios'])
        ->toEqual(['periodos' => [1 => null, 2 => 5.0, 3 => 7.0], 'final' => 6.0]);

    // Libro: columnas 1° Trim., 2° Trim., 3° Trim. y Anual
    $hoja = collect(comoNotas($this->docente)->getJson('/api/libros/'.$this->asignacion->curso_id)->json('secciones'))->firstWhere('clave', 'notas-MAT-N');
    expect(collect($hoja['tablas'][1]['columnas'])->pluck(0)->all())->toBe(['N°', '1° Trim.', '2° Trim.', '3° Trim.', 'Anual']);

    // Período 3 no existe en semestral
    $colegio->update(['regimen_evaluacion' => 'semestral']);
    comoNotas($this->docente)->postJson($url.'/evaluaciones', ['nombre' => 'X', 'periodo' => 3])->assertUnprocessable();
});

test('cambiar el régimen en Colegios reubica las evaluaciones con fecha en su nuevo período', function () {
    $oct = evaluacion(['nombre' => 'Octubre', 'fecha' => now()->year.'-10-10', 'periodo' => 2]);
    $admin = User::create(['name' => 'Admin', 'email' => 'admin-n@demo.cl', 'password' => 'demo123', 'colegio_id' => null])
        ->givePermissionTo(['colegios.ver', 'colegios.editar']);
    $colegio = Colegio::find($this->asignacion->colegio_id);

    comoNotas($admin)->putJson("/api/admin/colegios/{$colegio->id}", [
        'rbd' => $colegio->rbd, 'nombre' => $colegio->nombre, 'regimen_evaluacion' => 'trimestral',
    ])->assertOk()->assertJsonPath('regimen_evaluacion', 'trimestral');

    expect(EvaluacionNota::find($oct)->periodo)->toBe(3);
});

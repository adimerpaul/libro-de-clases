<?php

use App\Models\Asignacion;
use App\Models\Asignatura;
use App\Models\Curso;
use App\Models\ObjetivoAprendizaje;
use App\Models\Planificacion;
use App\Models\User;
use App\Support\Permisos;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    Permisos::sincronizar();
    $anio = (int) now()->year;

    $this->docente = User::create(['name' => 'Docente rural', 'email' => 'rural@demo.cl', 'password' => 'demo123'])
        ->givePermissionTo(Permisos::DICTAR_CLASES);
    $this->otro = User::create(['name' => 'Otro', 'email' => 'otro@demo.cl', 'password' => 'demo123'])
        ->givePermissionTo(Permisos::DICTAR_CLASES);
    $this->utp = User::create(['name' => 'UTP', 'email' => 'utp@demo.cl', 'password' => 'demo123'])
        ->givePermissionTo(['multigrado.ver', 'multigrado.crear', 'multigrado.editar']);
    $this->convivencia = User::create(['name' => 'Conv', 'email' => 'conv@demo.cl', 'password' => 'demo123']);

    $this->cie = Asignatura::create(['nombre' => 'Ciencias Naturales', 'codigo' => 'CIE-T']);
    $this->c1 = Curso::create(['anio' => $anio, 'nivel' => '1° Básico', 'letra' => 'R']);
    $this->c2 = Curso::create(['anio' => $anio, 'nivel' => '2° Básico', 'letra' => 'R']);
    $this->c3 = Curso::create(['anio' => $anio, 'nivel' => '3° Básico', 'letra' => 'R']);
    $this->c7 = Curso::create(['anio' => $anio, 'nivel' => '7° Básico', 'letra' => 'R']);

    foreach ([$this->c1, $this->c2, $this->c7] as $c) {
        Asignacion::create(['curso_id' => $c->id, 'asignatura_id' => $this->cie->id, 'docente_id' => $this->docente->id]);
    }
    Asignacion::create(['curso_id' => $this->c3->id, 'asignatura_id' => $this->cie->id, 'docente_id' => $this->otro->id]);

    $oa = fn ($codigo, $nivel) => ObjetivoAprendizaje::create([
        'codigo' => $codigo, 'nivel' => $nivel, 'asignatura_id' => $this->cie->id,
        'texto' => "Texto oficial {$codigo}", 'version_curricular' => 'Bases 2012',
    ]);
    $this->oa1 = $oa('T-CN01-OA-01', '1° Básico');
    $this->oa2 = $oa('T-CN02-OA-01', '2° Básico');
});

function comoMg(User $user)
{
    $token = test()->postJson('/api/login', ['email' => $user->email, 'password' => 'demo123'])->json('token');
    app('auth')->forgetGuards();

    return test()->withToken($token);
}

function planMg(array $cambios = []): array
{
    return $cambios + [
        'asignatura_id' => test()->cie->id,
        'fecha' => now()->toDateString(),
        'hora_inicio' => '08:30',
        'tema' => 'Seres vivos del entorno',
        'contexto' => 'Agricultura y huerto',
        'metodologias' => ['estaciones', 'tutoria'],
        'recursos' => ['guia_comun'],
        'cursos' => [
            ['curso_id' => test()->c2->id, 'objetivo_aprendizaje_id' => test()->oa2->id, 'actividad' => 'Clasificar', 'apoyo' => 'autonomo'],
            ['curso_id' => test()->c1->id, 'objetivo_aprendizaje_id' => test()->oa1->id, 'actividad' => 'Observar', 'apoyo' => 'mediacion'],
        ],
    ];
}

test('el docente crea una planificación multigrado con snapshot del OA oficial', function () {
    $res = comoMg($this->docente)->postJson('/api/multigrado/planificaciones', planMg([
        'cursos' => [
            ['curso_id' => $this->c2->id, 'objetivo_aprendizaje_id' => $this->oa2->id, 'actividad' => 'Clasificar'],
            // El texto del OA lo pone el servidor, no el cliente
            ['curso_id' => $this->c1->id, 'objetivo_aprendizaje_id' => $this->oa1->id, 'oa_texto' => 'Inventado'],
        ],
    ]))->assertCreated()
        ->assertJsonPath('estado', 'borrador')
        ->assertJsonPath('niveles.0.nivel', '1° Básico')
        ->assertJsonPath('niveles.0.oa_texto', 'Texto oficial T-CN01-OA-01')
        ->assertJsonPath('niveles.0.oa_version', 'Bases 2012');

    // El snapshot se mantiene aunque cambie el catálogo
    $this->oa1->update(['texto' => 'Texto nuevo']);
    comoMg($this->docente)->putJson('/api/multigrado/planificaciones/'.$res->json('id'), planMg())
        ->assertOk()->assertJsonPath('niveles.0.oa_texto', 'Texto oficial T-CN01-OA-01');
});

test('valida niveles, carga docente y OA del nivel', function () {
    comoMg($this->docente)->postJson('/api/multigrado/planificaciones', planMg(['cursos' => [['curso_id' => $this->c1->id]]]))
        ->assertUnprocessable();
    comoMg($this->docente)->postJson('/api/multigrado/planificaciones', planMg(['cursos' => [['curso_id' => $this->c1->id], ['curso_id' => $this->c7->id]]]))
        ->assertStatus(422);
    // 3° Básico lo dicta otro docente
    comoMg($this->docente)->postJson('/api/multigrado/planificaciones', planMg(['cursos' => [['curso_id' => $this->c1->id], ['curso_id' => $this->c3->id]]]))
        ->assertForbidden();
    // OA de otro nivel
    comoMg($this->docente)->postJson('/api/multigrado/planificaciones', planMg(['cursos' => [
        ['curso_id' => $this->c1->id, 'objetivo_aprendizaje_id' => $this->oa2->id], ['curso_id' => $this->c2->id],
    ]]))->assertStatus(422);
    // UTP (multigrado.crear) arma el aula con cualquier curso
    comoMg($this->utp)->postJson('/api/multigrado/planificaciones', planMg(['cursos' => [['curso_id' => $this->c1->id], ['curso_id' => $this->c3->id]]]))
        ->assertCreated();
});

test('cada docente ve lo propio; UTP ve todo, revisa y Convivencia no entra', function () {
    $id = comoMg($this->docente)->postJson('/api/multigrado/planificaciones', planMg())->json('id');

    comoMg($this->otro)->getJson('/api/multigrado/planificaciones')->assertOk()->assertJsonCount(0);
    comoMg($this->otro)->getJson("/api/multigrado/planificaciones/{$id}")->assertForbidden();
    comoMg($this->convivencia)->getJson('/api/multigrado/planificaciones')->assertForbidden();
    comoMg($this->utp)->getJson('/api/multigrado/planificaciones')->assertOk()->assertJsonCount(1);

    comoMg($this->docente)->postJson("/api/multigrado/planificaciones/{$id}/revisar", ['estado' => 'aprobada'])->assertForbidden();
    comoMg($this->docente)->postJson("/api/multigrado/planificaciones/{$id}/enviar")->assertOk()->assertJsonPath('estado', 'enviada');
    comoMg($this->utp)->postJson("/api/multigrado/planificaciones/{$id}/revisar", ['estado' => 'observada'])->assertUnprocessable();
    comoMg($this->utp)->postJson("/api/multigrado/planificaciones/{$id}/revisar", ['estado' => 'aprobada'])
        ->assertOk()->assertJsonPath('estado', 'aprobada')->assertJsonPath('revisor.name', 'UTP');

    // Editar lo aprobado lo devuelve a revisión
    comoMg($this->docente)->putJson("/api/multigrado/planificaciones/{$id}", planMg(['tema' => 'Otro tema']))
        ->assertOk()->assertJsonPath('estado', 'enviada');
});

test('registrar en el libro crea una clase por curso con su OA y bloquea la planificación', function () {
    $id = comoMg($this->docente)->postJson('/api/multigrado/planificaciones', planMg())->json('id');
    comoMg($this->docente)->postJson("/api/multigrado/planificaciones/{$id}/publicar")->assertOk()->assertJsonPath('estado', 'publicada');

    $clases = Planificacion::with('asignacion')->get();
    expect($clases)->toHaveCount(2)
        ->and($clases->pluck('asignacion.curso_id')->sort()->values()->all())->toBe([$this->c1->id, $this->c2->id])
        ->and($clases->firstWhere('asignacion.curso_id', $this->c1->id)->objetivo_aprendizaje_id)->toBe($this->oa1->id)
        ->and($clases->first()->estado)->toBe('realizada');

    comoMg($this->docente)->putJson("/api/multigrado/planificaciones/{$id}", planMg())->assertStatus(423);
    comoMg($this->docente)->deleteJson("/api/multigrado/planificaciones/{$id}")->assertStatus(423);
    comoMg($this->docente)->postJson("/api/multigrado/planificaciones/{$id}/publicar")->assertStatus(423);
});

test('no se registra sin OA en cada curso', function () {
    $id = comoMg($this->docente)->postJson('/api/multigrado/planificaciones', planMg(['cursos' => [
        ['curso_id' => $this->c1->id, 'objetivo_aprendizaje_id' => $this->oa1->id], ['curso_id' => $this->c2->id],
    ]]))->json('id');

    comoMg($this->docente)->postJson("/api/multigrado/planificaciones/{$id}/publicar")->assertStatus(422);
    expect(Planificacion::count())->toBe(0);
});

test('Microcentro: comparte y otro docente la duplica como borrador propio', function () {
    $id = comoMg($this->docente)->postJson('/api/multigrado/planificaciones', planMg())->json('id');
    comoMg($this->docente)->postJson("/api/multigrado/planificaciones/{$id}/compartir", ['compartir' => true])->assertOk();

    comoMg($this->otro)->getJson('/api/multigrado/microcentro')->assertOk()->assertJsonCount(1)
        ->assertJsonPath('0.tema', 'Seres vivos del entorno');
    // El otro docente solo tiene 3° Básico: no le alcanza para un aula de esos niveles
    comoMg($this->otro)->postJson("/api/multigrado/microcentro/{$id}/duplicar")->assertStatus(422);

    $copia = comoMg($this->utp)->postJson("/api/multigrado/microcentro/{$id}/duplicar")->assertCreated()
        ->assertJsonPath('estado', 'borrador')->assertJsonPath('origen_id', $id)->assertJsonCount(2, 'niveles');
    expect($copia->json('docente_id'))->toBe($this->utp->id);
});

test('la cobertura cuenta OA planificados y trabajados por curso', function () {
    $id = comoMg($this->docente)->postJson('/api/multigrado/planificaciones', planMg())->json('id');
    comoMg($this->docente)->postJson("/api/multigrado/planificaciones/{$id}/publicar")->assertOk();

    $res = comoMg($this->utp)->getJson('/api/multigrado/cobertura?asignatura_id='.$this->cie->id)->assertOk();
    $fila = collect($res->json('filas'))->firstWhere('curso_id', $this->c1->id);
    expect($fila['oa_nivel'])->toBe(1)->and($fila['trabajados'])->toBe(1)->and($fila['cobertura'])->toBe(100)
        ->and($res->json('publicadas'))->toBe(1);
});

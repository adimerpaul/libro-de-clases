<?php

use App\Models\Asignacion;
use App\Models\Asignatura;
use App\Models\AulaEntrega;
use App\Models\AulaSesion;
use App\Models\Colegio;
use App\Models\Curso;
use App\Models\Estudiante;
use App\Models\Matricula;
use App\Models\User;
use App\Support\Permisos;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    Permisos::sincronizar();
    $anio = (int) now()->year;
    $usuario = fn ($n) => User::create(['name' => $n, 'email' => strtolower($n).'@demo.cl', 'password' => 'demo123']);

    $this->docente = $usuario('Profe')->assignRole('Docente');
    $this->otro = $usuario('Otro')->assignRole('Docente');
    $this->utp = $usuario('Utp')->assignRole('UTP');

    $this->curso = Curso::create(['anio' => $anio, 'nivel' => '5° Básico', 'letra' => 'A']);
    $this->ajeno = Curso::create(['anio' => $anio, 'nivel' => '6° Básico', 'letra' => 'A']);
    $this->asignatura = Asignatura::create(['nombre' => 'Lenguaje', 'codigo' => 'LEN-T']);
    Asignacion::create(['curso_id' => $this->curso->id, 'asignatura_id' => $this->asignatura->id, 'docente_id' => $this->docente->id]);
    Asignacion::create(['curso_id' => $this->ajeno->id, 'asignatura_id' => $this->asignatura->id, 'docente_id' => $this->otro->id]);

    foreach ([['Ana', '11111111-1', $this->curso], ['Beto', '22222222-2', $this->curso], ['Caro', '33333333-3', $this->ajeno]] as $i => [$n, $run, $curso]) {
        $user = $usuario($n)->assignRole('Estudiante');
        $e = Estudiante::create(['nombres' => $n, 'apellido_paterno' => 'Pérez', 'run' => $run]);
        $e->forceFill(['user_id' => $user->id])->save();
        Matricula::create(['estudiante_id' => $e->id, 'curso_id' => $curso->id, 'numero_lista' => $i + 1, 'fecha_matricula' => "{$anio}-03-01", 'estado' => 'activa']);
        $this->{strtolower($n)} = $user;
    }
});

function sesionAula(array $extra = []): array
{
    return $extra + [
        'titulo' => 'Lectura guiada', 'modalidad' => 'presencial', 'fecha' => now()->toDateString(),
        'asignatura_id' => test()->asignatura->id, 'instrucciones' => 'Lee <b>el texto</b>.', 'actividad' => '¿Cuál es la idea principal?',
    ];
}

/** Cada llamada con el usuario recién leído, como en una petición real. */
function usuarioAula(User $user)
{
    return test()->actingAs(User::withoutGlobalScopes()->find($user->id), 'sanctum');
}

function crearSesion(bool $publicar = true): int
{
    $id = usuarioAula(test()->docente)->postJson('/api/aula/cursos/'.test()->curso->id.'/sesiones', sesionAula())->assertCreated()->json('id');
    if ($publicar) {
        usuarioAula(test()->docente)->putJson("/api/aula/sesiones/{$id}/publicar")->assertOk();
    }

    return $id;
}

it('valida la sesión virtual y los enlaces https', function () {
    $url = "/api/aula/cursos/{$this->curso->id}/sesiones";
    $virtual = ['modalidad' => 'virtual', 'hora_inicio' => '09:00'];
    usuarioAula($this->docente)->postJson($url, sesionAula(['modalidad' => 'virtual']))->assertUnprocessable()->assertJsonValidationErrors(['hora_inicio', 'enlace_reunion']);
    usuarioAula($this->docente)->postJson($url, sesionAula(['enlace_material' => 'http://ejemplo.cl/guia']))->assertUnprocessable()->assertJsonValidationErrors('enlace_material');
    usuarioAula($this->docente)->postJson($url, sesionAula($virtual + ['enlace_reunion' => 'javascript:alert(1)']))->assertJsonValidationErrors('enlace_reunion');
    usuarioAula($this->docente)->postJson($url, sesionAula($virtual + ['enlace_reunion' => 'https://meet.example.org/a']))->assertCreated();
});

it('el borrador es privado, se edita y al publicarlo queda fijo', function () {
    $id = crearSesion(false);
    $lista = "/api/aula/cursos/{$this->curso->id}/sesiones";
    foreach ([$this->ana, $this->utp] as $user) {
        usuarioAula($user)->getJson($lista)->assertOk()->assertJsonCount(0, 'data');
        usuarioAula($user)->getJson("/api/aula/sesiones/{$id}")->assertNotFound();
    }
    usuarioAula($this->docente)->putJson("/api/aula/sesiones/{$id}", sesionAula(['titulo' => 'Nuevo título']))->assertOk();
    usuarioAula($this->ana)->postJson("/api/aula/sesiones/{$id}/entrega", ['respuesta' => 'x'])->assertNotFound();
    usuarioAula($this->docente)->putJson("/api/aula/sesiones/{$id}/publicar")->assertOk();
    usuarioAula($this->docente)->putJson("/api/aula/sesiones/{$id}/publicar")->assertOk()->assertJsonPath('publicada', true);
    usuarioAula($this->docente)->putJson("/api/aula/sesiones/{$id}", sesionAula(['titulo' => 'Otro']))->assertConflict();
    usuarioAula($this->docente)->deleteJson("/api/aula/sesiones/{$id}")->assertForbidden();
    expect(AulaSesion::find($id)->titulo)->toBe('Nuevo título');

    $r = usuarioAula($this->ana)->getJson("/api/aula/sesiones/{$id}")->assertOk()->assertJsonPath('puede.entregar', true)->assertJsonPath('entregas', null);
    expect($r->headers->get('Cache-Control'))->toContain('no-store')->toContain('private');
});

it('entrega única por estudiante, privada, con retroalimentación del docente', function () {
    $id = crearSesion();
    usuarioAula($this->ana)->postJson("/api/aula/sesiones/{$id}/entrega", ['respuesta' => 'Mi respuesta'])->assertOk();
    usuarioAula($this->ana)->postJson("/api/aula/sesiones/{$id}/entrega", ['respuesta' => 'Mi respuesta'])->assertOk();
    usuarioAula($this->ana)->postJson("/api/aula/sesiones/{$id}/entrega", ['respuesta' => 'Otra'])->assertConflict();
    expect(AulaEntrega::count())->toBe(1);

    usuarioAula($this->beto)->getJson("/api/aula/sesiones/{$id}")->assertOk()->assertJsonPath('mi_entrega', null)->assertJsonPath('sin_entrega', [])->assertDontSee('Mi respuesta');
    usuarioAula($this->utp)->getJson("/api/aula/sesiones/{$id}")->assertOk()->assertJsonPath('entregas', null)->assertDontSee('Mi respuesta');

    $r = usuarioAula($this->docente)->getJson("/api/aula/sesiones/{$id}")->assertOk()->assertJsonCount(1, 'entregas.data')->assertJsonCount(1, 'sin_entrega');
    $entrega = $r->json('entregas.data.0.id');
    foreach ([$this->utp, $this->otro, $this->ana] as $user) {
        usuarioAula($user)->putJson("/api/aula/entregas/{$entrega}", ['retroalimentacion' => 'x'])->assertForbidden();
    }
    usuarioAula($this->docente)->putJson("/api/aula/entregas/{$entrega}", ['retroalimentacion' => 'Muy bien'])->assertOk();
    usuarioAula($this->ana)->getJson("/api/aula/sesiones/{$id}")->assertJsonPath('mi_entrega.retroalimentacion', 'Muy bien')->assertJsonPath('puede.entregar', false);
    usuarioAula($this->ana)->getJson("/api/aula/cursos/{$this->curso->id}/sesiones")->assertJsonPath('data.0.mi_entrega', 'revisada')->assertJsonPath('data.0.entregas', null);
});

it('limita el acceso al curso y lo corta al retirar la matrícula o la asignación', function () {
    $id = crearSesion();
    $lista = "/api/aula/cursos/{$this->curso->id}/sesiones";
    foreach ([$this->caro, $this->otro] as $user) {
        usuarioAula($user)->getJson($lista)->assertForbidden();
        usuarioAula($user)->getJson("/api/aula/sesiones/{$id}")->assertForbidden();
        usuarioAula($user)->postJson($lista, sesionAula())->assertForbidden();
        usuarioAula($user)->postJson("/api/aula/sesiones/{$id}/entrega", ['respuesta' => 'x'])->assertForbidden();
    }
    foreach ([$this->utp, $this->ana] as $user) {
        usuarioAula($user)->postJson($lista, sesionAula())->assertForbidden();
        usuarioAula($user)->getJson('/api/aula/cursos')->assertOk()->assertJsonPath('cursos.0.crea', false);
    }
    usuarioAula($this->ana)->getJson('/api/aula/cursos')->assertJsonCount(1, 'cursos')->assertJsonPath('cursos.0.estudia', true);

    Matricula::whereHas('estudiante', fn ($q) => $q->where('user_id', $this->ana->id))->first()->update(['estado' => 'retirada']);
    usuarioAula($this->ana)->getJson($lista)->assertForbidden();
    Asignacion::where('docente_id', $this->docente->id)->first()->delete();
    usuarioAula($this->docente)->getJson("/api/aula/sesiones/{$id}")->assertForbidden();
});

it('no cruza establecimientos', function () {
    $id = crearSesion();
    $colegio = Colegio::create(['rbd' => 99999, 'nombre' => 'Otro colegio']);
    $admin = User::create(['name' => 'U2', 'email' => 'u2@demo.cl', 'password' => 'demo123', 'colegio_id' => $colegio->id])->assignRole('Administrador');
    usuarioAula($admin)->getJson("/api/aula/sesiones/{$id}")->assertNotFound();
    usuarioAula($admin)->getJson("/api/aula/cursos/{$this->curso->id}/sesiones")->assertNotFound();
    usuarioAula($admin)->deleteJson("/api/aula/sesiones/{$id}")->assertNotFound();
});

it('pagina las sesiones de a 20', function () {
    foreach (range(1, 21) as $i) {
        AulaSesion::create(sesionAula(['curso_id' => $this->curso->id, 'titulo' => "S{$i}", 'publicada_en' => now()]));
    }
    $url = "/api/aula/cursos/{$this->curso->id}/sesiones";
    expect(usuarioAula($this->ana)->getJson($url)->assertJsonCount(20, 'data')->json('next_page_url'))->not->toBeNull();
    usuarioAula($this->ana)->getJson("{$url}?page=2")->assertJsonCount(1, 'data')->assertJsonPath('next_page_url', null);
});

it('crea y elimina la cuenta del estudiante desde su ficha', function () {
    $admin = User::create(['name' => 'Adm', 'email' => 'adm@demo.cl', 'password' => 'demo123'])->assignRole('Administrador');
    $e = Estudiante::create(['nombres' => 'Dani', 'apellido_paterno' => 'Soto', 'run' => '44444444-4']);
    $url = "/api/admin/estudiantes/{$e->id}/cuenta";
    $cuenta = ['email' => 'dani@demo.cl', 'password' => 'demo123'];

    usuarioAula($this->utp)->postJson($url, $cuenta)->assertForbidden();
    usuarioAula($admin)->postJson($url, $cuenta)->assertCreated();
    usuarioAula($admin)->postJson($url, ['email' => 'dani2@demo.cl'] + $cuenta)->assertUnprocessable();
    $user = User::where('email', 'dani@demo.cl')->first();
    expect($user->getRoleNames()->all())->toBe(['Estudiante'])->and($user->permisosEfectivos()->all())->toBe(['aula.entregar']);

    usuarioAula($admin)->deleteJson($url)->assertOk();
    expect($e->fresh()->user_id)->toBeNull()->and(User::find($user->id))->toBeNull();
    usuarioAula($admin)->postJson($url, $cuenta)->assertCreated();
});

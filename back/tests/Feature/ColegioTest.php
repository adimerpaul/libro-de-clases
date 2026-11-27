<?php

use App\Models\Asignatura;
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

    [$this->a, $this->b] = Colegio::orderBy('id')->take(2)->get()->all();

    $this->adminA = User::create(['name' => 'Admin A', 'email' => 'a@demo.cl', 'password' => 'demo123', 'colegio_id' => $this->a->id])
        ->givePermissionTo(array_values(array_diff(Permisos::todos(), [Permisos::DICTAR_CLASES])));
    $this->global = User::create(['name' => 'Global', 'email' => 'global@demo.cl', 'password' => 'demo123', 'colegio_id' => null])
        ->givePermissionTo(array_values(array_diff(Permisos::todos(), [Permisos::DICTAR_CLASES])));
    $this->docenteB = User::create(['name' => 'Docente B', 'email' => 'docb@demo.cl', 'password' => 'demo123', 'colegio_id' => $this->b->id])
        ->givePermissionTo(Permisos::DICTAR_CLASES);
});

function tokenColegio(User $user): string
{
    $token = test()->postJson('/api/login', ['email' => $user->email, 'password' => 'demo123'])->json('token');
    app('auth')->forgetGuards();

    return $token;
}

function como(string $token)
{
    app('auth')->forgetGuards();

    return test()->withToken($token);
}

test('la migración carga los colegios del archivo con su RBD', function () {
    expect(Colegio::count())->toBe(20)
        ->and(Colegio::where('rbd', 6497)->value('comuna'))->toBe('Carahue')
        ->and(Colegio::where('rbd', 5422)->value('sostenedor'))->toBeNull()
        ->and(Colegio::where('rbd', 5570)->first()->niveles)->toContain('Enseñanza Básica');
});

test('cada colegio ve y crea solo sus cursos; el mismo curso puede existir en dos colegios', function () {
    $deB = Curso::create(['anio' => 2026, 'nivel' => '1° Medio', 'letra' => 'Z', 'colegio_id' => $this->b->id]);
    $token = tokenColegio($this->adminA);

    $creado = como($token)->postJson('/api/admin/cursos', ['anio' => 2026, 'nivel' => '1° Medio', 'letra' => 'Z'])
        ->assertCreated()->json();
    expect(Curso::withoutGlobalScopes()->find($creado['id'])->colegio_id)->toBe($this->a->id);

    $ids = collect(como($token)->getJson('/api/admin/cursos?anio=2026')->assertOk()->json())->pluck('id');
    expect($ids)->toContain($creado['id'])->not->toContain($deB->id);

    como($token)->putJson("/api/admin/cursos/{$deB->id}", ['anio' => 2026, 'nivel' => '1° Medio', 'letra' => 'Y'])->assertNotFound();
});

test('no se asigna un docente de otro colegio', function () {
    $curso = Curso::create(['anio' => 2026, 'nivel' => '2° Medio', 'letra' => 'Z', 'colegio_id' => $this->a->id]);
    $asignatura = Asignatura::create(['nombre' => 'Mapudungun', 'codigo' => 'MAPU', 'colegio_id' => $this->a->id]);

    como(tokenColegio($this->adminA))->postJson('/api/admin/asignaciones', [
        'curso_id' => $curso->id, 'asignatura_id' => $asignatura->id, 'docente_id' => $this->docenteB->id,
    ])->assertUnprocessable()->assertJsonValidationErrors('docente_id');
});

test('las asignaturas del catálogo nacional se ven desde todos los colegios pero no las edita un colegio', function () {
    $nacional = Asignatura::create(['nombre' => 'Asignatura común', 'codigo' => 'COMUN']);
    $deB = Asignatura::create(['nombre' => 'Propia de B', 'codigo' => 'PROPB', 'colegio_id' => $this->b->id]);
    $token = tokenColegio($this->adminA);

    $ids = collect(como($token)->getJson('/api/admin/asignaturas')->assertOk()->json())->pluck('id');
    expect($ids)->toContain($nacional->id)->not->toContain($deB->id);

    como($token)->putJson("/api/admin/asignaturas/{$nacional->id}", ['nombre' => 'X', 'codigo' => 'X'])->assertForbidden();
});

test('el RUN del estudiante es único dentro del colegio, no entre colegios', function () {
    Estudiante::create(['run' => '11111111-1', 'nombres' => 'Ana', 'apellido_paterno' => 'Rojas', 'colegio_id' => $this->b->id]);

    como(tokenColegio($this->adminA))->postJson('/api/admin/estudiantes', [
        'run' => '11111111-1', 'nombres' => 'Ana', 'apellido_paterno' => 'Rojas',
    ])->assertCreated();
});

test('el usuario global elige colegio en la sesión; uno con colegio no puede cambiarlo', function () {
    Curso::create(['anio' => 2026, 'nivel' => '3° Medio', 'letra' => 'Z', 'colegio_id' => $this->a->id]);
    Curso::create(['anio' => 2026, 'nivel' => '3° Medio', 'letra' => 'Z', 'colegio_id' => $this->b->id]);
    $token = tokenColegio($this->global);

    $todos = collect(como($token)->getJson('/api/admin/cursos?anio=2026')->json())->pluck('colegio_id')->unique();
    expect($todos)->toContain($this->a->id)->toContain($this->b->id);

    como($token)->putJson('/api/colegio', ['colegio_id' => $this->b->id])->assertOk()
        ->assertJsonPath('user.colegio.rbd', $this->b->rbd)
        ->assertJsonPath('user.colegio_global', true);
    $soloB = collect(como($token)->getJson('/api/admin/cursos?anio=2026')->json())->pluck('colegio_id')->unique()->values();
    expect($soloB->all())->toBe([$this->b->id]);

    // Lo creado queda en el colegio elegido
    $id = como($token)->postJson('/api/admin/cursos', ['anio' => 2026, 'nivel' => '4° Medio', 'letra' => 'Z'])->json('id');
    expect(Curso::withoutGlobalScopes()->find($id)->colegio_id)->toBe($this->b->id);

    // Cambiar el perfil conserva el colegio elegido
    como($token)->putJson('/api/perfil', ['rol' => null])->assertOk()->assertJsonPath('user.colegio.id', $this->b->id);

    como(tokenColegio($this->adminA))->putJson('/api/colegio', ['colegio_id' => $this->b->id])->assertForbidden();
});

test('los registros hijos heredan el colegio del padre', function () {
    $curso = Curso::create(['anio' => 2026, 'nivel' => '1° Básico', 'letra' => 'Z', 'colegio_id' => $this->b->id]);
    $est = Estudiante::create(['run' => '22222222-2', 'nombres' => 'Luis', 'apellido_paterno' => 'Paz', 'colegio_id' => $this->b->id]);
    $mat = Matricula::create(['estudiante_id' => $est->id, 'curso_id' => $curso->id, 'fecha_matricula' => '2026-03-01', 'numero_lista' => 1, 'estado' => 'activa']);

    expect($mat->colegio_id)->toBe($this->b->id);
});

test('un administrador de colegio solo ve y edita su colegio', function () {
    $token = tokenColegio($this->adminA);

    $lista = como($token)->getJson('/api/admin/colegios')->assertOk()->json();
    expect($lista)->toHaveCount(1)->and($lista[0]['id'])->toBe($this->a->id);

    como($token)->putJson("/api/admin/colegios/{$this->a->id}", ['rbd' => $this->a->rbd, 'nombre' => 'Nuevo nombre'])->assertOk();
    como($token)->putJson("/api/admin/colegios/{$this->b->id}", ['rbd' => $this->b->rbd, 'nombre' => 'X'])->assertForbidden();
    como($token)->postJson('/api/admin/colegios', ['rbd' => 99999, 'nombre' => 'Otro'])->assertForbidden();

    como(tokenColegio($this->global))->postJson('/api/admin/colegios', ['rbd' => 99999, 'nombre' => 'Otro'])->assertCreated();
});

test('el usuario global elige el colegio del curso en el formulario', function () {
    $token = tokenColegio($this->global);

    $id = como($token)->postJson('/api/admin/cursos', [
        'anio' => 2026, 'nivel' => '5° Básico', 'letra' => 'Z', 'colegio_id' => $this->b->id, 'profesor_jefe_id' => $this->docenteB->id,
    ])->assertCreated()->assertJsonPath('colegio.id', $this->b->id)->json('id');
    expect(Curso::withoutGlobalScopes()->find($id)->colegio_id)->toBe($this->b->id);

    // El profesor jefe debe ser del colegio del curso
    como($token)->postJson('/api/admin/cursos', [
        'anio' => 2026, 'nivel' => '6° Básico', 'letra' => 'Z', 'colegio_id' => $this->a->id, 'profesor_jefe_id' => $this->docenteB->id,
    ])->assertUnprocessable()->assertJsonValidationErrors('profesor_jefe_id');

    // Los docentes de un colegio para el formulario
    $docentes = collect(como($token)->getJson("/api/admin/usuarios?permiso=clases.dictar&colegio_id={$this->b->id}")->json())->pluck('id');
    expect($docentes->all())->toBe([$this->docenteB->id]);

    // Un usuario de colegio no puede crear en otro: se ignora y queda en el suyo
    $otro = como(tokenColegio($this->adminA))->postJson('/api/admin/cursos', [
        'anio' => 2026, 'nivel' => '7° Básico', 'letra' => 'Z', 'colegio_id' => $this->b->id,
    ])->assertCreated()->json('id');
    expect(Curso::withoutGlobalScopes()->find($otro)->colegio_id)->toBe($this->a->id);
});

test('el usuario global asigna docentes en un curso de cualquier colegio, siempre del mismo colegio', function () {
    $token = tokenColegio($this->global);
    como($token)->putJson('/api/colegio', ['colegio_id' => $this->a->id])->assertOk();

    $cursoB = Curso::create(['anio' => 2026, 'nivel' => '3° Básico', 'letra' => 'Z', 'colegio_id' => $this->b->id]);
    $nacional = Asignatura::create(['nombre' => 'Común', 'codigo' => 'COM', 'colegio_id' => null]);

    // Aunque la sesión esté en el colegio A, puede asignar en un curso de B con un docente de B
    como($token)->postJson('/api/admin/asignaciones', [
        'curso_id' => $cursoB->id, 'asignatura_id' => $nacional->id, 'docente_id' => $this->docenteB->id,
    ])->assertCreated();

    // Listas del formulario para el colegio B
    expect(collect(como($token)->getJson("/api/admin/cursos?anio=2026&colegio_id={$this->b->id}")->json())->pluck('id'))->toContain($cursoB->id);
    expect(collect(como($token)->getJson("/api/admin/asignaciones?curso_id={$cursoB->id}")->json()))->toHaveCount(1);

    // Docente de otro colegio: rechazado
    $docenteA = User::create(['name' => 'Docente A', 'email' => 'doca@demo.cl', 'password' => 'demo123', 'colegio_id' => $this->a->id])
        ->givePermissionTo(Permisos::DICTAR_CLASES);
    $otra = Asignatura::create(['nombre' => 'Otra', 'codigo' => 'OTR', 'colegio_id' => null]);
    como($token)->postJson('/api/admin/asignaciones', [
        'curso_id' => $cursoB->id, 'asignatura_id' => $otra->id, 'docente_id' => $docenteA->id,
    ])->assertUnprocessable()->assertJsonValidationErrors('docente_id');

    // Un usuario de colegio no ve cursos de otro
    como(tokenColegio($this->adminA))->postJson('/api/admin/asignaciones', [
        'curso_id' => $cursoB->id, 'asignatura_id' => $otra->id, 'docente_id' => $docenteA->id,
    ])->assertUnprocessable()->assertJsonValidationErrors('curso_id');
});

test('un docente puede pertenecer a dos colegios: se asigna en ambos y cambia de colegio en su sesión', function () {
    $cursoA = Curso::create(['anio' => 2026, 'nivel' => '8° Básico', 'letra' => 'Z', 'colegio_id' => $this->a->id]);
    $asignatura = Asignatura::create(['nombre' => 'Común 2', 'codigo' => 'COM2', 'colegio_id' => null]);
    $tokenAdmin = tokenColegio($this->global);

    // Sin el colegio A, el docente de B no se puede asignar en A
    como($tokenAdmin)->postJson('/api/admin/asignaciones', [
        'curso_id' => $cursoA->id, 'asignatura_id' => $asignatura->id, 'docente_id' => $this->docenteB->id,
    ])->assertUnprocessable()->assertJsonValidationErrors('docente_id');

    // El admin global le agrega A como colegio adicional
    como($tokenAdmin)->putJson("/api/admin/usuarios/{$this->docenteB->id}", [
        'name' => 'Docente B', 'email' => 'docb@demo.cl', 'permisos' => [Permisos::DICTAR_CLASES], 'colegios_adicionales' => [$this->a->id],
    ])->assertOk()->assertJsonPath('colegios_adicionales.0.id', $this->a->id);

    como($tokenAdmin)->postJson('/api/admin/asignaciones', [
        'curso_id' => $cursoA->id, 'asignatura_id' => $asignatura->id, 'docente_id' => $this->docenteB->id,
    ])->assertCreated();

    // El administrador del colegio A ya lo ve entre sus docentes
    $docentesA = collect(como(tokenColegio($this->adminA))->getJson('/api/admin/usuarios?permiso=clases.dictar')->json())->pluck('id');
    expect($docentesA)->toContain($this->docenteB->id);

    // El docente cambia entre sus colegios, pero no a uno ajeno ni a "todos"
    $tokenDoc = tokenColegio($this->docenteB);
    como($tokenDoc)->getJson('/api/me')->assertJsonPath('user.colegio.id', $this->b->id)->assertJsonPath('user.colegios_count', 2);
    como($tokenDoc)->putJson('/api/colegio', ['colegio_id' => $this->a->id])->assertOk()->assertJsonPath('user.colegio.id', $this->a->id);
    $otro = Colegio::orderBy('id')->skip(2)->first();
    como($tokenDoc)->putJson('/api/colegio', ['colegio_id' => $otro->id])->assertForbidden();
    como($tokenDoc)->putJson('/api/colegio', ['colegio_id' => null])->assertForbidden();

    // No se le puede quitar el colegio A mientras tenga carga ahí
    como($tokenAdmin)->putJson("/api/admin/usuarios/{$this->docenteB->id}", [
        'name' => 'Docente B', 'email' => 'docb@demo.cl', 'permisos' => [Permisos::DICTAR_CLASES], 'colegios_adicionales' => [],
    ])->assertUnprocessable();
});

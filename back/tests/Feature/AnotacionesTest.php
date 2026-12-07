<?php

use App\Models\Anotacion;
use App\Models\Asignacion;
use App\Models\Asignatura;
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

    $this->docente = User::create(['name' => 'Profe', 'email' => 'profe@demo.cl', 'password' => 'demo123'])->givePermissionTo(Permisos::DICTAR_CLASES);
    $this->otro = User::create(['name' => 'Otro', 'email' => 'otro@demo.cl', 'password' => 'demo123'])->givePermissionTo(Permisos::DICTAR_CLASES);
    $this->convivencia = User::create(['name' => 'Conv', 'email' => 'conv@demo.cl', 'password' => 'demo123'])->givePermissionTo(Permisos::crud('anotaciones'));
    $this->direccion = User::create(['name' => 'Dir', 'email' => 'dir@demo.cl', 'password' => 'demo123'])->givePermissionTo('anotaciones.ver');

    $this->curso = Curso::create(['anio' => $anio, 'nivel' => '5° Básico', 'letra' => 'A']);
    $this->ajeno = Curso::create(['anio' => $anio, 'nivel' => '6° Básico', 'letra' => 'A']);
    $this->asignatura = Asignatura::create(['nombre' => 'Lenguaje', 'codigo' => 'LEN-T']);
    Asignacion::create(['curso_id' => $this->curso->id, 'asignatura_id' => $this->asignatura->id, 'docente_id' => $this->docente->id]);

    $est = fn ($n, $run) => Estudiante::create(['nombres' => $n, 'apellido_paterno' => 'Pérez', 'run' => $run, 'fecha_nacimiento' => '2015-01-01']);
    $this->ana = $est('Ana', '11111111-1');
    $this->beto = $est('Beto', '22222222-2');
    Matricula::create(['estudiante_id' => $this->ana->id, 'curso_id' => $this->curso->id, 'numero_lista' => 1, 'fecha_matricula' => "{$anio}-03-01", 'estado' => 'activa']);
    Matricula::create(['estudiante_id' => $this->beto->id, 'curso_id' => $this->ajeno->id, 'numero_lista' => 1, 'fecha_matricula' => "{$anio}-03-01", 'estado' => 'activa']);
});

function anotacion(array $extra = []): array
{
    return $extra + [
        'curso_id' => test()->curso->id, 'estudiante_id' => test()->ana->id, 'asignatura_id' => test()->asignatura->id,
        'tipo' => 'positiva', 'categoria' => 'participacion', 'fecha' => now()->toDateString(),
        'descripcion' => 'Participa activamente en la lectura compartida.',
    ];
}

it('el docente anota en su curso y la anotación aparece en una pestaña del libro', function () {
    $this->actingAs($this->docente, 'sanctum')->postJson('/api/anotaciones', anotacion())
        ->assertCreated()->assertJsonPath('categoria_label', 'Participación en clases')->assertJsonPath('puede_editar', true);
    $this->actingAs($this->docente, 'sanctum')->postJson('/api/anotaciones', anotacion([
        'tipo' => 'negativa', 'categoria' => 'celular', 'gravedad' => 'leve', 'descripcion' => 'Usa el celular durante la prueba.',
    ]))->assertCreated();

    $seccion = collect($this->actingAs($this->docente, 'sanctum')->getJson("/api/libros/{$this->curso->id}")->assertOk()->json('secciones'))
        ->firstWhere('clave', 'anotaciones');
    expect($seccion['pestana'])->toBe('ANOTAC.')
        ->and($seccion['resumen'][0][1])->toBe(1)
        ->and($seccion['resumen'][1][1])->toBe(1)
        ->and($seccion['tablas'][0]['filas'])->toHaveCount(2)
        ->and($seccion['tablas'][0]['filas'][1][3])->toBe(['t' => 'Negativa · Leve', 'c' => 'ambar']);
});

it('valida la gravedad de las negativas, la matrícula y el curso del docente', function () {
    $this->actingAs($this->docente, 'sanctum')->postJson('/api/anotaciones', anotacion(['tipo' => 'negativa', 'categoria' => 'conducta']))
        ->assertUnprocessable()->assertJsonValidationErrors('gravedad');
    $this->actingAs($this->docente, 'sanctum')->postJson('/api/anotaciones', anotacion(['estudiante_id' => $this->beto->id]))
        ->assertUnprocessable()->assertJsonValidationErrors('estudiante_id');
    $this->actingAs($this->docente, 'sanctum')->postJson('/api/anotaciones', anotacion(['curso_id' => $this->ajeno->id, 'estudiante_id' => $this->beto->id, 'asignatura_id' => null]))
        ->assertForbidden();
    // Convivencia (anotaciones.crear) anota en cualquier curso
    $this->actingAs($this->convivencia, 'sanctum')->postJson('/api/anotaciones', anotacion(['curso_id' => $this->ajeno->id, 'estudiante_id' => $this->beto->id, 'asignatura_id' => null]))
        ->assertCreated();
    // Dirección solo consulta
    $this->actingAs($this->direccion, 'sanctum')->postJson('/api/anotaciones', anotacion())->assertForbidden();
    $this->actingAs($this->direccion, 'sanctum')->getJson('/api/anotaciones')->assertOk()->assertJsonCount(1);
});

it('solo el autor o quien tiene el permiso corrige y elimina', function () {
    $id = $this->actingAs($this->docente, 'sanctum')->postJson('/api/anotaciones', anotacion())->json('id');

    $this->actingAs($this->otro, 'sanctum')->putJson("/api/anotaciones/{$id}", anotacion(['descripcion' => 'Cambio ajeno.']))->assertForbidden();
    $this->actingAs($this->docente, 'sanctum')->putJson("/api/anotaciones/{$id}", anotacion(['descripcion' => 'Lee en voz alta para el curso.']))
        ->assertOk()->assertJsonPath('descripcion', 'Lee en voz alta para el curso.');
    $this->actingAs($this->otro, 'sanctum')->deleteJson("/api/anotaciones/{$id}")->assertForbidden();
    $this->actingAs($this->convivencia, 'sanctum')->deleteJson("/api/anotaciones/{$id}")->assertOk();
    expect(Anotacion::count())->toBe(0)->and(Anotacion::withTrashed()->count())->toBe(1);
});

it('el docente ve solo las anotaciones de sus cursos', function () {
    $this->actingAs($this->convivencia, 'sanctum')->postJson('/api/anotaciones', anotacion(['curso_id' => $this->ajeno->id, 'estudiante_id' => $this->beto->id, 'asignatura_id' => null]))->assertCreated();
    $this->actingAs($this->convivencia, 'sanctum')->postJson('/api/anotaciones', anotacion())->assertCreated();

    $this->actingAs($this->docente, 'sanctum')->getJson('/api/anotaciones')->assertOk()->assertJsonCount(1)->assertJsonPath('0.estudiante', $this->ana->nombre_completo);
    $this->actingAs($this->docente, 'sanctum')->getJson('/api/anotaciones/catalogos')->assertOk()
        ->assertJsonCount(1, 'cursos')->assertJsonPath('cursos_anotar', [$this->curso->id]);
});

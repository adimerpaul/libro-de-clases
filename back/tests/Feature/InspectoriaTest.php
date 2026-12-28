<?php

use App\Models\Asignacion;
use App\Models\Asignatura;
use App\Models\Curso;
use App\Models\Estudiante;
use App\Models\LibretaEntrada;
use App\Models\Matricula;
use App\Models\PaseInspectoria;
use App\Models\User;
use App\Support\Permisos;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    Permisos::sincronizar();
    $anio = (int) now()->year;

    // El rol "Inspectoría" lo crea la migración
    $this->inspector = User::create(['name' => 'Inspectora', 'email' => 'insp@demo.cl', 'password' => 'demo123'])->assignRole('Inspectoría');
    $this->docente = User::create(['name' => 'Profe', 'email' => 'profe@demo.cl', 'password' => 'demo123'])->givePermissionTo(Permisos::DICTAR_CLASES);
    $this->sinPermiso = User::create(['name' => 'Nadie', 'email' => 'nadie@demo.cl', 'password' => 'demo123']);

    $this->curso = Curso::create(['anio' => $anio, 'nivel' => '5° Básico', 'letra' => 'A']);
    $this->ajeno = Curso::create(['anio' => $anio, 'nivel' => '6° Básico', 'letra' => 'A']);
    $asignatura = Asignatura::create(['nombre' => 'Lenguaje', 'codigo' => 'LEN-T']);
    Asignacion::create(['curso_id' => $this->curso->id, 'asignatura_id' => $asignatura->id, 'docente_id' => $this->docente->id]);

    $est = fn ($n, $run) => Estudiante::create(['nombres' => $n, 'apellido_paterno' => 'Pérez', 'run' => $run, 'fecha_nacimiento' => '2015-01-01']);
    $this->ana = $est('Ana', '11111111-1');
    $this->beto = $est('Beto', '22222222-2');
    Matricula::create(['estudiante_id' => $this->ana->id, 'curso_id' => $this->curso->id, 'numero_lista' => 1, 'fecha_matricula' => "{$anio}-03-01", 'estado' => 'activa']);
    Matricula::create(['estudiante_id' => $this->beto->id, 'curso_id' => $this->ajeno->id, 'numero_lista' => 1, 'fecha_matricula' => "{$anio}-03-01", 'estado' => 'activa']);
});

function ingreso(array $extra = []): array
{
    return $extra + [
        'tipo' => 'ingreso', 'curso_id' => test()->curso->id, 'estudiante_id' => test()->ana->id,
        'motivo' => 'atraso', 'fecha' => now()->toDateString(), 'hora' => '08:25', 'justificado' => true,
    ];
}

function salida(array $extra = []): array
{
    return $extra + [
        'tipo' => 'salida', 'curso_id' => test()->curso->id, 'estudiante_id' => test()->ana->id,
        'motivo' => 'control_medico', 'fecha' => now()->toDateString(), 'hora' => '11:00',
        'retira_relacion' => 'madre', 'retira_nombre' => 'María Rojas', 'retira_documento' => '12345678-5', 'identidad_verificada' => true,
    ];
}

it('inspectoría autoriza un ingreso y una salida y quedan en el libro de clases', function () {
    $this->actingAs($this->inspector, 'sanctum')->postJson('/api/inspectoria', ingreso())
        ->assertCreated()->assertJsonPath('motivo_label', 'Atraso')->assertJsonPath('autorizado_por', 'Inspectora');
    $this->actingAs($this->inspector, 'sanctum')->postJson('/api/inspectoria', salida())
        ->assertCreated()->assertJsonPath('retira_nombre', 'María Rojas');

    $seccion = collect($this->actingAs($this->inspector, 'sanctum')->getJson("/api/libros/{$this->curso->id}")->assertOk()->json('secciones'))
        ->firstWhere('clave', 'inspectoria');
    expect($seccion['pestana'])->toBe('INSPECT.')
        ->and($seccion['resumen'][0][1])->toBe(1)
        ->and($seccion['resumen'][2][1])->toBe(1)
        ->and($seccion['tablas'][0]['filas'][0][4])->toBe(['t' => 'Ingreso · justificado', 'c' => 'verde'])
        ->and($seccion['tablas'][0]['filas'][1][6])->toBe('María Rojas · Madre')
        // El documento de quien retira no se publica en el libro
        ->and(json_encode($seccion))->not->toContain('12345678');
});

it('la salida exige persona, documento e identidad verificada, o la autorización para irse solo', function () {
    $enviar = fn ($datos) => $this->actingAs($this->inspector, 'sanctum')->postJson('/api/inspectoria', $datos);

    $enviar(salida(['retira_nombre' => '', 'retira_documento' => '', 'identidad_verificada' => false]))
        ->assertUnprocessable()->assertJsonValidationErrors(['retira_nombre', 'retira_documento', 'identidad_verificada']);
    $enviar(salida(['retira_relacion' => 'solo']))->assertUnprocessable()->assertJsonValidationErrors('observacion');
    $enviar(salida(['motivo' => 'atraso']))->assertUnprocessable()->assertJsonValidationErrors('motivo');
    $enviar(salida(['estudiante_id' => $this->beto->id]))->assertUnprocessable()->assertJsonValidationErrors('estudiante_id');
    $enviar(ingreso(['fecha' => now()->addDay()->toDateString()]))->assertUnprocessable()->assertJsonValidationErrors('fecha');
    $enviar(['tipo' => ['x']])->assertUnprocessable();
    expect(PaseInspectoria::count())->toBe(0);

    $enviar(salida(['retira_relacion' => 'solo', 'observacion' => 'La madre autoriza por teléfono.']))
        ->assertCreated()->assertJsonPath('retira_nombre', null)->assertJsonPath('retira_documento', null);
});

it('no permite otra salida hasta registrar el regreso', function () {
    $enviar = fn ($ruta, $datos) => $this->actingAs($this->inspector, 'sanctum')->postJson("/api/inspectoria{$ruta}", $datos);
    $id = $enviar('', salida())->json('id');

    $enviar('', salida(['hora' => '12:00']))->assertUnprocessable()->assertJsonValidationErrors('estudiante_id');
    $enviar('', ingreso(['hora' => '12:00']))->assertUnprocessable()->assertJsonValidationErrors('estudiante_id');
    // Un ingreso anterior a la salida sí se puede registrar después
    $enviar('', ingreso(['hora' => '08:25']))->assertCreated();

    $enviar("/{$id}/regreso", ['hora' => '10:00'])->assertUnprocessable()->assertJsonValidationErrors('hora');
    $enviar("/{$id}/regreso", ['hora' => '12:30'])->assertOk()->assertJsonPath('hora_regreso', '12:30');
    $enviar("/{$id}/regreso", ['hora' => '12:40'])->assertConflict();
    $enviar('', salida(['hora' => '13:00']))->assertCreated();
});

it('corrige y anula con motivo, sin borrar el registro', function () {
    $this->actingAs($this->inspector, 'sanctum');
    $id = $this->postJson('/api/inspectoria', salida())->json('id');

    $this->putJson("/api/inspectoria/{$id}", salida(['hora' => '11:15']))->assertOk()->assertJsonPath('hora', '11:15');
    $this->postJson("/api/inspectoria/{$id}/anular", [])->assertUnprocessable()->assertJsonValidationErrors('motivo');
    $this->postJson("/api/inspectoria/{$id}/anular", ['motivo' => 'Se registró por error.'])->assertOk()->assertJsonPath('anulado', true);
    $this->putJson("/api/inspectoria/{$id}", salida())->assertConflict();

    $this->getJson('/api/inspectoria')->assertOk()->assertJsonCount(1, 'pases')->assertJsonPath('pases.0.anulado_por', 'Inspectora');
    // Anulada, ya no impide una salida nueva
    $this->postJson('/api/inspectoria', salida())->assertCreated();
});

it('el docente solo consulta sus cursos y sin el documento de quien retira', function () {
    $this->actingAs($this->inspector, 'sanctum')->postJson('/api/inspectoria', salida())->assertCreated();
    $this->actingAs($this->inspector, 'sanctum')->postJson('/api/inspectoria', salida(['curso_id' => $this->ajeno->id, 'estudiante_id' => $this->beto->id]))->assertCreated();

    $this->actingAs($this->docente, 'sanctum')->getJson('/api/inspectoria')->assertOk()
        ->assertJsonCount(1, 'pases')->assertJsonPath('pases.0.retira_documento', null)->assertJsonPath('pases.0.puede_editar', false);
    $this->actingAs($this->docente, 'sanctum')->postJson('/api/inspectoria', ingreso())->assertForbidden();
    $this->actingAs($this->docente, 'sanctum')->getJson("/api/inspectoria/cursos/{$this->curso->id}/nomina")->assertOk()->assertJsonCount(1)->assertJsonMissingPath('0.apoderado_nombre');
    $this->actingAs($this->docente, 'sanctum')->getJson("/api/inspectoria/cursos/{$this->ajeno->id}/nomina")->assertForbidden();
    $this->actingAs($this->sinPermiso, 'sanctum')->getJson('/api/inspectoria')->assertForbidden();
});

it('inspectoría emite los certificados del curso, también el de ingresos y salidas', function () {
    $this->actingAs($this->inspector, 'sanctum')->postJson('/api/inspectoria', salida())->assertCreated();
    $tipos = $this->getJson('/api/certificados/catalogos')->assertOk()->json('tipos.*.value');
    expect($tipos)->toContain('alumno_regular', 'asistencia', 'notas', 'inspectoria');
    // La concentración exige notas y la constancia de retiro, un retiro: ver CertificadosTest
    foreach (array_diff($tipos, ['concentracion', 'retiro']) as $tipo) {
        $this->get("/api/libros/{$this->curso->id}/certificados?tipo={$tipo}&estudiantes[]={$this->ana->id}")
            ->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }
});

it('muestra los avisos de retiro de la familia hasta que se autoriza la salida', function () {
    LibretaEntrada::create(['estudiante_id' => $this->ana->id, 'autor_id' => $this->sinPermiso->id, 'origen' => 'familia', 'tipo' => 'retiro',
        'asunto' => 'Retiro anticipado', 'mensaje' => 'La retiro por control médico.', 'fecha_evento' => now()->toDateString(), 'hora_evento' => '11:00']);

    $this->actingAs($this->inspector, 'sanctum')->getJson('/api/inspectoria')->assertOk()
        ->assertJsonCount(1, 'avisos')->assertJsonPath('avisos.0.curso_id', $this->curso->id)->assertJsonPath('avisos.0.hora', '11:00');
    $this->postJson('/api/inspectoria', salida())->assertCreated();
    $this->getJson('/api/inspectoria')->assertJsonCount(0, 'avisos');
});

<?php

use App\Models\AsistenciaDiaria;
use App\Models\Curso;
use App\Models\Estudiante;
use App\Models\MarcaRfid;
use App\Models\Matricula;
use App\Models\User;
use App\Support\Permisos;
use App\Support\ResumenEstudiante;
use App\Support\Student360;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

beforeEach(function () {
    Permisos::sincronizar();
    config(['services.rfid.hora_inicio' => '08:00', 'services.rfid.tolerancia' => 10]);
    $this->travelTo(Carbon::parse('2026-07-15 10:00')); // miércoles

    $this->docente = User::create(['name' => 'Marcela', 'email' => 'docente@demo.cl', 'password' => 'demo123'])
        ->givePermissionTo(Permisos::DICTAR_CLASES);
    $this->direccion = User::create(['name' => 'Dirección', 'email' => 'dir@demo.cl', 'password' => 'demo123'])
        ->givePermissionTo(Permisos::VER_ASISTENCIA);
    $this->curso = Curso::create(['anio' => 2026, 'nivel' => '2° Medio', 'letra' => 'A', 'profesor_jefe_id' => $this->docente->id]);

    [$this->ana, $this->cata] = array_map(function ($n, $ap) {
        $e = Estudiante::create(['run' => "2000000{$n}-{$n}", 'nombres' => 'Ana', 'apellido_paterno' => $ap, 'fecha_nacimiento' => '2010-03-01', 'sexo' => 'F']);
        Matricula::create(['estudiante_id' => $e->id, 'curso_id' => $this->curso->id, 'numero_lista' => $n, 'fecha_matricula' => '2026-03-01', 'estado' => 'activa']);

        return $e;
    }, [1, 2], ['Araya', 'Vera']);

    // Jueves 9 según los lectores: Ana llega tarde y Cata no marca
    MarcaRfid::create(['codigo' => 'X', 'estudiante_id' => $this->ana->id, 'curso_id' => $this->curso->id,
        'lector' => 'Test', 'tipo' => 'entrada', 'marcado_en' => '2026-07-09 08:40:00']);

    $this->url = "/api/asistencia/{$this->curso->id}";
    $this->lista = fn ($fecha, $ana, $cata) => ['fecha' => $fecha, 'registros' => [
        ['estudiante_id' => $this->ana->id, 'estado' => $ana], ['estudiante_id' => $this->cata->id, 'estado' => $cata],
    ]];
});

it('el docente pasa lista en su curso y prevalece sobre la marca del lector', function () {
    $this->actingAs($this->docente, 'sanctum')->getJson("{$this->url}?mes=7")
        ->assertJsonPath('puede_tomar', true)
        ->assertJsonPath('filas.0.celdas.8', 'T')->assertJsonPath('filas.1.celdas.8', 'A')
        ->assertJsonPath('dias.14.editable', true)->assertJsonPath('dias.15.editable', false);

    $this->putJson($this->url, ($this->lista)('2026-07-09', 'A', 'P'))->assertOk()
        ->assertJsonPath('filas.0.celdas.8', 'A')->assertJsonPath('filas.1.celdas.8', 'P')
        ->assertJsonPath('dias.8.tomada_por', 'Marcela')->assertJsonPath('dias.7.tomada_por', null);

    // Corregir no duplica; quitar la lista devuelve lo que dicen los lectores
    $this->putJson($this->url, ($this->lista)('2026-07-09', 'P', 'P'))->assertOk()->assertJsonPath('filas.0.celdas.8', 'P');
    expect(AsistenciaDiaria::count())->toBe(2);
    $this->deleteJson("{$this->url}?fecha=2026-07-09")->assertOk()
        ->assertJsonPath('filas.0.celdas.8', 'T')->assertJsonPath('filas.1.celdas.8', 'A')->assertJsonPath('dias.8.tomada_por', null);
});

it('un día con lista es lectivo aunque falten todos, y llega a Student 360 y a la familia', function () {
    $this->actingAs($this->docente, 'sanctum')->putJson($this->url, ($this->lista)('2026-07-15', 'A', 'A'))->assertOk()
        ->assertJsonPath('resumen.lectivos', 2)->assertJsonPath('totales_dia.14', ['asist' => 0, 'inasist' => 2, 'matric' => 2]);

    $matriculas = Matricula::where('estudiante_id', $this->ana->id)->get();
    $familia = ResumenEstudiante::asistencia($this->ana->id);
    expect(Student360::asistencia($matriculas, 2026)[$this->ana->id])->toMatchArray(['dias' => 1, 'lectivos' => 2, 'atrasos' => 1])
        ->and(Student360::ausencias($this->ana->id, $this->curso->id, 2026))->toBe(['2026-07-15'])
        ->and($familia)->toMatchArray(['dias_habiles' => 2, 'dias_con_entrada' => 1, 'atrasos' => 1, 'porcentaje' => 50])
        ->and($familia['hoy']['propuesta'])->toBe('ausente');
});

it('rechaza fines de semana, futuro, otro año y nómina incompleta', function () {
    $this->actingAs($this->docente, 'sanctum');
    foreach (['2026-07-11', '2026-07-16', '2025-07-09'] as $fecha) {
        $this->putJson($this->url, ($this->lista)($fecha, 'P', 'P'))->assertJsonValidationErrorFor('fecha');
    }
    $datos = ($this->lista)('2026-07-09', 'P', 'P');
    array_pop($datos['registros']);
    $this->putJson($this->url, $datos)->assertJsonValidationErrorFor('registros');
    expect(AsistenciaDiaria::count())->toBe(0);
});

it('con solo asistencia.ver no se toma; con asistencia.tomar, en cualquier curso', function () {
    $datos = ($this->lista)('2026-07-09', 'P', 'P');
    $this->actingAs($this->direccion, 'sanctum')->getJson("{$this->url}?mes=7")->assertJsonPath('puede_tomar', false);
    $this->putJson($this->url, $datos)->assertForbidden();
    $this->deleteJson("{$this->url}?fecha=2026-07-09")->assertForbidden();

    $this->direccion->givePermissionTo(Permisos::TOMAR_ASISTENCIA);
    $this->actingAs($this->direccion->fresh(), 'sanctum')->putJson($this->url, $datos)->assertOk();
});

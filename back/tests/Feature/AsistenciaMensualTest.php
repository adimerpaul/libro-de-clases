<?php

use App\Models\Asignacion;
use App\Models\Asignatura;
use App\Models\Curso;
use App\Models\Estudiante;
use App\Models\MarcaRfid;
use App\Models\Matricula;
use App\Models\User;
use App\Support\Permisos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

beforeEach(function () {
    Permisos::sincronizar();
    config(['services.rfid.hora_inicio' => '08:00', 'services.rfid.tolerancia' => 10]);

    $this->anio = $anio = 2026;
    $this->docente = User::create(['name' => 'Marcela', 'email' => 'docente@demo.cl', 'password' => 'demo123'])
        ->givePermissionTo(Permisos::DICTAR_CLASES);
    $this->utp = User::create(['name' => 'UTP', 'email' => 'utp@demo.cl', 'password' => 'demo123'])
        ->givePermissionTo(Permisos::VER_ASISTENCIA);
    $this->sinPermiso = User::create(['name' => 'Otro', 'email' => 'otro@demo.cl', 'password' => 'demo123']);

    $this->curso = Curso::create(['anio' => $anio, 'nivel' => '2° Medio', 'letra' => 'A', 'profesor_jefe_id' => $this->docente->id]);
    $this->otro = Curso::create(['anio' => $anio, 'nivel' => '3° Medio', 'letra' => 'A']);
    Asignacion::create(['curso_id' => $this->otro->id, 'asignatura_id' => Asignatura::create(['nombre' => 'Lengua', 'codigo' => 'LEN'])->id,
        'docente_id' => User::create(['name' => 'Jorge', 'email' => 'jorge@demo.cl', 'password' => 'demo123'])->givePermissionTo(Permisos::DICTAR_CLASES)->id]);

    $nuevo = function ($n, $ap, $ingreso, $retiro = null) {
        $e = Estudiante::create(['run' => sprintf('%08d-%d', 20000000 + $n, $n), 'nombres' => 'Ana', 'apellido_paterno' => $ap,
            'apellido_materno' => 'Rojas', 'fecha_nacimiento' => '2010-03-01', 'sexo' => 'F']);
        Matricula::create(['estudiante_id' => $e->id, 'curso_id' => $this->curso->id, 'numero_lista' => $n, 'fecha_matricula' => $ingreso,
            'estado' => $retiro ? 'retirada' : 'activa', 'fecha_retiro' => $retiro]);

        return $e;
    };
    $this->ana = $nuevo(1, 'Araya', '2026-03-01');
    $this->bea = $nuevo(2, 'Soto', '2026-03-01', '2026-07-08'); // se retira el miércoles 8
    $this->cata = $nuevo(3, 'Vera', '2026-07-07');               // ingresa el martes 7
    $nuevo(4, 'Zúñiga', '2026-08-01');                           // ingresa en agosto: no aparece en julio

    // Julio 2026: lunes 6 a viernes 10 hay clases
    $marcar = fn ($e, $dia, $h) => MarcaRfid::create(['codigo' => 'X', 'estudiante_id' => $e->id, 'curso_id' => $this->curso->id,
        'lector' => 'Test', 'tipo' => 'entrada', 'marcado_en' => Carbon::parse("2026-07-{$dia} {$h}")]);
    foreach ([6, 7, 8, 9, 10] as $d) {
        $marcar($this->ana, $d, $d === 9 ? '08:40' : '07:50');
    }
    $marcar($this->bea, 6, '07:55');
    $marcar($this->cata, 7, '07:55');
    $marcar($this->cata, 8, '07:55');
});

it('arma la hoja mensual con celdas, totales por estudiante y por día', function () {
    $res = $this->actingAs($this->utp, 'sanctum')->getJson("/api/asistencia/{$this->curso->id}?mes=7")
        ->assertOk()
        ->assertJsonPath('mes_nombre', 'Julio')
        ->assertJsonCount(31, 'dias')
        ->assertJsonCount(3, 'filas')
        ->assertJsonPath('resumen.lectivos', 5)
        ->json();

    $celdas = fn ($i) => array_slice($res['filas'][$i]['celdas'], 5, 5); // días 6 al 10
    expect($celdas(0))->toBe(['P', 'P', 'P', 'T', 'P'])
        ->and($celdas(1))->toBe(['P', 'A', null, null, null])   // retirada desde el 8
        ->and($celdas(2))->toBe([null, 'P', 'P', 'A', 'A'])     // ingresó el 7
        ->and($res['filas'][0])->toMatchArray(['asist' => 5, 'inasist' => 0, 'atrasos' => 1, 'dias' => 5, 'porcentaje' => 100])
        ->and($res['filas'][2])->toMatchArray(['asist' => 2, 'inasist' => 2, 'dias' => 4, 'porcentaje' => 50])
        ->and($res['totales_dia'][6])->toBe(['asist' => 2, 'inasist' => 1, 'matric' => 3])  // día 7
        ->and($res['resumen'])->toMatchArray(['asist' => 8, 'inasist' => 3, 'matric' => 11]);
});

it('exporta PDF y Excel', function () {
    $this->actingAs($this->utp, 'sanctum')->get("/api/asistencia/{$this->curso->id}/pdf?mes=7")
        ->assertOk()->assertHeader('Content-Type', 'application/pdf');

    $res = $this->actingAs($this->utp, 'sanctum')->get("/api/asistencia/{$this->curso->id}/excel?mes=7")
        ->assertOk()->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

    $ruta = tempnam(sys_get_temp_dir(), 'xlsx');
    file_put_contents($ruta, $res->getContent());
    $zip = new ZipArchive;
    expect($zip->open($ruta))->toBeTrue();
    $hoja = $zip->getFromName('xl/worksheets/sheet1.xml');
    $zip->close();
    unlink($ruta);
    expect(simplexml_load_string($hoja))->not->toBeFalse()
        ->and($hoja)->toContain('Araya Rojas')->toContain('ASISTENCIA MENSUAL');
});

it('el docente solo ve sus cursos y sin permiso no entra', function () {
    $this->actingAs($this->docente, 'sanctum')->getJson('/api/asistencia/filtros?anio=2026')
        ->assertOk()->assertJsonCount(1, 'cursos')->assertJsonPath('cursos.0.id', $this->curso->id);
    $this->actingAs($this->docente, 'sanctum')->getJson("/api/asistencia/{$this->otro->id}?mes=7")->assertNotFound();
    $this->actingAs($this->utp, 'sanctum')->getJson('/api/asistencia/filtros?anio=2026')->assertJsonCount(2, 'cursos');
    $this->actingAs($this->sinPermiso, 'sanctum')->getJson('/api/asistencia/filtros')->assertForbidden();
    $this->actingAs($this->utp, 'sanctum')->getJson("/api/asistencia/{$this->curso->id}?mes=13")->assertUnprocessable();
});

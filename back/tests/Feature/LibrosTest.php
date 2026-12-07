<?php

use App\Models\Asignacion;
use App\Models\Asignatura;
use App\Models\Curso;
use App\Models\Estudiante;
use App\Models\LibroRespaldo;
use App\Models\MarcaRfid;
use App\Models\Matricula;
use App\Models\PieCaso;
use App\Models\User;
use App\Support\Permisos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

beforeEach(function () {
    Permisos::sincronizar();

    $this->docente = User::create(['name' => 'Marcela', 'email' => 'docente@demo.cl', 'password' => 'demo123'])
        ->givePermissionTo(Permisos::DICTAR_CLASES);
    $this->jefe = User::create(['name' => 'Jefe', 'email' => 'jefe@demo.cl', 'password' => 'demo123'])
        ->givePermissionTo(Permisos::DICTAR_CLASES);
    $this->utp = User::create(['name' => 'UTP', 'email' => 'utp@demo.cl', 'password' => 'demo123'])
        ->givePermissionTo(Permisos::VER_LIBROS);

    $anio = (int) now()->year;
    $this->conCarga = Curso::create(['anio' => $anio, 'nivel' => '2° Medio', 'letra' => 'B']);
    $this->conJefatura = Curso::create(['anio' => $anio, 'nivel' => '1° Medio', 'letra' => 'A', 'profesor_jefe_id' => $this->jefe->id]);
    Curso::create(['anio' => $anio, 'nivel' => '3° Medio', 'letra' => 'A']);

    $mat = Asignatura::create(['nombre' => 'Matemática', 'codigo' => 'MAT']);
    Asignacion::create(['curso_id' => $this->conCarga->id, 'asignatura_id' => $mat->id, 'docente_id' => $this->docente->id]);

    $base = ['apellido_materno' => 'Rojas', 'fecha_nacimiento' => '2010-03-01', 'sexo' => 'F'];
    foreach ([[2, '11111111-1', 'Soto'], [1, '22222222-2', 'Araya']] as [$n, $run, $ap]) {
        $e = Estudiante::create($base + ['run' => $run, 'nombres' => 'Ana', 'apellido_paterno' => $ap]);
        Matricula::create(['estudiante_id' => $e->id, 'curso_id' => $this->conCarga->id, 'numero_lista' => $n, 'fecha_matricula' => "{$anio}-03-01", 'estado' => 'activa']);
    }
});

it('muestra todos los libros a quien tiene libros.ver', function () {
    $this->actingAs($this->utp, 'sanctum')->getJson('/api/libros')
        ->assertOk()->assertJsonCount(3)
        ->assertJsonPath('0.nombre', '1° Medio A');
});

it('al docente solo le muestra los cursos de su carga o jefatura', function () {
    $this->actingAs($this->docente, 'sanctum')->getJson('/api/libros')
        ->assertOk()->assertJsonCount(1)
        ->assertJsonPath('0.estudiantes_count', 2)
        ->assertJsonPath('0.mis_asignaturas.0.nombre', 'Matemática');

    $this->actingAs($this->jefe, 'sanctum')->getJson('/api/libros')
        ->assertOk()->assertJsonCount(1)->assertJsonPath('0.es_jefatura', true);
});

it('abre el libro con la nómina ordenada por número de lista', function () {
    $this->actingAs($this->docente, 'sanctum')->getJson("/api/libros/{$this->conCarga->id}")
        ->assertOk()
        ->assertJsonPath('matriculas.0.estudiante.apellido_paterno', 'Araya')
        ->assertJsonPath('asignaciones.0.docente.name', 'Marcela');
});

it('no deja al docente abrir el libro de un curso ajeno', function () {
    $this->actingAs($this->docente, 'sanctum')->getJson("/api/libros/{$this->conJefatura->id}")->assertNotFound();
});

it('exige libros.ver o clases.dictar', function () {
    $sin = User::create(['name' => 'Sin', 'email' => 'sin@demo.cl', 'password' => 'demo123']);
    $this->actingAs($sin, 'sanctum')->getJson('/api/libros')->assertForbidden();
});

it('exporta el libro en PDF solo para quien puede abrirlo', function () {
    $res = $this->actingAs($this->docente, 'sanctum')->get("/api/libros/{$this->conCarga->id}/pdf")
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');
    expect($res->headers->get('content-disposition'))->toContain('libro-2-medio-b-');
    expect(substr($res->getContent(), 0, 4))->toBe('%PDF');

    $this->actingAs($this->docente, 'sanctum')->getJson("/api/libros/{$this->conJefatura->id}/pdf")->assertNotFound();
});

it('el libro reúne todas las secciones y el PIE solo con pie.ver', function () {
    $est = Matricula::where('curso_id', $this->conCarga->id)->where('numero_lista', 1)->first()->estudiante;
    PieCaso::create(['estudiante_id' => $est->id, 'anio' => $this->conCarga->anio, 'estado' => 'activo',
        'diagnostico' => 'Trastorno específico del lenguaje (TEL)', 'tipo_nee' => 'transitoria', 'fecha_ingreso' => now()->toDateString()]);

    $libro = $this->actingAs($this->utp, 'sanctum')->getJson("/api/libros/{$this->conCarga->id}")->assertOk()->json();
    $claves = array_column($libro['secciones'], 'clave');
    expect($claves)->toContain('asistencia', 'leccionario', 'pie', 'socioemocional', 'bienestar', 'entrevistas')
        ->and(strlen($libro['firmas']['hash']))->toBe(64);

    $pie = collect($libro['secciones'])->firstWhere('clave', 'pie');
    expect($pie['resumen'][0][1])->toBe(1)->and($pie['tablas'][0]['filas'])->toBe([]);

    $this->utp->givePermissionTo('pie.ver');
    $pie = collect($this->actingAs($this->utp->fresh(), 'sanctum')->getJson("/api/libros/{$this->conCarga->id}")->json('secciones'))->firstWhere('clave', 'pie');
    expect($pie['tablas'][0]['filas'][0][2])->toBe('Trastorno específico del lenguaje (TEL)');
});

it('cada PDF queda registrado como respaldo con folio y huella verificable', function () {
    $hash = $this->actingAs($this->utp, 'sanctum')->getJson("/api/libros/{$this->conCarga->id}")->json('firmas.hash');

    $this->actingAs($this->utp, 'sanctum')->get("/api/libros/{$this->conCarga->id}/pdf")
        ->assertOk()->assertHeader('content-type', 'application/pdf');

    $respaldo = LibroRespaldo::first();
    expect($respaldo->hash)->toBe($hash)->and($respaldo->folio)->toBe(sprintf('LC-%d-%d-001', $this->conCarga->anio, $this->conCarga->id));

    $this->actingAs($this->utp, 'sanctum')->getJson("/api/libros/verificar/{$hash}")->assertOk()->assertJsonPath('folio', $respaldo->folio);
    // El docente sin ese curso no puede verificarlo
    $this->actingAs($this->jefe, 'sanctum')->getJson("/api/libros/verificar/{$hash}")->assertNotFound();
});

it('arma la hoja de asistencia mensual del libro físico con marcas y totales diarios', function () {
    $anio = $this->conCarga->anio;
    [$uno, $dos] = Matricula::where('curso_id', $this->conCarga->id)->orderBy('numero_lista')->get()->map->estudiante;
    // Lunes 6 de abril (o el primer día hábil): el N° 1 llega a tiempo y el N° 2 no viene
    $dia = Carbon::create($anio, 4, 6);
    while ($dia->isWeekend()) {
        $dia->addDay();
    }
    MarcaRfid::create(['codigo' => 'X', 'estudiante_id' => $uno->id, 'curso_id' => $this->conCarga->id, 'lector' => 'Portal', 'tipo' => 'entrada', 'marcado_en' => $dia->copy()->setTime(7, 50)]);

    $s = collect($this->actingAs($this->utp, 'sanctum')->getJson("/api/libros/{$this->conCarga->id}")->json('secciones'))->firstWhere('clave', 'asistencia');
    $abril = collect($s['meses'])->firstWhere('mes', 4);
    $i = $dia->day - 1;

    expect($s['modo'])->toBe('asistencia')
        ->and($s['nomina'][0]['apellidos'])->toBe('Araya Rojas')
        ->and($abril['lectivos'])->toBe(1)
        ->and($abril['filas'][0]['marcas'][$i])->toBe('p')
        ->and($abril['filas'][1]['marcas'][$i])->toBe('x')
        ->and([$abril['totales']['asist'][$i], $abril['totales']['inasist'][$i], $abril['totales']['matric'][$i]])->toBe([1, 1, 2]);
});

it('exporta el reporte de una pestaña sin registrar respaldo, y certificados por estudiante', function () {
    $this->actingAs($this->utp, 'sanctum')->get("/api/libros/{$this->conCarga->id}/pdf?seccion=asistencia")
        ->assertOk()->assertHeader('content-type', 'application/pdf');
    $this->actingAs($this->utp, 'sanctum')->get("/api/libros/{$this->conCarga->id}/pdf?seccion=nomina")->assertOk();
    $this->actingAs($this->utp, 'sanctum')->getJson("/api/libros/{$this->conCarga->id}/pdf?seccion=no-existe")->assertNotFound();
    expect(LibroRespaldo::count())->toBe(0);

    $est = Matricula::where('curso_id', $this->conCarga->id)->first()->estudiante_id;
    foreach (['alumno_regular', 'asistencia', 'notas'] as $tipo) {
        $this->actingAs($this->utp, 'sanctum')->get("/api/libros/{$this->conCarga->id}/certificados?tipo={$tipo}&estudiantes[]={$est}")
            ->assertOk()->assertHeader('content-type', 'application/pdf');
    }
    $this->actingAs($this->utp, 'sanctum')->getJson("/api/libros/{$this->conCarga->id}/certificados?tipo=otro")->assertUnprocessable();
    $this->actingAs($this->utp, 'sanctum')->getJson("/api/libros/{$this->conCarga->id}/certificados?tipo=alumno_regular&estudiantes[]=999999")->assertUnprocessable();
    // El docente no saca certificados de un curso ajeno
    $this->actingAs($this->docente, 'sanctum')->getJson("/api/libros/{$this->conJefatura->id}/certificados?tipo=alumno_regular")->assertNotFound();
});

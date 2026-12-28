<?php

use App\Http\Controllers\Admin\ApoderadoController;
use App\Http\Controllers\Admin\AsignacionController;
use App\Http\Controllers\Admin\AsignaturaController;
use App\Http\Controllers\Admin\CatalogoController;
use App\Http\Controllers\Admin\ColegioController;
use App\Http\Controllers\Admin\CopiarCursosController;
use App\Http\Controllers\Admin\CuentaEstudianteController;
use App\Http\Controllers\Admin\CursoController;
use App\Http\Controllers\Admin\EstudianteController;
use App\Http\Controllers\Admin\MatriculaController;
use App\Http\Controllers\Admin\RecursoController;
use App\Http\Controllers\Admin\RolController;
use App\Http\Controllers\Admin\UsuarioController;
use App\Http\Controllers\AnotacionController;
use App\Http\Controllers\Asistencia\AsistenciaMensualController;
use App\Http\Controllers\Asistencia\RfidController;
use App\Http\Controllers\AulaVirtualController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\Biblioteca\BibliotecaController;
use App\Http\Controllers\CertificadoController;
use App\Http\Controllers\Curriculo\CatalogoController as OaCatalogoController;
use App\Http\Controllers\Docente\CurriculoController;
use App\Http\Controllers\Docente\InstrumentoController;
use App\Http\Controllers\Docente\MisAsignacionesController;
use App\Http\Controllers\Docente\NotasController;
use App\Http\Controllers\Docente\PlanificacionController;
use App\Http\Controllers\Emocional\AlertaController as EeAlertaController;
use App\Http\Controllers\Emocional\DiagnosticoController as EeDiagnosticoController;
use App\Http\Controllers\Emocional\EstudianteController as EeEstudianteController;
use App\Http\Controllers\Emocional\ResumenController as EeResumenController;
use App\Http\Controllers\Emocional\SesionController as EeSesionController;
use App\Http\Controllers\FamiliaController;
use App\Http\Controllers\InspectoriaController;
use App\Http\Controllers\LibretaController;
use App\Http\Controllers\LibroController;
use App\Http\Controllers\MultigradoController;
use App\Http\Controllers\NotasLibroController;
use App\Http\Controllers\Pie\CasoController;
use App\Http\Controllers\Pie\DocumentoController;
use App\Http\Controllers\Pie\LibroPieController;
use App\Http\Controllers\Pie\SeguimientoController;
use App\Http\Controllers\Student360Controller;
use App\Support\Permisos;
use Illuminate\Support\Facades\Route;

// ── Rutas públicas ────────────────────────────────────────────
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
Route::get('/login/roles', [AuthController::class, 'roles'])->middleware('throttle:30,1');

// Prueba sin lector, abrible en el navegador: GET /api/rfid/simular?codigo=RFID-000001 (o ?curso_id=2).
// Solo con RFID_SIMULADOR_GET=true (por defecto, en local); en producción responde 404.
Route::get('/rfid/simular', [RfidController::class, 'simular'])->middleware('throttle:60,1');

// ── Rutas protegidas ──────────────────────────────────────────
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::put('/perfil', [AuthController::class, 'perfil'])->middleware('throttle:30,1');
    // Usuario global (sin colegio fijo): elige con qué colegio trabaja la sesión
    Route::put('/colegio', [AuthController::class, 'colegio'])->middleware('throttle:30,1');
    Route::get('/colegios/opciones', [ColegioController::class, 'opciones']);

    // ── Menú Administrador: cada módulo con su CRUD (ver, crear, editar, eliminar) ──
    Route::prefix('admin')->group(function () {
        Route::get('/catalogos', CatalogoController::class)
            ->middleware('permiso:'.implode(',', Permisos::administracion()));

        /**
         * index/store/update/destroy de un recurso, cada uno con "<modulo>.<accion>".
         * $listan: otros permisos que también pueden leer el listado (lo usan en sus formularios).
         * $tambien: módulo alternativo que comparte las escrituras (Docentes usa el recurso usuarios).
         */
        $crud = function (string $uri, string $controller, string $param, string $modulo, array $listan = [], ?string $tambien = null) {
            $permiso = fn (string $accion) => 'permiso:'.implode(',', array_filter([
                Permisos::de($modulo, $accion), $tambien ? Permisos::de($tambien, $accion) : null,
            ]));

            Route::get($uri, [$controller, 'index'])->middleware($permiso(Permisos::VER).($listan ? ','.implode(',', $listan) : ''));
            Route::post($uri, [$controller, 'store'])->middleware($permiso(Permisos::CREAR));
            Route::match(['put', 'patch'], "{$uri}/{{$param}}", [$controller, 'update'])->middleware($permiso(Permisos::EDITAR));
            Route::delete("{$uri}/{{$param}}", [$controller, 'destroy'])->middleware($permiso(Permisos::ELIMINAR));
        };

        // Acciones por año escolar (antes de los $crud para no confundirse con {id})
        Route::post('cursos/copiar', CopiarCursosController::class)->middleware('permiso:cursos.crear');
        Route::post('matriculas/copiar', [MatriculaController::class, 'copiar'])->middleware('permiso:matriculas.crear');
        Route::post('matriculas/renumerar', [MatriculaController::class, 'renumerar'])->middleware('permiso:matriculas.editar');
        Route::get('matriculas/retiros', [MatriculaController::class, 'retiros'])->middleware('permiso:matriculas.ver');
        Route::post('matriculas/{matricula}/baja', [MatriculaController::class, 'baja'])->middleware('permiso:matriculas.editar');
        Route::get('recursos/oa', [RecursoController::class, 'objetivos'])->middleware('permiso:recursos.crear,recursos.editar');

        // Apoderados vinculados a la ficha del estudiante (cuentas con el rol Apoderado)
        Route::get('estudiantes/{estudiante}/apoderados', [ApoderadoController::class, 'index'])->middleware('permiso:estudiantes.ver');
        Route::post('estudiantes/{estudiante}/apoderados', [ApoderadoController::class, 'store'])->middleware('permiso:estudiantes.editar');
        Route::get('apoderados/cuentas', [ApoderadoController::class, 'cuentas'])->middleware('permiso:estudiantes.ver');
        Route::delete('apoderados/{vinculo}', [ApoderadoController::class, 'destroy'])->middleware('permiso:estudiantes.editar');

        // Cuenta del propio estudiante (rol Estudiante) para el aula virtual
        Route::middleware('permiso:estudiantes.editar')->group(function () {
            Route::post('estudiantes/{estudiante}/cuenta', [CuentaEstudianteController::class, 'store'])->middleware('permiso:usuarios.crear');
            Route::delete('estudiantes/{estudiante}/cuenta', [CuentaEstudianteController::class, 'destroy'])->middleware('permiso:usuarios.eliminar');
        });

        $crud('colegios', ColegioController::class, 'colegio', 'colegios');
        $crud('cursos', CursoController::class, 'curso', 'cursos', ['asignaciones.ver', 'estudiantes.ver', 'matriculas.ver']);
        $crud('estudiantes', EstudianteController::class, 'estudiante', 'estudiantes', ['matriculas.ver']);
        $crud('matriculas', MatriculaController::class, 'matricula', 'matriculas');
        $crud('asignaturas', AsignaturaController::class, 'asignatura', 'asignaturas', ['asignaciones.ver', 'recursos.crear', 'recursos.editar']);
        $crud('asignaciones', AsignacionController::class, 'asignacion', 'asignaciones');
        // Docentes = usuarios que dictan clases; sin permisos de "usuarios" el controlador limita a ellos
        $crud('usuarios', UsuarioController::class, 'usuario', 'usuarios', ['cursos.crear', 'cursos.editar', 'asignaciones.ver'], 'docentes');
        $crud('roles', RolController::class, 'rol', 'roles', ['usuarios.ver']);
        // Biblioteca: el archivo va multipart, por eso el front edita con POST + _method=PUT
        $crud('recursos', RecursoController::class, 'recurso', 'recursos');
    });

    // ── Biblioteca pedagógica: la consultan los docentes y quien la administra ──
    Route::prefix('biblioteca')->middleware('permiso:recursos.ver,'.Permisos::DICTAR_CLASES)->group(function () {
        Route::get('/', [BibliotecaController::class, 'index']);
        Route::get('/{recurso}/archivo', [BibliotecaController::class, 'archivo'])->whereNumber('recurso');
    });

    // ── Libro de clases: todos con "libros.ver"; el docente, los de su carga o jefatura ──
    Route::prefix('libros')->middleware('permiso:'.Permisos::VER_LIBROS.','.Permisos::DICTAR_CLASES)->group(function () {
        Route::get('/', [LibroController::class, 'index']);
        Route::get('/{curso}', [LibroController::class, 'show'])->whereNumber('curso');
        Route::get('/{curso}/pdf', [LibroController::class, 'pdf'])->whereNumber('curso');
        Route::get('/{curso}/certificados', [CertificadoController::class, 'estudiantes'])->whereNumber('curso');
        Route::get('/verificar/{hash}', [LibroController::class, 'verificar'])->where('hash', '[a-f0-9]{64}');
    });

    // ── Certificados y constancias en PDF: cada documento exige además su permiso (App\Support\Certificados) ──
    Route::prefix('certificados')->middleware('permiso:'.Permisos::VER_LIBROS.','.Permisos::DICTAR_CLASES.',pie.ver,emocional.ver,anotaciones.ver,docentes.ver')->group(function () {
        Route::get('/catalogos', [CertificadoController::class, 'catalogos']);
        Route::get('/cursos/{curso}/nomina', [CertificadoController::class, 'nomina'])->whereNumber('curso');
        Route::get('/cursos/{curso}', [CertificadoController::class, 'estudiantes'])->whereNumber('curso');
        Route::get('/funcionarios/{usuario}', [CertificadoController::class, 'funcionario'])->whereNumber('usuario');
    });

    // ── Portal de familia: el apoderado solo ve a los estudiantes vinculados a su cuenta ──
    Route::prefix('familia')->middleware('permiso:'.Permisos::VER_FAMILIA)->group(function () {
        Route::get('/hijos', [FamiliaController::class, 'hijos']);
        Route::get('/hijos/{estudiante}', [FamiliaController::class, 'show'])->whereNumber('estudiante');
    });

    // ── Libreta del estudiante: apoderado (sus hijos), personal con libreta.ver (todos), docente (sus cursos) ──
    Route::prefix('libreta')->middleware('permiso:'.Permisos::VER_FAMILIA.','.Permisos::VER_LIBRETAS.','.Permisos::DICTAR_CLASES)->group(function () {
        Route::get('/estudiantes', [LibretaController::class, 'estudiantes']);
        Route::get('/{estudiante}', [LibretaController::class, 'show'])->whereNumber('estudiante');
        Route::post('/{estudiante}/entradas', [LibretaController::class, 'store'])->whereNumber('estudiante')->middleware('throttle:30,1');
        Route::post('/entradas/{entrada}/responder', [LibretaController::class, 'responder'])->whereNumber('entrada');
    });

    // ── Anotaciones positivas y negativas (hoja de vida del libro): anotaciones.ver todas; el docente, sus cursos ──
    Route::prefix('anotaciones')->middleware('permiso:anotaciones.ver,anotaciones.crear,'.Permisos::DICTAR_CLASES)->group(function () {
        Route::get('/catalogos', [AnotacionController::class, 'catalogos']);
        Route::get('/cursos/{curso}/nomina', [AnotacionController::class, 'nomina'])->whereNumber('curso');
        Route::get('/', [AnotacionController::class, 'index']);
        Route::post('/', [AnotacionController::class, 'store']);
        Route::put('/{anotacion}', [AnotacionController::class, 'update'])->whereNumber('anotacion');
        Route::delete('/{anotacion}', [AnotacionController::class, 'destroy'])->whereNumber('anotacion');
    });

    // ── Aula virtual por curso: docente (sus cursos), aula.* (todos) y estudiante (su curso, solo lo publicado) ──
    Route::prefix('aula')->middleware(['permiso:aula.ver,aula.crear,aula.editar,'.Permisos::ENTREGAR_AULA.','.Permisos::DICTAR_CLASES, 'cache.headers:private;no_store'])->group(function () {
        Route::get('/cursos', [AulaVirtualController::class, 'cursos']);
        Route::get('/cursos/{curso}/sesiones', [AulaVirtualController::class, 'index'])->whereNumber('curso');
        Route::post('/cursos/{curso}/sesiones', [AulaVirtualController::class, 'store'])->whereNumber('curso');
        Route::get('/sesiones/{sesion}', [AulaVirtualController::class, 'show'])->whereNumber('sesion');
        Route::put('/sesiones/{sesion}', [AulaVirtualController::class, 'update'])->whereNumber('sesion');
        Route::delete('/sesiones/{sesion}', [AulaVirtualController::class, 'destroy'])->whereNumber('sesion');
        Route::put('/sesiones/{sesion}/publicar', [AulaVirtualController::class, 'publicar'])->whereNumber('sesion');
        Route::post('/sesiones/{sesion}/entrega', [AulaVirtualController::class, 'entregar'])->whereNumber('sesion')->middleware('throttle:30,1');
        Route::put('/entregas/{entrega}', [AulaVirtualController::class, 'retroalimentar'])->whereNumber('entrega');
    });

    // ── Inspectoría digital: ingresos y salidas autorizados; el docente consulta los de sus cursos ──
    Route::prefix('inspectoria')->middleware('permiso:inspectoria.ver,inspectoria.crear,'.Permisos::DICTAR_CLASES)->group(function () {
        Route::get('/catalogos', [InspectoriaController::class, 'catalogos']);
        Route::get('/', [InspectoriaController::class, 'index']);
        Route::get('/cursos/{curso}/nomina', [InspectoriaController::class, 'nomina'])->whereNumber('curso');
        Route::post('/', [InspectoriaController::class, 'store'])->middleware('permiso:inspectoria.crear');
        Route::put('/{pase}', [InspectoriaController::class, 'update'])->whereNumber('pase')->middleware('permiso:inspectoria.editar');
        Route::post('/{pase}/regreso', [InspectoriaController::class, 'regreso'])->whereNumber('pase')->middleware('permiso:inspectoria.crear');
        Route::post('/{pase}/anular', [InspectoriaController::class, 'anular'])->whereNumber('pase')->middleware('permiso:inspectoria.eliminar');
    });

    // ── Educación emocional: plan, sesiones, seguimiento de bienestar (confidencial), protocolo DEC y diagnóstico DIA ──
    Route::prefix('emocional')->group(function () {
        $ver = 'permiso:emocional.ver';
        $crear = 'permiso:emocional.crear';
        $editar = 'permiso:emocional.editar';
        $eliminar = 'permiso:emocional.eliminar';

        // El docente ("emocional.reportar" o "clases.dictar") solo activa el protocolo DEC en sus cursos y ve lo que reportó
        Route::get('/catalogos', [EeResumenController::class, 'catalogos'])->middleware('permiso:emocional.ver,emocional.reportar,clases.dictar');
        Route::get('/protocolo/estudiantes', [EeAlertaController::class, 'estudiantes'])->middleware('permiso:emocional.reportar,emocional.crear,clases.dictar');
        Route::get('/protocolo/mis-reportes', [EeAlertaController::class, 'misReportes'])->middleware('permiso:emocional.reportar,emocional.crear,clases.dictar');
        Route::post('/protocolo', [EeAlertaController::class, 'protocolo'])->middleware('permiso:emocional.reportar,emocional.crear,clases.dictar');

        Route::get('/resumen', [EeResumenController::class, 'resumen'])->middleware($ver);
        Route::get('/plan', [EeResumenController::class, 'plan'])->middleware($ver);
        Route::get('/orientacion', [EeResumenController::class, 'orientacion'])->middleware($ver);

        Route::get('/sesiones', [EeSesionController::class, 'index'])->middleware($ver);
        Route::post('/sesiones', [EeSesionController::class, 'store'])->middleware($crear);
        Route::put('/sesiones/{sesion}', [EeSesionController::class, 'update'])->middleware($editar);
        Route::delete('/sesiones/{sesion}', [EeSesionController::class, 'destroy'])->middleware($eliminar);

        Route::get('/alertas', [EeAlertaController::class, 'index'])->middleware($ver);
        Route::get('/alertas/{alerta}', [EeAlertaController::class, 'show'])->middleware($ver);
        Route::post('/alertas', [EeAlertaController::class, 'store'])->middleware($crear);
        Route::put('/alertas/{alerta}', [EeAlertaController::class, 'update'])->middleware($editar);
        Route::delete('/alertas/{alerta}', [EeAlertaController::class, 'destroy'])->middleware($eliminar);
        Route::post('/alertas/{alerta}/intervenciones', [EeAlertaController::class, 'storeIntervencion'])->middleware($editar);
        Route::put('/intervenciones/{intervencion}', [EeAlertaController::class, 'updateIntervencion'])->middleware($editar);
        Route::delete('/intervenciones/{intervencion}', [EeAlertaController::class, 'destroyIntervencion'])->middleware($editar);

        Route::get('/diagnosticos', [EeDiagnosticoController::class, 'planilla'])->middleware($ver);
        Route::get('/diagnosticos/resultados', [EeDiagnosticoController::class, 'resultados'])->middleware($ver);
        Route::put('/diagnosticos', [EeDiagnosticoController::class, 'guardar'])->middleware($editar);

        Route::get('/estudiantes', [EeEstudianteController::class, 'index'])->middleware($ver);
        Route::get('/estudiantes/{estudiante}', [EeEstudianteController::class, 'show'])->middleware($ver);
    });

    // ── Student 360: todos con "student360.ver"; el docente, sus cursos. PIE en detalle solo con "pie.ver" ──
    Route::prefix('student360')->middleware('permiso:'.Permisos::VER_STUDENT360.','.Permisos::DICTAR_CLASES)->group(function () {
        Route::get('/filtros', [Student360Controller::class, 'filtros']);
        Route::get('/', [Student360Controller::class, 'index']);
        Route::get('/{estudiante}', [Student360Controller::class, 'show'])->whereNumber('estudiante');
    });

    // ── Asistencia mensual por curso (hoja del libro, PDF y Excel): todos con "asistencia.ver"; el docente, sus cursos ──
    Route::prefix('asistencia')->middleware('permiso:'.Permisos::VER_ASISTENCIA.','.Permisos::DICTAR_CLASES)->group(function () {
        Route::get('/filtros', [AsistenciaMensualController::class, 'filtros']);
        Route::get('/{curso}', [AsistenciaMensualController::class, 'show'])->whereNumber('curso');
        Route::put('/{curso}', [AsistenciaMensualController::class, 'tomar'])->whereNumber('curso');
        Route::delete('/{curso}', [AsistenciaMensualController::class, 'quitar'])->whereNumber('curso');
        Route::get('/{curso}/pdf', [AsistenciaMensualController::class, 'pdf'])->whereNumber('curso');
        Route::get('/{curso}/excel', [AsistenciaMensualController::class, 'excel'])->whereNumber('curso');
    });

    // ── Asistencia RFID: panel en vivo (todos con "rfid.ver"; el docente, sus cursos); cada marca se avisa al socket ──
    Route::prefix('rfid')->middleware('permiso:'.Permisos::VER_RFID.','.Permisos::DICTAR_CLASES)->group(function () {
        Route::get('/cursos', [RfidController::class, 'cursos']);
        Route::get('/estudiantes', [RfidController::class, 'estudiantes']);
        Route::get('/marcas/hoy', [RfidController::class, 'hoy']);
        Route::post('/marcar', [RfidController::class, 'marcar'])->middleware('throttle:120,1');
    });

    // ── Currículum y OA: catálogo curricular versionado (UTP lo mantiene; docentes lo consultan) ──
    Route::prefix('curriculum')->group(function () {
        Route::get('/catalogos', [OaCatalogoController::class, 'catalogos'])->middleware('permiso:curriculum.ver');
        Route::get('/oa', [OaCatalogoController::class, 'index'])->middleware('permiso:curriculum.ver');
        Route::post('/oa', [OaCatalogoController::class, 'store'])->middleware('permiso:curriculum.crear');
        Route::post('/oa/importar', [OaCatalogoController::class, 'importar'])->middleware('permiso:curriculum.crear');
        Route::put('/oa/{oa}', [OaCatalogoController::class, 'update'])->middleware('permiso:curriculum.editar');
        Route::post('/oa/{oa}/retirar', [OaCatalogoController::class, 'retirar'])->middleware('permiso:curriculum.editar');
        Route::delete('/oa/{oa}', [OaCatalogoController::class, 'destroy'])->middleware('permiso:curriculum.eliminar');
    });

    // ── PIE / Inclusión: casos por estudiante y año, expediente (documentos e imágenes) y bitácora ──
    Route::prefix('pie')->group(function () {
        $ver = 'permiso:pie.ver';
        $editar = 'permiso:pie.editar';

        Route::get('/catalogos', [CasoController::class, 'catalogos'])->middleware($ver);
        Route::get('/estudiantes', [CasoController::class, 'estudiantes'])->middleware('permiso:pie.crear');
        Route::get('/casos', [CasoController::class, 'index'])->middleware($ver);
        Route::get('/casos/{caso}', [CasoController::class, 'show'])->middleware($ver)->whereNumber('caso');
        Route::post('/casos', [CasoController::class, 'store'])->middleware('permiso:pie.crear');
        Route::put('/casos/{caso}', [CasoController::class, 'update'])->middleware($editar)->whereNumber('caso');
        Route::delete('/casos/{caso}', [CasoController::class, 'destroy'])->middleware('permiso:pie.eliminar')->whereNumber('caso');

        // Documentos e imágenes (multipart); el archivo se sirve por la API, nunca público
        Route::post('/casos/{caso}/documentos', [DocumentoController::class, 'store'])->middleware($editar);
        Route::put('/documentos/{documento}', [DocumentoController::class, 'update'])->middleware($editar);
        Route::delete('/documentos/{documento}', [DocumentoController::class, 'destroy'])->middleware($editar);
        Route::get('/documentos/{documento}/archivo', [DocumentoController::class, 'archivo'])->middleware($ver);

        Route::post('/casos/{caso}/seguimientos', [SeguimientoController::class, 'store'])->middleware($editar);
        Route::put('/seguimientos/{seguimiento}', [SeguimientoController::class, 'update'])->middleware($editar);
        Route::delete('/seguimientos/{seguimiento}', [SeguimientoController::class, 'destroy'])->middleware($editar);

        // Libro de Clases PIE por curso (hojas del libro impreso como documentos por clave)
        Route::prefix('libro')->group(function () use ($ver, $editar) {
            Route::get('/cursos', [LibroPieController::class, 'cursos'])->middleware($ver);
            Route::get('/{curso}', [LibroPieController::class, 'show'])->middleware($ver)->whereNumber('curso');
            Route::get('/{curso}/serie/{prefijo}', [LibroPieController::class, 'serie'])->middleware($ver)->whereNumber('curso');
            Route::get('/{curso}/hojas/{clave}', [LibroPieController::class, 'hoja'])->middleware($ver)->whereNumber('curso')->where('clave', '.+');
            Route::put('/{curso}/hojas/{clave}', [LibroPieController::class, 'guardar'])->middleware($editar)->whereNumber('curso')->where('clave', '.+');
            Route::post('/{curso}/actividades/{fecha}/firma', [LibroPieController::class, 'firmar'])->middleware($editar)->whereNumber('curso');
            Route::delete('/{curso}/actividades/{fecha}/firma', [LibroPieController::class, 'quitarFirma'])->middleware($editar)->whereNumber('curso');
        });
    });

    // ── Notas del libro: planilla por asignación (docente: su carga; notas.ver|crear|editar|eliminar: todas) ──
    Route::prefix('notas')->middleware('permiso:notas.ver,'.Permisos::DICTAR_CLASES)->group(function () {
        Route::get('/asignaciones', [NotasLibroController::class, 'asignaciones']);
        Route::get('/planilla/{asignacion}', [NotasLibroController::class, 'show'])->whereNumber('asignacion');
        Route::put('/planilla/{asignacion}', [NotasLibroController::class, 'guardar'])->whereNumber('asignacion');
        Route::post('/planilla/{asignacion}/evaluaciones', [NotasLibroController::class, 'storeEvaluacion'])->whereNumber('asignacion');
        Route::get('/planilla/{asignacion}/oa', [NotasLibroController::class, 'oa'])->whereNumber('asignacion');
        Route::put('/evaluaciones/{evaluacion}', [NotasLibroController::class, 'updateEvaluacion'])->whereNumber('evaluacion');
        Route::delete('/evaluaciones/{evaluacion}', [NotasLibroController::class, 'destroyEvaluacion'])->whereNumber('evaluacion');
    });

    // ── Aula Multigrado Rural: planificación articulada (tema común + OA por curso), revisión UTP, libro y Microcentro ──
    Route::prefix('multigrado')->middleware('permiso:multigrado.ver,multigrado.crear,'.Permisos::DICTAR_CLASES)->group(function () {
        Route::get('/catalogos', [MultigradoController::class, 'catalogos']);
        Route::get('/cursos', [MultigradoController::class, 'cursos']);
        Route::get('/oa', [MultigradoController::class, 'oa']);
        Route::get('/sugerencias', [MultigradoController::class, 'sugerencias']);
        Route::get('/cobertura', [MultigradoController::class, 'cobertura']);
        Route::get('/microcentro', [MultigradoController::class, 'microcentro']);
        Route::post('/microcentro/{id}/duplicar', [MultigradoController::class, 'duplicar'])->whereNumber('id');

        Route::get('/planificaciones', [MultigradoController::class, 'index']);
        Route::post('/planificaciones', [MultigradoController::class, 'store']);
        Route::get('/planificaciones/{planificacion}', [MultigradoController::class, 'show'])->whereNumber('planificacion');
        Route::put('/planificaciones/{planificacion}', [MultigradoController::class, 'update'])->whereNumber('planificacion');
        Route::delete('/planificaciones/{planificacion}', [MultigradoController::class, 'destroy'])->whereNumber('planificacion');
        Route::post('/planificaciones/{planificacion}/enviar', [MultigradoController::class, 'enviar'])->whereNumber('planificacion');
        Route::post('/planificaciones/{planificacion}/revisar', [MultigradoController::class, 'revisar'])->whereNumber('planificacion')->middleware('permiso:multigrado.editar');
        Route::post('/planificaciones/{planificacion}/publicar', [MultigradoController::class, 'publicar'])->whereNumber('planificacion');
        Route::post('/planificaciones/{planificacion}/compartir', [MultigradoController::class, 'compartir'])->whereNumber('planificacion');
    });

    // ── Trabajo docente: planificador y creador de evaluaciones (datos propios) ──
    Route::prefix('docente')->middleware('permiso:'.Permisos::DICTAR_CLASES)->group(function () {
        Route::get('/asignaciones', MisAsignacionesController::class);
        Route::get('/oa', [CurriculoController::class, 'index']);

        Route::apiResource('planificaciones', PlanificacionController::class)->except('show')
            ->parameters(['planificaciones' => 'planificacion']);

        Route::post('/instrumentos/generar', [InstrumentoController::class, 'generar'])->middleware('throttle:20,1');
        Route::get('/instrumentos/escala', [InstrumentoController::class, 'escala']);
        Route::apiResource('instrumentos', InstrumentoController::class);
        Route::get('/instrumentos/{instrumento}/notas', [NotasController::class, 'show']);
        Route::put('/instrumentos/{instrumento}/notas', [NotasController::class, 'update']);
    });
});

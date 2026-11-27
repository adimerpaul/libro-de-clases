<?php

use App\Models\Colegio;
use Database\Seeders\ColegiosDemoSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * 1) Todo dato del libro que haya quedado sin colegio pasa al colegio 1 (principal).
 *    Las asignaturas del catálogo nacional siguen sin colegio (comunes) y los
 *    usuarios globales (Administrador) no se tocan.
 * 2) Datos ficticios para tres colegios más (ColegiosDemoSeeder): docentes,
 *    cursos, asignación docente y estudiantes matriculados.
 *    En una base nueva (migrate:fresh --seed) el paso 2 lo hace DatabaseSeeder al
 *    final, después de poblar el colegio principal; aquí solo corre si este ya tiene estudiantes.
 */
return new class extends Migration
{
    private const TABLAS = [
        'cursos', 'asignaciones', 'estudiantes', 'matriculas', 'planificaciones', 'instrumentos',
        'instrumento_preguntas', 'calificaciones', 'recursos', 'tarjetas_rfid', 'marcas_rfid', 'pie_casos',
        'pie_documentos', 'pie_seguimientos', 'pie_libro_hojas', 'vinculos_apoderado', 'libreta_entradas',
        'ee_sesiones', 'ee_alertas', 'ee_intervenciones', 'ee_diagnosticos', 'libro_respaldos',
    ];

    public function up(): void
    {
        $principal = DB::table('colegios')->orderBy('id')->value('id');
        if (! $principal) {
            return;
        }

        foreach (self::TABLAS as $tabla) {
            DB::table($tabla)->whereNull('colegio_id')->update(['colegio_id' => $principal]);
        }

        if (app()->environment('testing') || ! DB::table('estudiantes')->where('colegio_id', $principal)->exists()) {
            return;
        }

        (new ColegiosDemoSeeder)->run();
    }

    public function down(): void
    {
        // Quita solo los datos ficticios de los colegios demo (cuentas @<rbd>.demo.cl y sus cursos/estudiantes)
        $ids = Colegio::whereIn('rbd', [6585, 5608, 5567])->pluck('id');
        foreach (['calificaciones', 'matriculas', 'asignaciones', 'estudiantes', 'cursos'] as $tabla) {
            DB::table($tabla)->whereIn('colegio_id', $ids)->delete();
        }
        $usuarios = DB::table('users')->whereIn('colegio_id', $ids)->where('email', 'like', '%.demo.cl')->pluck('id');
        DB::table('model_has_roles')->whereIn('model_id', $usuarios)->where('model_type', 'App\\Models\\User')->delete();
        DB::table('users')->whereIn('id', $usuarios)->delete();
    }
};

<?php

use Database\Seeders\PlanificacionesDemoSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Clases ficticias (realizadas y planificadas) en cada asignación del año que aún no tiene,
 * para que el leccionario y las planificaciones del Libro de Clases muestren datos en todos
 * los colegios. En una base nueva lo hace DatabaseSeeder; se omite en las pruebas.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (app()->environment('testing') || ! DB::table('estudiantes')->exists()) {
            return;
        }

        (new PlanificacionesDemoSeeder)->run();
    }

    public function down(): void
    {
        // Las clases demo se reconocen por sus textos fijos
        DB::table('planificaciones')
            ->where('adecuaciones', 'Instrucciones graduadas y apoyo visual para quien lo requiera (DUA).')
            ->delete();
    }
};

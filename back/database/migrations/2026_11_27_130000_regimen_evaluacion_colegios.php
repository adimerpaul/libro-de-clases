<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Régimen de evaluación por colegio (semestral o trimestral, App\Support\PeriodosEvaluacion)
 * y la columna de la planilla pasa de "semestre" a "periodo" (1–2 o 1–3 según el régimen).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('colegios', function (Blueprint $table) {
            $table->string('regimen_evaluacion', 20)->default('semestral')->after('niveles');
        });

        Schema::table('notas_evaluaciones', function (Blueprint $table) {
            $table->renameColumn('semestre', 'periodo');
        });
    }

    public function down(): void
    {
        Schema::table('notas_evaluaciones', function (Blueprint $table) {
            $table->renameColumn('periodo', 'semestre');
        });

        Schema::table('colegios', function (Blueprint $table) {
            $table->dropColumn('regimen_evaluacion');
        });
    }
};

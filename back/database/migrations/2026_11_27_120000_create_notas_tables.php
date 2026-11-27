<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/**
 * Planilla de notas del libro de clases (formato del libro físico: una columna por evaluación).
 * - notas_evaluaciones: columna de la planilla de una asignación (curso + asignatura): nombre,
 *   fecha, semestre, coeficiente, si promedia (p. ej. un diagnóstico no) y OA opcional.
 * - notas: nota 1,0–7,0 de un estudiante en una evaluación (auditada).
 * Las notas de instrumentos (calificaciones) se suman a la misma planilla (App\Support\PlanillaNotas).
 * Permisos "notas.ver|crear|editar|eliminar" (el docente trabaja su carga con clases.dictar).
 */
return new class extends Migration
{
    private const PERMISOS = ['notas.ver', 'notas.crear', 'notas.editar', 'notas.eliminar'];

    /** Rol => permisos que recibe */
    private const ROLES = [
        'Administrador' => self::PERMISOS,
        'UTP' => ['notas.ver', 'notas.crear', 'notas.editar'],
        'Dirección' => ['notas.ver'],
        'Educadora diferencial' => ['notas.ver'],
    ];

    public function up(): void
    {
        $conFk = DB::getDriverName() !== 'sqlite';
        $colegio = function (Blueprint $t) use ($conFk) {
            $c = $t->foreignId('colegio_id')->nullable();
            $conFk ? $c->constrained('colegios') : $t->index('colegio_id');
        };

        Schema::create('notas_evaluaciones', function (Blueprint $table) use ($colegio) {
            $table->id();
            $colegio($table);
            $table->foreignId('asignacion_id')->constrained('asignaciones')->cascadeOnDelete();
            $table->foreignId('docente_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('objetivo_aprendizaje_id')->nullable()->constrained('objetivos_aprendizaje')->nullOnDelete();
            $table->string('nombre', 150);
            $table->date('fecha')->nullable();
            $table->unsignedTinyInteger('semestre')->default(1);
            $table->unsignedTinyInteger('coeficiente')->default(1);
            $table->boolean('promedia')->default(true);
            $table->string('descripcion', 300)->nullable();
            $table->softDeletes();
            $table->timestamps();

            $table->index(['asignacion_id', 'semestre']);
        });

        Schema::create('notas', function (Blueprint $table) use ($colegio) {
            $table->id();
            $colegio($table);
            $table->foreignId('evaluacion_id')->constrained('notas_evaluaciones')->cascadeOnDelete();
            $table->foreignId('estudiante_id')->constrained('estudiantes')->cascadeOnDelete();
            $table->decimal('nota', 2, 1);
            $table->string('observacion', 200)->nullable();
            $table->foreignId('registrado_por_id')->nullable()->constrained('users')->nullOnDelete();
            $table->softDeletes();
            $table->timestamps();

            $table->index(['evaluacion_id', 'estudiante_id']);
            $table->index('estudiante_id');
        });

        $now = now();
        foreach (self::PERMISOS as $permiso) {
            DB::table('permissions')->insertOrIgnore(['name' => $permiso, 'guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now]);
        }
        $ids = DB::table('permissions')->where('guard_name', 'web')->whereIn('name', self::PERMISOS)->pluck('id', 'name');
        foreach (self::ROLES as $rol => $permisos) {
            $rolId = DB::table('roles')->where(['name' => $rol, 'guard_name' => 'web'])->value('id');
            foreach ($rolId ? $permisos : [] as $p) {
                DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $ids[$p], 'role_id' => $rolId]);
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('notas');
        Schema::dropIfExists('notas_evaluaciones');

        $ids = DB::table('permissions')->where('guard_name', 'web')->whereIn('name', self::PERMISOS)->pluck('id');
        DB::table('model_has_permissions')->whereIn('permission_id', $ids)->delete();
        DB::table('role_has_permissions')->whereIn('permission_id', $ids)->delete();
        DB::table('permissions')->whereIn('id', $ids)->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};

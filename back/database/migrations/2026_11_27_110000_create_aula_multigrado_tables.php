<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/**
 * Aula Multigrado Rural (aulamultigrado/, Ecosistema 4.3). Catálogos en App\Support\Multigrado.
 * - mg_planificaciones: planificación articulada (tema común, inicio/desarrollo/cierre comunes,
 *   bloque de gestión simultánea, metodologías, recursos, producto de evaluación común),
 *   revisión UTP, registro en el libro y Microcentro.
 * - mg_planificacion_cursos: un curso del aula combinada con su OA oficial (snapshot del código,
 *   texto y versión curricular), actividad, evidencia, apoyo y criterio diferenciados, y la clase
 *   del leccionario (planificaciones) creada al registrarla en el libro.
 * Permisos "multigrado.ver|crear|editar|eliminar" (el docente trabaja lo propio con clases.dictar).
 */
return new class extends Migration
{
    private const PERMISOS = ['multigrado.ver', 'multigrado.crear', 'multigrado.editar', 'multigrado.eliminar'];

    /** Rol => permisos que recibe */
    private const ROLES = [
        'Administrador' => self::PERMISOS,
        'UTP' => ['multigrado.ver', 'multigrado.crear', 'multigrado.editar'],
        'Dirección' => ['multigrado.ver'],
        'Educadora diferencial' => ['multigrado.ver'],
    ];

    public function up(): void
    {
        $conFk = DB::getDriverName() !== 'sqlite';

        Schema::create('mg_planificaciones', function (Blueprint $table) use ($conFk) {
            $table->id();
            $colegio = $table->foreignId('colegio_id')->nullable();
            $conFk ? $colegio->constrained('colegios') : $table->index('colegio_id');
            $table->foreignId('docente_id')->constrained('users');
            $table->foreignId('asignatura_id')->constrained('asignaturas');
            $table->unsignedSmallInteger('anio');
            $table->date('fecha');
            $table->time('hora_inicio')->nullable();
            $table->unsignedSmallInteger('duracion_minutos')->default(90);
            $table->string('tema', 200);
            $table->string('pregunta', 500)->nullable();
            $table->string('contexto', 100)->nullable();
            $table->text('inicio')->nullable();
            $table->text('desarrollo')->nullable();
            $table->text('cierre')->nullable();
            $table->json('momentos')->nullable();
            $table->json('metodologias')->nullable();
            $table->json('recursos')->nullable();
            $table->string('producto', 200)->nullable();
            $table->string('estado', 20)->default('borrador');
            $table->text('observacion_utp')->nullable();
            $table->foreignId('revisado_por_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('revisado_en')->nullable();
            $table->foreignId('publicada_por_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('publicada_en')->nullable();
            $table->boolean('en_microcentro')->default(false);
            $table->foreignId('origen_id')->nullable()->constrained('mg_planificaciones')->nullOnDelete();
            $table->softDeletes();
            $table->timestamps();

            $table->index(['anio', 'docente_id']);
            $table->index(['anio', 'estado']);
        });

        Schema::create('mg_planificacion_cursos', function (Blueprint $table) use ($conFk) {
            $table->id();
            $colegio = $table->foreignId('colegio_id')->nullable();
            $conFk ? $colegio->constrained('colegios') : $table->index('colegio_id');
            $table->foreignId('planificacion_id')->constrained('mg_planificaciones')->cascadeOnDelete();
            $table->foreignId('curso_id')->constrained('cursos');
            $table->string('nivel', 30);
            $table->unsignedTinyInteger('orden')->default(0);
            $table->foreignId('objetivo_aprendizaje_id')->nullable()->constrained('objetivos_aprendizaje')->nullOnDelete();
            // Snapshot del OA oficial al guardar (el texto no se edita)
            $table->string('oa_codigo', 60)->nullable();
            $table->text('oa_texto')->nullable();
            $table->string('oa_version', 100)->nullable();
            $table->text('actividad')->nullable();
            $table->string('evidencia', 300)->nullable();
            $table->string('apoyo', 20)->nullable();
            $table->text('criterio')->nullable();
            $table->foreignId('leccion_id')->nullable()->constrained('planificaciones')->nullOnDelete();
            $table->softDeletes();
            $table->timestamps();

            $table->index('curso_id');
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
        Schema::dropIfExists('mg_planificacion_cursos');
        Schema::dropIfExists('mg_planificaciones');

        $ids = DB::table('permissions')->where('guard_name', 'web')->whereIn('name', self::PERMISOS)->pluck('id');
        DB::table('model_has_permissions')->whereIn('permission_id', $ids)->delete();
        DB::table('role_has_permissions')->whereIn('permission_id', $ids)->delete();
        DB::table('permissions')->whereIn('id', $ids)->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};

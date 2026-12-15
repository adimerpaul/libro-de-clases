<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/**
 * Aula virtual por curso: sesiones (virtuales o presenciales) y entregas de los estudiantes.
 * Permisos "aula.ver|crear|editar|eliminar" (el docente gestiona sus cursos con clases.dictar) y
 * "aula.entregar" para el rol nuevo "Estudiante", cuya cuenta se vincula a su ficha (estudiantes.user_id).
 */
return new class extends Migration
{
    private const CRUD = ['aula.ver', 'aula.crear', 'aula.editar', 'aula.eliminar'];

    private const ENTREGAR = 'aula.entregar';

    private const ROL = 'Estudiante';

    /** Rol => permisos que recibe (aula.ver: solo sesiones publicadas, sin entregas) */
    private const ROLES = [
        'Administrador' => self::CRUD,
        'UTP' => ['aula.ver'],
        'Dirección' => ['aula.ver'],
        'Educadora diferencial' => ['aula.ver'],
        self::ROL => [self::ENTREGAR],
    ];

    public function up(): void
    {
        $conFk = DB::getDriverName() !== 'sqlite';

        Schema::table('estudiantes', function (Blueprint $table) use ($conFk) {
            $c = $table->foreignId('user_id')->nullable();
            $conFk ? $c->constrained('users')->nullOnDelete() : $table->index('user_id');
        });

        Schema::create('aula_sesiones', function (Blueprint $table) use ($conFk) {
            $table->id();
            $c = $table->foreignId('colegio_id')->nullable();
            $conFk ? $c->constrained('colegios') : $table->index('colegio_id');
            $table->foreignId('curso_id')->constrained('cursos')->cascadeOnDelete();
            $table->foreignId('asignatura_id')->nullable()->constrained('asignaturas')->nullOnDelete();
            $table->foreignId('autor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('titulo', 150);
            $table->string('modalidad', 12);
            $table->date('fecha');
            $table->string('hora_inicio', 5)->nullable();
            $table->text('instrucciones');
            $table->string('enlace_reunion', 2048)->nullable();
            $table->string('enlace_material', 2048)->nullable();
            $table->text('actividad')->nullable();
            $table->timestamp('publicada_en')->nullable();
            $table->softDeletes();
            $table->timestamps();

            $table->index(['curso_id', 'fecha']);
        });

        Schema::create('aula_entregas', function (Blueprint $table) use ($conFk) {
            $table->id();
            $c = $table->foreignId('colegio_id')->nullable();
            $conFk ? $c->constrained('colegios') : $table->index('colegio_id');
            $table->foreignId('sesion_id')->constrained('aula_sesiones')->cascadeOnDelete();
            $table->foreignId('estudiante_id')->constrained('estudiantes')->cascadeOnDelete();
            $table->text('respuesta');
            $table->text('retroalimentacion')->nullable();
            $table->foreignId('revisor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('revisada_en')->nullable();
            $table->softDeletes();
            $table->timestamps();

            $table->index(['sesion_id', 'estudiante_id']);
        });

        $now = now();
        $permisos = [...self::CRUD, self::ENTREGAR];
        foreach ($permisos as $permiso) {
            DB::table('permissions')->insertOrIgnore(['name' => $permiso, 'guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now]);
        }
        DB::table('roles')->insertOrIgnore(['name' => self::ROL, 'guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now]);
        $ids = DB::table('permissions')->where('guard_name', 'web')->whereIn('name', $permisos)->pluck('id', 'name');
        foreach (self::ROLES as $rol => $delRol) {
            $rolId = DB::table('roles')->where(['name' => $rol, 'guard_name' => 'web'])->value('id');
            foreach ($rolId ? $delRol : [] as $p) {
                DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $ids[$p], 'role_id' => $rolId]);
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('aula_entregas');
        Schema::dropIfExists('aula_sesiones');
        $conFk = DB::getDriverName() !== 'sqlite';
        Schema::table('estudiantes', function (Blueprint $table) use ($conFk) {
            $conFk ? $table->dropForeign(['user_id']) : $table->dropIndex(['user_id']);
            $table->dropColumn('user_id');
        });

        $rolId = DB::table('roles')->where(['name' => self::ROL, 'guard_name' => 'web'])->value('id');
        DB::table('model_has_roles')->where('role_id', $rolId)->delete();
        DB::table('role_has_permissions')->where('role_id', $rolId)->delete();
        DB::table('roles')->where('id', $rolId)->delete();

        $ids = DB::table('permissions')->where('guard_name', 'web')->whereIn('name', [...self::CRUD, self::ENTREGAR])->pluck('id');
        DB::table('model_has_permissions')->whereIn('permission_id', $ids)->delete();
        DB::table('role_has_permissions')->whereIn('permission_id', $ids)->delete();
        DB::table('permissions')->whereIn('id', $ids)->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};

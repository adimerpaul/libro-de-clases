<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/**
 * Anotaciones del libro de clases (hoja de vida del estudiante): positivas y negativas,
 * por curso (el año lo da el curso), con categoría, gravedad (negativas) y asignatura opcional.
 * Permisos "anotaciones.ver|crear|editar|eliminar"; el docente anota en sus cursos con clases.dictar.
 */
return new class extends Migration
{
    private const PERMISOS = ['anotaciones.ver', 'anotaciones.crear', 'anotaciones.editar', 'anotaciones.eliminar'];

    /** Rol => permisos que recibe */
    private const ROLES = [
        'Administrador' => self::PERMISOS,
        'Convivencia' => self::PERMISOS,
        'UTP' => ['anotaciones.ver', 'anotaciones.crear'],
        'Dirección' => ['anotaciones.ver'],
        'Educadora diferencial' => ['anotaciones.ver'],
    ];

    public function up(): void
    {
        $conFk = DB::getDriverName() !== 'sqlite';

        Schema::create('anotaciones', function (Blueprint $table) use ($conFk) {
            $table->id();
            $c = $table->foreignId('colegio_id')->nullable();
            $conFk ? $c->constrained('colegios') : $table->index('colegio_id');
            $table->foreignId('estudiante_id')->constrained('estudiantes')->cascadeOnDelete();
            $table->foreignId('curso_id')->constrained('cursos')->cascadeOnDelete();
            $table->foreignId('asignatura_id')->nullable()->constrained('asignaturas')->nullOnDelete();
            $table->foreignId('autor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('tipo', 10);
            $table->string('categoria', 30)->nullable();
            $table->string('gravedad', 10)->nullable();
            $table->date('fecha');
            $table->text('descripcion');
            $table->softDeletes();
            $table->timestamps();

            $table->index(['curso_id', 'fecha']);
            $table->index(['estudiante_id', 'tipo']);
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
        Schema::dropIfExists('anotaciones');

        $ids = DB::table('permissions')->where('guard_name', 'web')->whereIn('name', self::PERMISOS)->pluck('id');
        DB::table('model_has_permissions')->whereIn('permission_id', $ids)->delete();
        DB::table('role_has_permissions')->whereIn('permission_id', $ids)->delete();
        DB::table('permissions')->whereIn('id', $ids)->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};

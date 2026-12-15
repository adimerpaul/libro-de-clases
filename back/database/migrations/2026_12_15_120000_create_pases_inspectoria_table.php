<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/**
 * Inspectoría digital: pases de ingreso (fuera de horario) y de salida (retiro durante la jornada)
 * autorizados por Inspectoría; quedan en el libro de clases del curso. Permisos
 * "inspectoria.ver|crear|editar|eliminar" y rol nuevo "Inspectoría".
 */
return new class extends Migration
{
    private const PERMISOS = ['inspectoria.ver', 'inspectoria.crear', 'inspectoria.editar', 'inspectoria.eliminar'];

    private const ROL = 'Inspectoría';

    /** Rol => permisos que recibe */
    private const ROLES = [
        'Administrador' => self::PERMISOS,
        self::ROL => [...self::PERMISOS, 'libros.ver', 'rfid.ver', 'asistencia.ver'],
        'Dirección' => ['inspectoria.ver'],
        'UTP' => ['inspectoria.ver'],
        'Convivencia' => ['inspectoria.ver'],
    ];

    public function up(): void
    {
        $conFk = DB::getDriverName() !== 'sqlite';

        Schema::create('pases_inspectoria', function (Blueprint $table) use ($conFk) {
            $table->id();
            $c = $table->foreignId('colegio_id')->nullable();
            $conFk ? $c->constrained('colegios') : $table->index('colegio_id');
            $table->foreignId('estudiante_id')->constrained('estudiantes')->cascadeOnDelete();
            $table->foreignId('curso_id')->constrained('cursos')->cascadeOnDelete();
            $table->string('tipo', 10);
            $table->string('motivo', 30);
            $table->date('fecha');
            $table->string('hora', 5);
            $table->boolean('justificado')->default(false);
            // Salida: quién retira al estudiante y, si vuelve en la jornada, a qué hora
            $table->string('retira_relacion', 20)->nullable();
            $table->string('retira_nombre', 150)->nullable();
            $table->string('retira_documento', 30)->nullable();
            $table->string('hora_regreso', 5)->nullable();
            $table->text('observacion')->nullable();
            $table->foreignId('autorizado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('anulado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('anulado_en')->nullable();
            $table->string('motivo_anulacion', 300)->nullable();
            $table->softDeletes();
            $table->timestamps();

            $table->index(['curso_id', 'fecha']);
            $table->index(['estudiante_id', 'fecha']);
        });

        $now = now();
        foreach (self::PERMISOS as $permiso) {
            DB::table('permissions')->insertOrIgnore(['name' => $permiso, 'guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now]);
        }
        DB::table('roles')->insertOrIgnore(['name' => self::ROL, 'guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now]);
        $ids = DB::table('permissions')->where('guard_name', 'web')->pluck('id', 'name');
        foreach (self::ROLES as $rol => $permisos) {
            $rolId = DB::table('roles')->where(['name' => $rol, 'guard_name' => 'web'])->value('id');
            foreach ($rolId ? $permisos : [] as $p) {
                if (isset($ids[$p])) {
                    DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $ids[$p], 'role_id' => $rolId]);
                }
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('pases_inspectoria');

        $rolId = DB::table('roles')->where(['name' => self::ROL, 'guard_name' => 'web'])->value('id');
        DB::table('model_has_roles')->where('role_id', $rolId)->delete();
        DB::table('role_has_permissions')->where('role_id', $rolId)->delete();
        DB::table('roles')->where('id', $rolId)->delete();

        $ids = DB::table('permissions')->where('guard_name', 'web')->whereIn('name', self::PERMISOS)->pluck('id');
        DB::table('model_has_permissions')->whereIn('permission_id', $ids)->delete();
        DB::table('role_has_permissions')->whereIn('permission_id', $ids)->delete();
        DB::table('permissions')->whereIn('id', $ids)->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};

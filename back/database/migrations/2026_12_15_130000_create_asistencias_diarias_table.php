<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/**
 * Asistencia tomada por una persona (pasar lista en /asistencia): un estado por estudiante y día,
 * que prevalece sobre la marca del lector. Permiso "asistencia.tomar": en cualquier curso
 * (el docente la toma en los suyos con clases.dictar).
 */
return new class extends Migration
{
    private const PERMISO = 'asistencia.tomar';

    private const ROLES = ['Administrador', 'UTP', 'Inspectoría'];

    public function up(): void
    {
        $conFk = DB::getDriverName() !== 'sqlite';

        Schema::create('asistencias_diarias', function (Blueprint $table) use ($conFk) {
            $table->id();
            $c = $table->foreignId('colegio_id')->nullable();
            $conFk ? $c->constrained('colegios') : $table->index('colegio_id');
            $table->foreignId('curso_id')->constrained('cursos')->cascadeOnDelete();
            $table->foreignId('estudiante_id')->constrained('estudiantes')->cascadeOnDelete();
            $table->date('fecha');
            $table->char('estado', 1); // P presente · T atraso · A ausente
            $table->foreignId('registrado_por_id')->nullable()->constrained('users')->nullOnDelete();
            $table->softDeletes();
            $table->timestamps();

            $table->index(['curso_id', 'fecha']);
            $table->index(['estudiante_id', 'fecha']);
        });

        $now = now();
        DB::table('permissions')->insertOrIgnore(['name' => self::PERMISO, 'guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now]);
        $id = DB::table('permissions')->where(['name' => self::PERMISO, 'guard_name' => 'web'])->value('id');
        foreach (DB::table('roles')->where('guard_name', 'web')->whereIn('name', self::ROLES)->pluck('id') as $rolId) {
            DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $id, 'role_id' => $rolId]);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('asistencias_diarias');

        $id = DB::table('permissions')->where(['name' => self::PERMISO, 'guard_name' => 'web'])->value('id');
        DB::table('model_has_permissions')->where('permission_id', $id)->delete();
        DB::table('role_has_permissions')->where('permission_id', $id)->delete();
        DB::table('permissions')->where('id', $id)->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/**
 * Multi-colegio: tabla colegios (establecimientos por RBD, carga inicial desde
 * database/data/colegios_demo.json) y colegio_id en todas las tablas del libro.
 * Los datos que ya existían quedan en el primer colegio; las asignaturas quedan
 * sin colegio (catálogo nacional común) y los usuarios con rol Administrador
 * quedan globales (eligen el colegio en la barra superior).
 */
return new class extends Migration
{
    /** Tablas con colegio_id. */
    public const TABLAS = [
        'users', 'cursos', 'asignaturas', 'asignaciones', 'estudiantes', 'matriculas',
        'planificaciones', 'instrumentos', 'instrumento_preguntas', 'calificaciones', 'recursos',
        'tarjetas_rfid', 'marcas_rfid', 'pie_casos', 'pie_documentos', 'pie_seguimientos',
        'pie_libro_hojas', 'vinculos_apoderado', 'libreta_entradas', 'ee_sesiones', 'ee_alertas',
        'ee_intervenciones', 'ee_diagnosticos', 'libro_respaldos',
    ];

    /** Sin colegio al migrar: son comunes a todos los colegios. */
    private const COMPARTIDAS = ['asignaturas'];

    private const PERMISOS = ['colegios.ver', 'colegios.crear', 'colegios.editar', 'colegios.eliminar'];

    public function up(): void
    {
        Schema::create('colegios', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('rbd')->index();
            $table->string('nombre', 200);
            $table->string('direccion', 200)->nullable();
            $table->string('comuna', 100)->nullable();
            $table->string('region', 100)->nullable();
            $table->string('dependencia', 100)->nullable();
            $table->string('sostenedor', 200)->nullable();
            $table->json('niveles')->nullable();
            $table->string('ficha_mineduc', 300)->nullable();
            $table->string('referencia_visual', 300)->nullable();
            $table->unsignedInteger('matricula_referencial')->nullable();
            $table->string('logo_archivo', 200)->nullable();
            $table->string('logo_tipo', 30)->nullable();
            $table->boolean('es_demo')->default(false);
            $table->boolean('activo')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        $now = now();
        $filas = json_decode(file_get_contents(database_path('data/colegios_demo.json')), true);
        DB::table('colegios')->insert(array_map(fn ($c) => [
            ...$c,
            'niveles' => json_encode($c['niveles'], JSON_UNESCAPED_UNICODE),
            'created_at' => $now,
            'updated_at' => $now,
        ], $filas));
        $principal = DB::table('colegios')->orderBy('id')->value('id');

        $conFk = DB::getDriverName() !== 'sqlite';
        foreach (self::TABLAS as $tabla) {
            Schema::table($tabla, function (Blueprint $t) use ($conFk) {
                $columna = $t->foreignId('colegio_id')->nullable()->after('id');
                $conFk ? $columna->constrained('colegios') : $t->index('colegio_id');
            });

            if (! in_array($tabla, self::COMPARTIDAS, true)) {
                DB::table($tabla)->whereNull('colegio_id')->update(['colegio_id' => $principal]);
            }
        }

        // Administradores: globales (sin colegio fijo)
        $admin = DB::table('roles')->where(['name' => 'Administrador', 'guard_name' => 'web'])->value('id');
        if ($admin) {
            $ids = DB::table('model_has_roles')->where('role_id', $admin)->where('model_type', 'App\\Models\\User')->pluck('model_id');
            DB::table('users')->whereIn('id', $ids)->update(['colegio_id' => null]);
        }

        // Permisos del módulo Colegios para el rol Administrador
        foreach (self::PERMISOS as $permiso) {
            DB::table('permissions')->insertOrIgnore(['name' => $permiso, 'guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now]);
        }
        if ($admin) {
            foreach (DB::table('permissions')->where('guard_name', 'web')->whereIn('name', self::PERMISOS)->pluck('id') as $id) {
                DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $id, 'role_id' => $admin]);
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $conFk = DB::getDriverName() !== 'sqlite';
        foreach (self::TABLAS as $tabla) {
            Schema::table($tabla, function (Blueprint $t) use ($conFk) {
                $conFk ? $t->dropConstrainedForeignId('colegio_id') : $t->dropIndex(['colegio_id']);
                if (! $conFk) {
                    $t->dropColumn('colegio_id');
                }
            });
        }

        $ids = DB::table('permissions')->where('guard_name', 'web')->whereIn('name', self::PERMISOS)->pluck('id');
        DB::table('model_has_permissions')->whereIn('permission_id', $ids)->delete();
        DB::table('role_has_permissions')->whereIn('permission_id', $ids)->delete();
        DB::table('permissions')->whereIn('id', $ids)->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Schema::dropIfExists('colegios');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Tarjeta RFID ficticia ("RFID-000123" = id) para los estudiantes creados después de
 * tarjetas_rfid_ficticias (p. ej. los de los otros colegios demo), que no podían marcar
 * en /rfid y por eso no tenían asistencia en el libro. Desde ahora la crea Estudiante::created.
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();
        $filas = DB::table('estudiantes')->whereNull('deleted_at')
            ->whereNotIn('id', DB::table('tarjetas_rfid')->whereNull('deleted_at')->select('estudiante_id'))
            ->orderBy('id')->get(['id', 'colegio_id'])
            ->map(fn ($e) => [
                'colegio_id' => $e->colegio_id,
                'estudiante_id' => $e->id,
                'codigo' => sprintf('RFID-%06d', $e->id),
                'activa' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

        foreach ($filas->chunk(500) as $chunk) {
            DB::table('tarjetas_rfid')->insert($chunk->all());
        }
    }

    public function down(): void
    {
        // Las tarjetas creadas aquí no se distinguen de las de la migración anterior: no se borran.
    }
};

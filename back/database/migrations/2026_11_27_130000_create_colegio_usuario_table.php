<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Colegios adicionales de un usuario (además de users.colegio_id, su colegio principal):
 * un docente que trabaja en dos colegios, o un usuario global que también dicta clases
 * en uno, aparece y se puede asignar en cada uno de ellos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('colegio_usuario', function (Blueprint $table) {
            $table->id();
            $table->foreignId('colegio_id')->constrained('colegios')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['colegio_id', 'user_id']);
            $table->index('user_id');
        });

        // El administrador demo (global, dicta clases) queda además en el colegio principal
        $principal = DB::table('colegios')->orderBy('id')->value('id');
        $admin = DB::table('users')->where('email', 'admin@demo.cl')->whereNull('colegio_id')->value('id');
        if ($principal && $admin) {
            DB::table('colegio_usuario')->insert(['colegio_id' => $principal, 'user_id' => $admin, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('colegio_usuario');
    }
};

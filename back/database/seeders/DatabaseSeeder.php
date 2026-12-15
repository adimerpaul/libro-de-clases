<?php

namespace Database\Seeders;

use App\Models\User;
use App\Support\ColegioActual;
use App\Support\Permisos;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Los roles base (Docente, UTP, Dirección, Administrador) los crea la migración crear_roles_base
        Permisos::sincronizar();

        // Usuarios DEMO (datos ficticios, clave demo123) con el rol de su cargo
        $demo = [
            ['Marcela Soto Muñoz', 'docente@demo.cl', ['Docente']],
            ['Carolina Méndez', 'utp@demo.cl', ['UTP']],
            ['Alejandro Rivas', 'direccion@demo.cl', ['Dirección']],
            ['Valentina Torres', 'pie@demo.cl', ['Educadora diferencial']],
            ['Daniela Paredes', 'inspectoria@demo.cl', ['Inspectoría']],
            ['Paula Contreras', 'sostenedor@demo.cl', []],
            ['Administrador del Sistema', 'admin@demo.cl', ['Administrador']],
        ];

        // Todos en el colegio principal salvo el administrador, que es global (elige el colegio en la barra superior)
        foreach ($demo as [$name, $email, $roles]) {
            User::create([
                'name' => $name,
                'email' => $email,
                'password' => 'demo123',
                'colegio_id' => $email === 'admin@demo.cl' ? null : ColegioActual::principalId(),
            ])->syncRoles($roles);
        }

        $this->call([DatosAcademicosSeeder::class, TrabajoDocenteSeeder::class, EstudiantesSeeder::class, BibliotecaSeeder::class, TarjetasRfidSeeder::class, AsistenciaDemoSeeder::class, PieSeeder::class, FamiliaSeeder::class, LibretaSeeder::class, EmocionalSeeder::class, MultigradoSeeder::class, AnotacionesSeeder::class, InspectoriaSeeder::class, AulaVirtualSeeder::class,
            // Al final: tres colegios más con datos ficticios (los anteriores pueblan el colegio principal)
            ColegiosDemoSeeder::class, PlanificacionesDemoSeeder::class]);

    }
}

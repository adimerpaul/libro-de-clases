<?php

namespace Database\Seeders;

use App\Models\Asignacion;
use App\Models\Asignatura;
use App\Models\Colegio;
use App\Models\Curso;
use App\Models\Estudiante;
use App\Models\Matricula;
use App\Models\User;
use App\Support\Niveles;
use App\Support\Run;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Datos 100 % FICTICIOS para tres colegios más (el colegio principal ya tiene los
 * del resto de los seeders): equipo directivo, docentes, cursos del año según los
 * niveles del colegio, asignación docente y estudiantes matriculados.
 * Determinístico e idempotente: omite el colegio que ya tiene cursos con estudiantes.
 * Cuentas: <usuario>@<rbd>.demo.cl, clave demo123.
 */
class ColegiosDemoSeeder extends Seeder
{
    /** RBD => [cursos [nivel, letra, plan, asignatura TP], docentes [nombre, usuario, especialidades]] */
    private const COLEGIOS = [
        // Liceo Bicentenario Luis González Vásquez (Nueva Imperial): Básica, Media HC y TP
        6585 => [
            'cursos' => [
                ['1° Básico', 'A', 'basica16'], ['2° Básico', 'A', 'basica16'], ['3° Básico', 'A', 'basica16'],
                ['4° Básico', 'A', 'basica16'], ['5° Básico', 'A', 'basica16'], ['6° Básico', 'A', 'basica16'],
                ['7° Básico', 'A', 'basica'], ['8° Básico', 'A', 'basica'],
                ['1° Medio', 'A', 'media'], ['1° Medio', 'B', 'media'], ['2° Medio', 'A', 'media'],
                ['3° Medio', 'A', 'diferenciada'], ['4° Medio', 'A', 'diferenciada'],
                ['3° Medio TP', 'A', 'tp', 'TPADM'], ['4° Medio TP', 'A', 'tp', 'TPADM'],
            ],
            'docentes' => [
                ['Paula Huenchullán Ríos', 'phuenchullan', ['LEN', 'FIL']],
                ['Mauricio Catrileo Sáez', 'mcatrileo', ['MAT']],
                ['Gloria Painemal Vera', 'gpainemal', ['HIS', 'ECI']],
                ['Héctor Llancafil Ortiz', 'hllancafil', ['CIE', 'CCI']],
                ['Daniela Quintana Mora', 'dquintana', ['ING']],
                ['Cristián Neira Jara', 'cneira', ['EFI']],
                ['Lorena Cayupán Bustos', 'lcayupan', ['ART', 'MUS']],
                ['Esteban Marileo Parra', 'emarileo', ['TEC', 'TPADM']],
            ],
        ],
        // Escuela Los Avellanos (Temuco): Parvularia y Básica
        5608 => [
            'cursos' => [
                ['Pre-kínder', 'A', 'parvularia'], ['Kínder', 'A', 'parvularia'],
                ['1° Básico', 'A', 'basica16'], ['2° Básico', 'A', 'basica16'], ['3° Básico', 'A', 'basica16'],
                ['4° Básico', 'A', 'basica16'], ['5° Básico', 'A', 'basica16'], ['6° Básico', 'A', 'basica16'],
                ['7° Básico', 'A', 'basica'], ['8° Básico', 'A', 'basica'],
            ],
            'docentes' => [
                ['Ximena Alarcón Pino', 'xalarcon', ['PCI', 'PDPS', 'PICE']],
                ['Roberto Ñancupil León', 'rnancupil', ['LEN']],
                ['Carla Sandoval Riquelme', 'csandoval', ['MAT', 'TEC']],
                ['Felipe Antilef Cerda', 'fantilef', ['HIS', 'CIE']],
                ['Marisol Toledo Fierro', 'mtoledo', ['ING']],
                ['Gonzalo Peña Valdés', 'gpena', ['EFI']],
                ['Natalia Curiqueo Lara', 'ncuriqueo', ['ART', 'MUS']],
            ],
        ],
        // Liceo Bicentenario Tecnológico Pedro Aguirre Cerda (Temuco): Media TP industrial
        5567 => [
            'cursos' => [
                ['1° Medio', 'A', 'media'], ['1° Medio', 'B', 'media'],
                ['2° Medio', 'A', 'media'], ['2° Medio', 'B', 'media'],
                ['3° Medio TP', 'A', 'tp', 'TPELE'], ['3° Medio TP', 'B', 'tp', 'TPMECI'],
                ['4° Medio TP', 'A', 'tp', 'TPELE'], ['4° Medio TP', 'B', 'tp', 'TPMECI'],
            ],
            'docentes' => [
                ['Sergio Quilaqueo Vidal', 'squilaqueo', ['LEN', 'FIL']],
                ['Alejandra Riffo Campos', 'ariffo', ['MAT']],
                ['Patricio Melillán Soto', 'pmelillan', ['HIS', 'ECI']],
                ['Verónica Inostroza Paz', 'vinostroza', ['CIE']],
                ['Manuel Carrasco Ulloa', 'mcarrasco', ['ING', 'ART']],
                ['Luis Ancamil Gatica', 'lancamil', ['EFI', 'TEC']],
                ['Óscar Millanao Reyes', 'omillanao', ['TPELE']],
                ['Juan Pablo Coñuecar Lagos', 'jconuecar', ['TPMECI']],
            ],
        ],
    ];

    /** Horas semanales por asignatura según el tramo (como DatosAcademicosSeeder). */
    private const PLANES = [
        'parvularia' => ['PCI' => 8, 'PDPS' => 8, 'PICE' => 6],
        'basica16' => ['LEN' => 8, 'MAT' => 6, 'HIS' => 3, 'CIE' => 3, 'ING' => 2, 'EFI' => 4, 'ART' => 2, 'MUS' => 2, 'TEC' => 1, 'ORI' => 1],
        'basica' => ['LEN' => 6, 'MAT' => 6, 'HIS' => 4, 'CIE' => 4, 'ING' => 3, 'EFI' => 2, 'ART' => 2, 'MUS' => 1, 'TEC' => 1, 'ORI' => 1],
        'media' => ['LEN' => 6, 'MAT' => 7, 'HIS' => 4, 'CIE' => 6, 'ING' => 4, 'EFI' => 2, 'ART' => 2, 'TEC' => 2, 'ORI' => 1],
        'diferenciada' => ['LEN' => 3, 'MAT' => 3, 'ING' => 2, 'FIL' => 2, 'ECI' => 2, 'CCI' => 2, 'EFI' => 2, 'ORI' => 1],
        'tp' => ['LEN' => 3, 'MAT' => 3, 'ING' => 2, 'FIL' => 2, 'ECI' => 2, 'ORI' => 1, 'TP' => 14],
    ];

    private const NOMBRES_F = ['Amanda', 'Rayén', 'Antonella', 'Millaray', 'Colomba', 'Isidora', 'Ayelén', 'Maite', 'Pascale', 'Belén', 'Josefina', 'Aylin', 'Monserrat', 'Daniela', 'Krishna'];

    private const NOMBRES_M = ['Bastián', 'Alonso', 'Ignacio', 'Lautaro', 'Damián', 'Facundo', 'Nahuel', 'Clemente', 'Benjamín', 'Emiliano', 'Fernando', 'Mateo', 'Ariel', 'Simón', 'Thiago'];

    private const APELLIDOS = ['Huenchumilla', 'Cárdenas', 'Painequeo', 'Navarrete', 'Lefimán', 'Salazar', 'Quidel', 'Ortega', 'Calfuqueo', 'Jara', 'Mella', 'Vergara', 'Antiñir', 'Cifuentes', 'Ñanco', 'Garrido', 'Millapán', 'Paredes', 'Curinao', 'Obreque', 'Saavedra', 'Lienlaf', 'Bravo', 'Manquel', 'Riquelme'];

    public function run(): void
    {
        $anio = (int) now()->year;
        $asignaturas = Asignatura::whereNull('colegio_id')->get()->keyBy('codigo');
        $n = 0; // correlativo para RUN y nombres, distinto entre colegios

        foreach (self::COLEGIOS as $rbd => $datos) {
            $colegio = Colegio::where('rbd', $rbd)->first();
            if (! $colegio) {
                continue;
            }
            $n = 50000 * array_search($rbd, array_keys(self::COLEGIOS), true);

            $yaTiene = Matricula::deTodosLosColegios()->where('colegio_id', $colegio->id)->exists();
            if ($yaTiene) {
                continue;
            }

            DB::transaction(function () use ($colegio, $datos, $asignaturas, $anio, &$n) {
                $this->poblar($colegio, $datos, $asignaturas, $anio, $n);
            });
        }
    }

    private function poblar(Colegio $colegio, array $datos, $asignaturas, int $anio, int &$n): void
    {
        $cuenta = function (string $nombre, string $usuario, string $rol, int $cuerpo) use ($colegio): User {
            $email = "{$usuario}@{$colegio->rbd}.demo.cl";
            $user = User::deTodosLosColegios()->firstOrCreate(['email' => $email], [
                'name' => $nombre,
                'password' => 'demo123',
                'colegio_id' => $colegio->id,
                'run' => $cuerpo.'-'.Run::digitoVerificador((string) $cuerpo),
            ]);

            return $user->hasRole($rol) ? $user : $user->assignRole($rol);
        };

        $base = 9000000 + $colegio->rbd * 100;
        $cuenta('Dirección '.$colegio->nombre, 'direccion', 'Dirección', $base + 1);
        $cuenta('UTP '.$colegio->nombre, 'utp', 'UTP', $base + 2);

        // Docentes y quién dicta cada asignatura
        $docentes = [];
        $porAsignatura = [];
        foreach ($datos['docentes'] as $i => [$nombre, $usuario, $especialidades]) {
            $docentes[$i] = $cuenta($nombre, $usuario, 'Docente', $base + 10 + $i);
            foreach ($especialidades as $codigo) {
                $porAsignatura[$codigo] ??= $docentes[$i];
            }
        }

        foreach ($datos['cursos'] as $c => $definicion) {
            [$nivel, $letra, $plan] = $definicion;
            $tp = $definicion[3] ?? null;
            $jefe = $docentes[$c % count($docentes)];

            $curso = Curso::deTodosLosColegios()->firstOrCreate(
                ['colegio_id' => $colegio->id, 'anio' => $anio, 'nivel' => $nivel, 'letra' => $letra],
                ['profesor_jefe_id' => $jefe->id],
            );
            $curso->update(['profesor_jefe_id' => $curso->profesor_jefe_id ?: $jefe->id]);

            foreach (self::PLANES[$plan] as $codigo => $horas) {
                $codigo = $codigo === 'TP' ? $tp : $codigo;
                $asignatura = $asignaturas[$codigo] ?? null;
                if (! $asignatura) {
                    continue;
                }
                // Orientación y Parvularia: el profesor(a) jefe
                $docente = $codigo === 'ORI' || $plan === 'parvularia' ? $jefe : ($porAsignatura[$codigo] ?? $jefe);

                Asignacion::deTodosLosColegios()->firstOrCreate(
                    ['curso_id' => $curso->id, 'asignatura_id' => $asignatura->id],
                    ['docente_id' => $docente->id, 'horas_semanales' => $horas],
                );
            }

            $this->matricular($curso, $colegio, 18 + ($c * 5) % 11, $anio, $n);
        }
    }

    /** Estudiantes ficticios con lista numerada en orden alfabético. */
    private function matricular(Curso $curso, Colegio $colegio, int $total, int $anio, int &$n): void
    {
        $edad = 4 + Niveles::orden($curso->nivel);
        $estudiantes = [];

        for ($i = 0; $i < $total; $i++, $n++) {
            $mujer = $n % 2 === 0;
            $nombres = $mujer ? self::NOMBRES_F[$n % 15] : self::NOMBRES_M[($n * 7) % 15];
            $segundo = $mujer ? self::NOMBRES_F[($n * 4 + 3) % 15] : self::NOMBRES_M[($n * 2 + 5) % 15];
            $paterno = self::APELLIDOS[($n * 11) % 25];
            $materno = self::APELLIDOS[($n * 17 + 5) % 25];
            $cuerpo = 26000000 + $n; // fuera del rango de EstudiantesSeeder (23–26 millones)

            $estudiantes[] = Estudiante::create([
                'colegio_id' => $colegio->id,
                'run' => $cuerpo.'-'.Run::digitoVerificador((string) $cuerpo),
                'nombres' => $nombres === $segundo ? $nombres : "{$nombres} {$segundo}",
                'apellido_paterno' => $paterno,
                'apellido_materno' => $materno,
                'fecha_nacimiento' => sprintf('%d-%02d-%02d', $anio - $edad - ($i % 3 === 0 ? 1 : 0), 1 + $n % 12, 1 + $n % 28),
                'sexo' => $mujer ? 'F' : 'M',
                'direccion' => 'Calle Ficticia '.(100 + $n % 900).', '.$colegio->comuna,
                'apoderado_nombre' => ($n % 3 ? 'Ana ' : 'Pedro ').$paterno,
                'apoderado_telefono' => '+56 9 '.(6000 + $n % 4000).' '.(1000 + $n * 3 % 9000),
                'apoderado_email' => "apoderado{$n}@{$colegio->rbd}.demo.cl",
                'pie' => $n % 13 === 0,
            ]);
        }

        usort($estudiantes, fn ($a, $b) => strcmp($a->nombre_completo, $b->nombre_completo));
        foreach ($estudiantes as $i => $estudiante) {
            Matricula::create([
                'estudiante_id' => $estudiante->id,
                'curso_id' => $curso->id,
                'numero_lista' => $i + 1,
                'fecha_matricula' => "{$anio}-03-01",
            ]);
        }
    }
}

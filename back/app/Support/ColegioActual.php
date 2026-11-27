<?php

namespace App\Support;

use App\Models\Colegio;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Colegio (establecimiento) con el que trabaja la sesión. Todo dato del libro
 * pertenece a un colegio (columna colegio_id) y los modelos con el trait
 * DelColegio se filtran por él.
 *
 * - Usuario con colegio_id: su colegio principal o, si también pertenece a otros
 *   (tabla colegio_usuario), el que eligió en la barra superior (ability "colegio:<id>").
 * - Usuario sin colegio (global, p. ej. el administrador del sistema): el colegio
 *   que eligió en la barra superior (ability "colegio:<id>" del token) o, si no
 *   eligió, null = ve todos los colegios.
 * - Sin sesión (consola, seeders, migraciones): null, sin filtro.
 */
class ColegioActual
{
    /** Prefijo de la ability del token que guarda el colegio elegido por un usuario global. */
    public const ABILITY = 'colegio:';

    private static bool $habilitado = false;

    /** ¿Ya existe la tabla colegios? (las migraciones anteriores crean datos sin colegio_id). */
    public static function habilitado(): bool
    {
        return self::$habilitado = self::$habilitado || Schema::hasTable('colegios');
    }

    public static function reiniciar(): void
    {
        self::$habilitado = false;
    }

    public static function usuario(): ?User
    {
        // hasUser() no resuelve el usuario: evita recursión mientras Sanctum lo busca
        $user = Auth::hasUser() ? Auth::user() : null;

        return $user instanceof User ? $user : null;
    }

    public static function id(): ?int
    {
        $user = self::usuario();
        if (! $user) {
            return null;
        }

        // La ability solo se fija con PUT /colegio, que valida que el colegio sea suyo
        return self::elegido($user) ?? ($user->colegio_id ? (int) $user->colegio_id : null);
    }

    /** Colegios del usuario: el principal más los adicionales (vacío = global sin colegios). */
    public static function colegiosDe(User $user): array
    {
        $adicionales = DB::table('colegio_usuario')->where('user_id', $user->id)->pluck('colegio_id')->map(fn ($id) => (int) $id)->all();

        return array_values(array_unique(array_filter([$user->colegio_id ? (int) $user->colegio_id : null, ...$adicionales])));
    }

    /** ¿Puede trabajar con ese colegio? (null = todos: solo un usuario global). */
    public static function puedeElegir(User $user, ?int $colegio): bool
    {
        if (self::esGlobal($user)) {
            return true;
        }

        return $colegio !== null && in_array($colegio, self::colegiosDe($user), true);
    }

    /** Condición "el usuario pertenece al colegio" (principal o adicional) sobre una consulta de users. */
    public static function usuariosDe($query, int $colegio, string $tabla = 'users')
    {
        return $query->where(fn ($q) => $q->where("{$tabla}.colegio_id", $colegio)
            ->orWhereIn("{$tabla}.id", fn ($s) => $s->select('user_id')->from('colegio_usuario')->where('colegio_id', $colegio)));
    }

    /** Regla: el usuario existe y pertenece al colegio (principal o adicional). */
    public static function existeUsuario(int $colegio): Exists
    {
        return Rule::exists('users', 'id')->withoutTrashed()->where(fn ($q) => self::usuariosDe($q, $colegio));
    }

    /** Colegio elegido en la sesión de un usuario global (ability del token). */
    public static function elegido(User $user): ?int
    {
        $token = $user->currentAccessToken();
        if (! $token instanceof PersonalAccessToken) {
            return null;
        }

        foreach ($token->abilities ?? [] as $ability) {
            if (str_starts_with($ability, self::ABILITY)) {
                return (int) substr($ability, strlen(self::ABILITY)) ?: null;
            }
        }

        return null;
    }

    /**
     * Colegio pedido explícitamente con ?colegio_id= por un usuario global (formularios que
     * trabajan con otro colegio que el de la sesión); 0 si no corresponde.
     */
    public static function pedido(Request $request): int
    {
        return self::esGlobal($request->user()) ? $request->integer('colegio_id') : 0;
    }

    public static function esGlobal(?User $user = null): bool
    {
        $user ??= self::usuario();

        return $user !== null && ! $user->colegio_id;
    }

    /** Colegio al que van los registros nuevos sin padre: el actual o, si no hay, el principal. */
    public static function paraCrear(): ?int
    {
        return self::id() ?? self::principalId();
    }

    /** Primer colegio registrado: recibe los datos creados sin colegio elegido (consola, seeders). */
    public static function principalId(): ?int
    {
        return Colegio::query()->orderBy('id')->value('id');
    }

    public static function modelo(): ?Colegio
    {
        $id = self::id();

        return $id ? Colegio::find($id) : null;
    }

    /**
     * Regla "exists" que además exige que el registro sea del colegio actual.
     * $compartido: también vale un registro sin colegio (catálogo común, p. ej. asignaturas Mineduc).
     */
    public static function existe(string $tabla, bool $compartido = false): Exists
    {
        $id = self::id();

        return Rule::exists($tabla, 'id')->withoutTrashed()->where(function ($q) use ($id, $compartido, $tabla) {
            if ($id === null) {
                return;
            }
            if ($tabla === 'users') {
                self::usuariosDe($q, $id);

                return;
            }
            $compartido
                ? $q->where(fn ($q) => $q->where('colegio_id', $id)->orWhereNull('colegio_id'))
                : $q->where('colegio_id', $id);
        });
    }

    /** Datos del establecimiento (libreta, libro): los del colegio o, en su defecto, config/establecimiento.php. */
    public static function establecimiento(?Colegio $colegio = null): array
    {
        $base = config('establecimiento');
        $colegio ??= self::modelo();
        if (! $colegio) {
            return $base;
        }

        return array_merge($base, array_filter([
            'nombre' => $colegio->nombre,
            'rbd' => (string) $colegio->rbd,
            'direccion' => trim($colegio->direccion.($colegio->comuna ? ", {$colegio->comuna}" : ''), ', '),
            'comuna' => $colegio->comuna,
            'region' => $colegio->region,
            'dependencia' => $colegio->dependencia,
            'sostenedor' => $colegio->sostenedor,
        ]));
    }
}

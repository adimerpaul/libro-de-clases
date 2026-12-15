<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Estudiante;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Cuenta del propio estudiante (rol Estudiante, aula virtual), una por ficha: estudiantes.user_id. */
class CuentaEstudianteController extends Controller
{
    public const ROL = 'Estudiante';

    public function store(Request $request, Estudiante $estudiante)
    {
        $datos = $request->validate([
            'email' => ['required', 'email', 'max:150', Rule::unique('users', 'email')->withoutTrashed()],
            'password' => ['required', 'string', 'min:6', 'max:100'],
        ], [], ['email' => 'correo', 'password' => 'clave']);

        $user = DB::transaction(function () use ($estudiante, $datos) {
            $ficha = Estudiante::lockForUpdate()->findOrFail($estudiante->id);
            abort_if($ficha->cuenta()->exists(), 422, 'El estudiante ya tiene una cuenta.');
            $user = User::create($datos + [
                'name' => trim("{$ficha->nombres} {$ficha->apellido_paterno} {$ficha->apellido_materno}"),
                'colegio_id' => $ficha->colegio_id,
            ])->assignRole(self::ROL);
            $ficha->forceFill(['user_id' => $user->id])->save();

            return $user;
        });

        return response()->json($user->only('id', 'name', 'email'), 201);
    }

    /** Quita el acceso; sus entregas se conservan (son de la ficha). Si la cuenta tiene otros roles, solo se desvincula. */
    public function destroy(Estudiante $estudiante)
    {
        DB::transaction(function () use ($estudiante) {
            $user = $estudiante->cuenta;
            $estudiante->forceFill(['user_id' => null])->save();
            if ($user && $user->getRoleNames()->all() === [self::ROL]) {
                $user->tokens()->delete();
                $user->delete();
            }
        });

        return response()->json(['message' => 'Cuenta del estudiante eliminada']);
    }
}

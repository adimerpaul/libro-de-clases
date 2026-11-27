<?php

namespace App\Support;

use App\Models\Colegio;
use Carbon\CarbonInterface;

/**
 * Régimen de evaluación del colegio (colegios.regimen_evaluacion): semestral o trimestral.
 * Define los períodos de la planilla de notas, el período que corresponde a una fecha
 * (calendario escolar chileno, marzo a diciembre) y los promedios del libro.
 */
class PeriodosEvaluacion
{
    public const SEMESTRAL = 'semestral';

    public const TRIMESTRAL = 'trimestral';

    /** régimen => [n => [nombre, corto, último mes del período]] */
    public const REGIMENES = [
        self::SEMESTRAL => [
            1 => ['1° Semestre', '1° Sem.', 7],
            2 => ['2° Semestre', '2° Sem.', 12],
        ],
        self::TRIMESTRAL => [
            1 => ['1° Trimestre', '1° Trim.', 5],
            2 => ['2° Trimestre', '2° Trim.', 8],
            3 => ['3° Trimestre', '3° Trim.', 12],
        ],
    ];

    public const NOMBRES = [self::SEMESTRAL => 'Semestral (2 semestres)', self::TRIMESTRAL => 'Trimestral (3 trimestres)'];

    public static function regimenDe(?Colegio $colegio): string
    {
        $r = $colegio?->regimen_evaluacion;

        return isset(self::REGIMENES[$r]) ? $r : self::SEMESTRAL;
    }

    /** [n => ['numero', 'nombre', 'corto', 'hasta' => último mes]] */
    public static function periodos(string $regimen): array
    {
        $lista = [];
        foreach (self::REGIMENES[$regimen] ?? self::REGIMENES[self::SEMESTRAL] as $n => [$nombre, $corto, $hasta]) {
            $lista[$n] = ['numero' => $n, 'nombre' => $nombre, 'corto' => $corto, 'hasta' => $hasta];
        }

        return $lista;
    }

    /** Período de una fecha (enero y febrero cuentan en el primero); sin fecha, el primero. */
    public static function periodoDe(?CarbonInterface $fecha, string $regimen): int
    {
        if (! $fecha) {
            return 1;
        }
        foreach (self::REGIMENES[$regimen] ?? self::REGIMENES[self::SEMESTRAL] as $n => [, , $hasta]) {
            if ($fecha->month <= $hasta) {
                return $n;
            }
        }

        return 1;
    }
}

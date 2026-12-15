<?php

namespace App\Support;

/**
 * Catálogo de la Inspectoría digital: motivos de los pases de ingreso y salida y relación de
 * quien retira. Lo usan la API, la página /inspectoria y la sección del libro.
 */
class Inspectoria
{
    public const INGRESO = 'ingreso';

    public const SALIDA = 'salida';

    public const TIPOS = [
        self::INGRESO => 'Ingreso',
        self::SALIDA => 'Salida',
    ];

    /** Motivos por tipo: clave => etiqueta ("otro" exige observación) */
    public const MOTIVOS = [
        self::INGRESO => [
            'atraso' => 'Atraso',
            'control_medico' => 'Viene de control médico',
            'transporte' => 'Problema de transporte o clima',
            'tramite' => 'Trámite personal o familiar',
            'otro' => 'Otro motivo',
        ],
        self::SALIDA => [
            'control_medico' => 'Control médico',
            'enfermedad' => 'Enfermedad o malestar',
            'accidente' => 'Accidente escolar',
            'tramite' => 'Trámite personal o familiar',
            'emergencia_familiar' => 'Emergencia familiar',
            'actividad' => 'Actividad externa autorizada',
            'otro' => 'Otro motivo',
        ],
    ];

    /** Con SOLO no hay persona que retire: la autorización del apoderado va en la observación. */
    public const SOLO = 'solo';

    public const RELACIONES = [
        'madre' => 'Madre',
        'padre' => 'Padre',
        'tutor' => 'Tutor(a) legal',
        'familiar' => 'Otro familiar autorizado',
        'autorizado' => 'Persona autorizada',
        'funcionario' => 'Funcionario(a) del colegio',
        self::SOLO => 'Se retira solo(a), autorizado por su apoderado',
    ];

    public static function motivo(string $tipo, ?string $motivo): ?string
    {
        return self::MOTIVOS[$tipo][$motivo] ?? $motivo;
    }

    public static function catalogos(): array
    {
        $opciones = fn (array $lista) => array_map(fn ($v, $l) => ['value' => $v, 'label' => $l], array_keys($lista), $lista);

        return [
            'tipos' => $opciones(self::TIPOS),
            'motivos' => array_map($opciones, self::MOTIVOS),
            'relaciones' => $opciones(self::RELACIONES),
        ];
    }
}

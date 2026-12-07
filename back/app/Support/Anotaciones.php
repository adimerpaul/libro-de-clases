<?php

namespace App\Support;

/**
 * Catálogo de las anotaciones de la hoja de vida del libro de clases (observaciones del
 * estudiante): positivas (reconocimientos) y negativas (faltas al reglamento interno, RIE,
 * con su gravedad). Lo usan la API, la página /anotaciones y la sección del libro.
 */
class Anotaciones
{
    public const TIPOS = [
        'positiva' => 'Positiva',
        'negativa' => 'Negativa',
    ];

    /** Categorías por tipo: clave => etiqueta */
    public const CATEGORIAS = [
        'positiva' => [
            'responsabilidad' => 'Responsabilidad y cumplimiento',
            'participacion' => 'Participación en clases',
            'companerismo' => 'Compañerismo y solidaridad',
            'esfuerzo' => 'Esfuerzo y superación',
            'liderazgo' => 'Liderazgo',
            'respeto' => 'Respeto y buen trato',
            'logro' => 'Logro académico',
            'representacion' => 'Representación del establecimiento',
            'otra_positiva' => 'Otra',
        ],
        'negativa' => [
            'incumplimiento' => 'Incumplimiento de tareas o materiales',
            'conducta' => 'Conducta inadecuada en clases',
            'puntualidad' => 'Atraso o inasistencia injustificada',
            'presentacion' => 'Presentación personal / uniforme',
            'celular' => 'Uso indebido de celular u otro dispositivo',
            'falta_respeto' => 'Falta de respeto',
            'agresion' => 'Agresión física o verbal',
            'dano' => 'Daño a la propiedad',
            'otra_negativa' => 'Otra',
        ],
    ];

    /** Gravedad de la falta según el Reglamento Interno (solo anotaciones negativas). */
    public const GRAVEDADES = [
        'leve' => 'Leve',
        'grave' => 'Grave',
        'gravisima' => 'Gravísima',
    ];

    public static function categoria(string $tipo, ?string $categoria): ?string
    {
        return $categoria ? (self::CATEGORIAS[$tipo][$categoria] ?? $categoria) : null;
    }

    public static function catalogos(): array
    {
        $lista = fn (array $a) => collect($a)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values()->all();

        return [
            'tipos' => $lista(self::TIPOS),
            'categorias' => array_map($lista, self::CATEGORIAS),
            'gravedades' => $lista(self::GRAVEDADES),
        ];
    }
}

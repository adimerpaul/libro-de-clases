<?php

namespace App\Support;

use App\Models\MarcaRfid;
use App\Models\Matricula;

/**
 * Resumen de un estudiante para la familia (portal y libreta): notas del año y
 * asistencia del mes según RFID (propuesta, no la asistencia oficial).
 */
class ResumenEstudiante
{
    /**
     * Notas del año por asignatura (planilla del libro: notas digitadas + instrumentos), con el
     * promedio anual de cada una; el promedio general es el de los promedios por asignatura.
     */
    public static function notas(int $estudianteId, int $anio): array
    {
        $matricula = Matricula::where('estudiante_id', $estudianteId)
            ->whereHas('curso', fn ($q) => $q->where('anio', $anio))
            ->orderByRaw("estado = 'activa' desc")->first();

        $asignaturas = ($matricula ? PlanillaNotas::delCurso($matricula->curso_id) : collect())
            ->map(function (PlanillaNotas $p) use ($estudianteId) {
                $notas = $p->notasDe($estudianteId);
                $asignatura = $p->asignacion->asignatura;

                return [
                    'asignatura' => $asignatura->nombre,
                    'color' => $asignatura->color,
                    'docente' => $p->asignacion->docente?->name,
                    'promedio' => $p->promedios($estudianteId)['final'],
                    'notas' => $p->columnas()->filter(fn ($c) => isset($notas[$c['clave']]))
                        ->map(fn ($c) => [
                            'id' => $c['clave'],
                            'instrumento' => $c['nombre'],
                            'tipo' => $c['tipo_instrumento'] ?? 'nota',
                            'fecha' => $c['fecha'],
                            'periodo' => $p->periodos()[$c['periodo']]['nombre'],
                            'oa' => $c['oa'],
                            'nota' => $notas[$c['clave']],
                            'observacion' => null,
                        ])->values(),
                ];
            })
            ->filter(fn ($a) => count($a['notas']))
            ->sortBy('asignatura')->values();

        return [
            'promedio' => EscalaNotas::promedio($asignaturas->pluck('promedio')),
            'total' => $asignaturas->sum(fn ($a) => count($a['notas'])),
            'bajo_4' => $asignaturas->sum(fn ($a) => collect($a['notas'])->where('nota', '<', EscalaNotas::NOTA_APROBACION)->count()),
            'asignaturas' => $asignaturas,
        ];
    }

    /**
     * Asistencia del mes según las marcas RFID (propuesta del motor, no la asistencia oficial):
     * días hábiles hasta hoy con entrada, atrasos y la última marca.
     */
    public static function asistencia(int $estudianteId): array
    {
        $desde = today()->startOfMonth();
        $marcas = MarcaRfid::where('estudiante_id', $estudianteId)->whereBetween('marcado_en', [$desde, now()])
            ->orderBy('marcado_en')->orderBy('id')->get();

        $entradas = $marcas->where('tipo', 'entrada')->groupBy(fn ($m) => $m->marcado_en->toDateString())->map->first();
        // Días con clases = días en que los lectores registraron a alguien (excluye feriados y vacaciones)
        $habiles = MarcaRfid::whereBetween('marcado_en', [$desde, now()])->whereNotNull('estudiante_id')
            ->selectRaw('DATE(marcado_en) as dia')->distinct()->get()->count();
        $atrasos = $entradas->filter(fn ($m) => AsistenciaRfid::propuesta($m->marcado_en) === 'atrasado');
        $hoy = $marcas->filter(fn ($m) => $m->marcado_en->isToday());
        $entradaHoy = $hoy->firstWhere('tipo', 'entrada');

        return [
            'desde' => $desde->toDateString(),
            'dias_habiles' => $habiles,
            'dias_con_entrada' => $entradas->count(),
            'porcentaje' => $habiles ? (int) round(100 * min($entradas->count(), $habiles) / $habiles) : null,
            'atrasos' => $atrasos->count(),
            'limite' => AsistenciaRfid::limite(today())->format('H:i'),
            'hoy' => [
                'entrada' => $entradaHoy?->marcado_en->format('H:i'),
                'propuesta' => $entradaHoy ? AsistenciaRfid::propuesta($entradaHoy->marcado_en) : null,
                'dentro' => $hoy->last()?->tipo === 'entrada',
            ],
            'ultimas' => $marcas->reverse()->take(8)->map(fn (MarcaRfid $m) => [
                'marcado_en' => $m->marcado_en->format('Y-m-d H:i'),
                'tipo' => $m->tipo,
                'lector' => $m->lector,
                'propuesta' => $m->tipo === 'entrada' ? AsistenciaRfid::propuesta($m->marcado_en) : null,
            ])->values(),
        ];
    }
}

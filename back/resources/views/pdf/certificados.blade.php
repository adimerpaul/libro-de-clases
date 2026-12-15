@php
    // Certificados por estudiante (LibroController::certificados): una hoja cada uno, firma de Dirección
    $run = function (?string $v) {
        if (! $v) return '—';
        [$cuerpo, $dv] = array_pad(explode('-', $v), 2, '');
        return number_format((int) $cuerpo, 0, ',', '.').($dv !== '' ? "-{$dv}" : '');
    };
    $nota = fn ($n) => $n === null ? '—' : number_format((float) $n, 1, ',', '');
    $meses = [1 => 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
    $fechaLarga = fn ($f) => $f->day.' de '.$meses[$f->month].' de '.$f->year;
    $fechaCorta = fn ($f) => $f ? \Illuminate\Support\Carbon::parse($f)->format('d-m-Y') : '—';
    $periodos = $planillas->first()?->periodos() ?? [];
@endphp
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<title>{{ $tituloCertificado }} · {{ $curso->nombre }} {{ $curso->anio }}</title>
<style>
    @page { margin: 50px 60px 60px }
    body { font-family: "DejaVu Sans", sans-serif; font-size: 11px; color: #173f60; margin: 0 }
    footer { position: fixed; bottom: -36px; left: 0; right: 0; font-size: 8px; color: #6d8090; border-top: 1px solid #d4e0e8; padding-top: 4px }
    footer .der { float: right }
    .salto { page-break-before: always }
    .membrete { border-bottom: 3px solid #0f4f85; padding-bottom: 8px; margin-bottom: 40px }
    .membrete .nombre { font-size: 15px; font-weight: bold; color: #0b2440 }
    .membrete .datos { font-size: 9px; color: #3d6e96; margin-top: 2px }
    .membrete .der { float: right; text-align: right; font-size: 9px; color: #3d6e96 }
    h1 { font-family: "DejaVu Serif", serif; text-align: center; font-size: 20px; color: #0f4f85; text-transform: uppercase; letter-spacing: 1px; margin: 0 0 34px }
    .cuerpo { font-family: "DejaVu Serif", serif; font-size: 12.5px; line-height: 1.9; text-align: justify }
    .cuerpo b { color: #0b2440 }
    table { width: 100%; border-collapse: collapse }
    .tabla { margin: 18px 0 }
    .tabla th, .tabla td { border: 1px solid #aac2d5; padding: 5px 7px; font-size: 10px }
    .tabla th { background: #e7f1f9; color: #275f90; font-size: 8.5px; text-transform: uppercase }
    .tabla td.c { text-align: center }
    .tabla td.rojo { color: #bd1f2d; font-weight: bold }
    .tabla tr.total td { font-weight: bold; background: #f4f8fb }
    .nota { font-size: 8.5px; color: #6d8090; margin-top: 10px; line-height: 1.4 }
    .lugar { margin-top: 30px; font-family: "DejaVu Serif", serif; font-size: 12px; text-align: right }
    .firma { margin: 90px auto 0; width: 260px; text-align: center; font-size: 10px }
    .firma .linea { border-bottom: 1px solid #173f60; margin-bottom: 5px }
    .firma span { color: #6d8090; font-size: 8.5px; text-transform: uppercase; letter-spacing: 1px }
</style>
</head>
<body>

<footer>
    {{ $establecimiento['nombre'] }} · RBD {{ $establecimiento['rbd'] }} · {{ $tituloCertificado }} · {{ $curso->nombre }} {{ $curso->anio }}
    <span class="der">Emitido por Liber el {{ $fecha->format('d-m-Y H:i') }} · {{ $usuario }}</span>
</footer>

@foreach ($matriculas as $i => $m)
    @php
        $e = $m->estudiante;
        $nombre = trim("{$e?->nombres} {$e?->apellido_paterno} {$e?->apellido_materno}");
        $alumno = $e?->sexo === 'F' ? 'alumna' : ($e?->sexo === 'M' ? 'alumno' : 'alumno(a)');
        $activa = $m->estado === 'activa';
    @endphp
    <div class="{{ $i ? 'salto' : '' }}">
        <div class="membrete">
            <div class="der">Folio {{ $curso->anio }}-{{ $curso->id }}-{{ $m->id }}<br>{{ $fecha->format('d-m-Y') }}</div>
            <div class="nombre">{{ $establecimiento['nombre'] }}</div>
            <div class="datos">
                RBD {{ $establecimiento['rbd'] }}
                @if (! empty($establecimiento['direccion'])) · {{ $establecimiento['direccion'] }}@endif
                @if (! empty($establecimiento['telefono'])) · {{ $establecimiento['telefono'] }}@endif
            </div>
        </div>

        <h1>{{ $tituloCertificado }}</h1>

        <div class="cuerpo">
            @if ($tipo === 'alumno_regular')
                El(la) Director(a) de <b>{{ $establecimiento['nombre'] }}</b>, RBD {{ $establecimiento['rbd'] }}, certifica que
                <b>{{ $nombre }}</b>, RUN <b>{{ $run($e?->run) }}</b>,
                @if ($activa)
                    es {{ $alumno }} regular de <b>{{ $curso->nombre }}</b> ({{ $curso->nivel }}) durante el año escolar <b>{{ $curso->anio }}</b>,
                    con número de lista {{ $m->numero_lista }}@if ($m->fecha_matricula) y matrícula desde el {{ $fechaCorta($m->fecha_matricula) }}@endif.
                @else
                    fue {{ $alumno }} regular de <b>{{ $curso->nombre }}</b> ({{ $curso->nivel }}) en el año escolar <b>{{ $curso->anio }}</b>
                    @if ($m->fecha_matricula) desde el {{ $fechaCorta($m->fecha_matricula) }}@endif
                    hasta el {{ $fechaCorta($m->fecha_retiro) }}, fecha de su {{ $m->estado === 'trasladada' ? 'traslado' : 'retiro' }}.
                @endif
                <br><br>
                Se extiende el presente certificado a solicitud del(la) interesado(a), para los fines que estime conveniente.

            @elseif ($tipo === 'asistencia')
                @php $a = $asistencia[$m->estudiante_id] ?? null @endphp
                El(la) Director(a) de <b>{{ $establecimiento['nombre'] }}</b>, RBD {{ $establecimiento['rbd'] }}, certifica que
                <b>{{ $nombre }}</b>, RUN <b>{{ $run($e?->run) }}</b>, {{ $activa ? 'es' : 'fue' }} {{ $alumno }} de
                <b>{{ $curso->nombre }}</b> en el año escolar <b>{{ $curso->anio }}</b> y registra al {{ $fechaLarga($fecha) }}
                @if ($a && $a['lectivos'])
                    una asistencia de <b>{{ str_replace('.', ',', (string) $a['porcentaje']) }} %</b>
                    ({{ $a['dias'] }} de {{ $a['lectivos'] }} días lectivos) y {{ $a['atrasos'] }} atraso(s).
                @else
                    sin días lectivos con registro de asistencia.
                @endif
                <br><br>
                Se extiende el presente certificado a solicitud del(la) interesado(a), para los fines que estime conveniente.
            @elseif ($tipo === 'inspectoria')
                @php
                    $propios = $pases->get($m->estudiante_id, collect());
                    $nIngresos = $propios->where('tipo', 'ingreso')->count();
                    $nSalidas = $propios->where('tipo', 'salida')->count();
                @endphp
                El(la) Director(a) de <b>{{ $establecimiento['nombre'] }}</b>, RBD {{ $establecimiento['rbd'] }}, certifica que
                <b>{{ $nombre }}</b>, RUN <b>{{ $run($e?->run) }}</b>, {{ $activa ? 'alumno(a) regular' : 'quien fue alumno(a)' }} de
                <b>{{ $curso->nombre }}</b> en el año escolar <b>{{ $curso->anio }}</b>, registra en Inspectoría al {{ $fechaLarga($fecha) }}
                <b>{{ $nIngresos }}</b> ingreso(s) fuera de horario y <b>{{ $nSalidas }}</b> salida(s) durante la jornada, debidamente autorizados.
            @else
                El(la) Director(a) de <b>{{ $establecimiento['nombre'] }}</b>, RBD {{ $establecimiento['rbd'] }}, certifica que
                <b>{{ $nombre }}</b>, RUN <b>{{ $run($e?->run) }}</b>, {{ $activa ? 'alumno(a) regular' : 'quien fue alumno(a)' }} de
                <b>{{ $curso->nombre }}</b> en el año escolar <b>{{ $curso->anio }}</b>, registra al {{ $fechaLarga($fecha) }} las
                siguientes calificaciones (escala de 1,0 a 7,0):
            @endif
        </div>

        @if ($tipo === 'notas')
            @php $finales = collect() @endphp
            <table class="tabla">
                <thead><tr>
                    <th style="text-align: left">Asignatura</th>
                    @foreach ($periodos as $per)<th>{{ $per['corto'] }}</th>@endforeach
                    <th>Promedio anual</th>
                </tr></thead>
                <tbody>
                @forelse ($planillas as $p)
                    @php $pr = $p->promedios($m->estudiante_id); $finales->push($pr['final']) @endphp
                    <tr>
                        <td>{{ $p->asignacion->asignatura?->nombre }}</td>
                        @foreach ($pr['periodos'] as $n)<td class="c {{ $n !== null && $n < \App\Support\EscalaNotas::NOTA_APROBACION ? 'rojo' : '' }}">{{ $nota($n) }}</td>@endforeach
                        <td class="c {{ $pr['final'] !== null && $pr['final'] < \App\Support\EscalaNotas::NOTA_APROBACION ? 'rojo' : '' }}"><b>{{ $nota($pr['final']) }}</b></td>
                    </tr>
                @empty
                    <tr><td colspan="{{ count($periodos) + 2 }}" class="c">El curso aún no registra calificaciones</td></tr>
                @endforelse
                @if ($planillas->isNotEmpty())
                    <tr class="total"><td>Promedio general</td><td colspan="{{ count($periodos) }}"></td><td class="c">{{ $nota(\App\Support\EscalaNotas::promedio($finales->filter(fn ($n) => $n !== null))) }}</td></tr>
                @endif
                </tbody>
            </table>
            <p class="nota">Promedio anual de cada asignatura = promedio de sus períodos; promedio general = promedio de los promedios anuales. Calificaciones parciales a la fecha de emisión: no constituyen el certificado anual de estudios.</p>
        @elseif ($tipo === 'inspectoria')
            @if ($propios->isNotEmpty())
                <table class="tabla">
                    <thead><tr><th>Fecha</th><th>Hora</th><th>Tipo</th><th style="text-align: left">Motivo</th><th>Regreso</th></tr></thead>
                    <tbody>
                    @foreach ($propios as $p)
                        <tr>
                            <td class="c">{{ $p->fecha->format('d-m-Y') }}</td>
                            <td class="c">{{ $p->hora }}</td>
                            <td class="c">{{ \App\Support\Inspectoria::TIPOS[$p->tipo] }}</td>
                            <td>{{ \App\Support\Inspectoria::motivo($p->tipo, $p->motivo) }}{{ $p->justificado ? ' (justificado)' : '' }}</td>
                            <td class="c">{{ $p->hora_regreso ?? '—' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            @endif
            <p class="nota">Según las autorizaciones vigentes del registro de Inspectoría a la fecha de emisión; no incluye las anuladas.</p>
        @elseif ($tipo === 'asistencia')
            <p class="nota">Asistencia según el registro del establecimiento (días hábiles con registro en el curso) a la fecha de emisión.</p>
        @endif

        <div class="lugar">{{ $establecimiento['comuna'] ?? '' }}{{ ! empty($establecimiento['comuna']) ? ', ' : '' }}{{ $fechaLarga($fecha) }}</div>

        <div class="firma">
            <div class="linea"></div>
            <b>{{ $director ?? '' }}</b><br>
            <span>Director(a) · Firma y timbre</span>
        </div>
    </div>
@endforeach

</body>
</html>

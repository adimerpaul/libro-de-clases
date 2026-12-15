@php
    use App\Support\AsistenciaMensual;
    $fecha = fn ($v) => $v ? \Illuminate\Support\Carbon::parse($v)->format('d/m/y') : '';
    $dias = $hoja['dias'];
    $r = $hoja['resumen'];
    // Al menos 30 filas por hoja, como el libro (las vacías quedan para completar a mano)
    $vacias = max(0, 30 - count($hoja['filas']));
    // (con curvas en vez de arcos: dompdf deforma los arcos del SVG)
    // Presente = isotipo de Liber (casilla con check), igual que front/src/components/LiberLogo.vue
    $marca = '<img class="marca" src="data:image/svg+xml;base64,'.base64_encode(
        '<svg xmlns="http://www.w3.org/2000/svg" width="64" height="64" viewBox="0 0 64 64">'
        .'<path d="M37 13 L18 13 C12.5 13 8 17.5 8 23 L8 46 C8 51.5 12.5 56 18 56 L40 56 C45.5 56 50 51.5 50 46 L50 33" fill="none" stroke="#0b2440" stroke-width="7" stroke-linecap="round"/>'
        .'<path d="M19 31 L30 42 L56 10" fill="none" stroke="#e4522b" stroke-width="8.5"/></svg>'
    ).'">';
@endphp
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<title>Asistencia mensual · {{ $hoja['curso']['nombre'] }} · {{ $hoja['mes_nombre'] }} {{ $hoja['curso']['anio'] }}</title>
<style>
    @page { margin: 22px 24px 34px }
    * { box-sizing: border-box }
    body { font-family: "DejaVu Sans", sans-serif; font-size: 7px; color: #173f60; margin: 0 }
    footer { position: fixed; bottom: -22px; left: 0; right: 0; font-size: 7px; color: #6d8090 }
    footer .der { float: right }
    .cab { border-bottom: 2px solid #1f6fb2; padding-bottom: 4px; margin-bottom: 6px }
    .cab h1 { font-family: "DejaVu Serif", serif; font-size: 14px; color: #155d96; margin: 0; text-align: center; letter-spacing: 1px }
    .cab .sub { text-align: center; font-size: 8px; color: #3d6e96; margin-top: 1px }
    .datos { width: 100%; margin-top: 4px; font-size: 8px }
    .datos td { padding: 0 }
    .datos b { color: #0b2440 }
    table.g { width: 100%; border-collapse: collapse; table-layout: fixed }
    .g th, .g td { border: 0.5px solid #8ea6ba; padding: 1px 1px; text-align: center; height: 11px; overflow: hidden; white-space: nowrap }
    .g th { background: #0f4f85; color: #fff; font-weight: bold; font-size: 6.5px }
    .g th.sub { background: #dcEAF6; color: #0b2440 }
    .g td.l { text-align: left; padding-left: 2px }
    .g .fin { background: #e6e9ec }
    .g .aus { color: #bd1f2d; font-weight: bold }
    .g .atr { background: #fff1d6; font-weight: bold }
    .g .tot { background: #eef4fa; font-weight: bold }
    .g tr.pie td { background: #eef4fa; font-weight: bold }
    .marca { width: 8px; height: 8px; vertical-align: middle }
    .g .ret { color: #8a8a8a }
    .nota { margin-top: 6px; font-size: 7px; color: #4b6476 }
    .firmas { width: 100%; margin-top: 26px }
    .firmas td { width: 33%; text-align: center; font-size: 7.5px }
    .firmas .linea { border-top: 0.6px solid #173f60; margin: 0 30px; padding-top: 2px }
</style>
</head>
<body>
<footer>
    {{ $establecimiento['nombre'] ?? '' }} · Asistencia mensual {{ $hoja['curso']['nombre'] }} · {{ $hoja['mes_nombre'] }} {{ $hoja['curso']['anio'] }}
    <span class="der">Generado el {{ $generado }} por {{ $usuario }}</span>
</footer>

<div class="cab">
    <h1>ASISTENCIA MENSUAL</h1>
    <div class="sub">(CONTROL DE SUBVENCIONES)</div>
    <table class="datos">
        <tr>
            <td>Establecimiento: <b>{{ $establecimiento['nombre'] ?? '—' }}</b>@if(! empty($establecimiento['rbd'])) · RBD <b>{{ $establecimiento['rbd'] }}</b>@endif</td>
            <td>Curso: <b>{{ $hoja['curso']['nombre'] }}</b></td>
            <td>Profesor(a) jefe: <b>{{ $hoja['curso']['profesor_jefe'] ?: '—' }}</b></td>
            <td style="text-align: right">Mes: <b>{{ mb_strtoupper($hoja['mes_nombre']) }}</b> de <b>{{ $hoja['curso']['anio'] }}</b></td>
        </tr>
    </table>
</div>

<table class="g">
    <colgroup>
        <col style="width: 16px"><col style="width: 34px"><col style="width: 34px">
        <col style="width: 108px"><col style="width: 86px"><col style="width: 16px"><col style="width: 52px"><col style="width: 34px">
        @foreach ($dias as $d)<col style="width: 15px">@endforeach
        <col style="width: 24px"><col style="width: 26px"><col style="width: 22px"><col style="width: 28px">
    </colgroup>
    <thead>
        <tr>
            <th rowspan="2">N°</th>
            <th rowspan="2">Ingreso</th>
            <th rowspan="2">Retiro</th>
            <th rowspan="2">Apellidos (paterno - materno)</th>
            <th rowspan="2">Nombres</th>
            <th rowspan="2">Sexo</th>
            <th rowspan="2">R.U.N.</th>
            <th rowspan="2">Fecha nac.</th>
            @foreach ($dias as $d)<th>{{ $d['dia'] }}</th>@endforeach
            <th colspan="4">TOTAL MENSUAL</th>
        </tr>
        <tr>
            @foreach ($dias as $d)<th class="sub">{{ $d['letra'] }}</th>@endforeach
            <th class="sub">Asist.</th><th class="sub">Inasist.</th><th class="sub">Días</th><th class="sub">%</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($hoja['filas'] as $f)
            <tr class="{{ $f['estado'] !== 'activa' ? 'ret' : '' }}">
                <td>{{ $f['orden'] }}</td>
                <td>{{ $fecha($f['ingreso']) }}</td>
                <td>{{ $fecha($f['retiro']) }}</td>
                <td class="l">{{ $f['apellidos'] }}</td>
                <td class="l">{{ $f['nombres'] }}</td>
                <td>{{ $f['sexo'] }}</td>
                <td>{{ AsistenciaMensual::run($f['run']) }}</td>
                <td>{{ $fecha($f['fecha_nacimiento']) }}</td>
                @foreach ($f['celdas'] as $i => $v)
                    <td class="{{ $v === 'A' ? 'aus' : ($v === 'T' ? 'atr' : ($dias[$i]['finde'] ? 'fin' : '')) }}">@if ($v === 'P'){!! $marca !!}@else{{ AsistenciaMensual::simbolo($v) }}@endif</td>
                @endforeach
                <td class="tot">{{ $f['asist'] }}</td>
                <td class="tot">{{ $f['inasist'] ?: '-' }}</td>
                <td class="tot">{{ $f['dias'] }}</td>
                <td class="tot">{{ $f['porcentaje'] === null ? '' : str_replace('.', ',', $f['porcentaje']) }}</td>
            </tr>
        @endforeach
        @for ($i = 0; $i < $vacias; $i++)
            <tr>
                <td>{{ count($hoja['filas']) + $i + 1 }}</td>
                @for ($c = 0; $c < 7; $c++)<td></td>@endfor
                @foreach ($dias as $d)<td class="{{ $d['finde'] ? 'fin' : '' }}"></td>@endforeach
                <td></td><td></td><td></td><td></td>
            </tr>
        @endfor
        @foreach (['asist' => 'ASIST.', 'inasist' => 'INASIST.', 'matric' => 'MATRÍC.'] as $clave => $titulo)
            <tr class="pie">
                <td colspan="8" class="l">{{ $titulo }}</td>
                @foreach ($hoja['totales_dia'] as $i => $t)
                    <td class="{{ $dias[$i]['finde'] ? 'fin' : '' }}">{{ $dias[$i]['lectivo'] ? $t[$clave] : '' }}</td>
                @endforeach
                <td>{{ $clave === 'asist' ? $r['asist'] : '' }}</td>
                <td>{{ $clave === 'inasist' ? $r['inasist'] : '' }}</td>
                <td>{{ $clave === 'matric' ? $r['matric'] : '' }}</td>
                <td>{{ $clave === 'asist' && $r['porcentaje'] !== null ? str_replace('.', ',', $r['porcentaje']) : '' }}</td>
            </tr>
        @endforeach
    </tbody>
</table>

<div class="nota">
    Días lectivos: <b>{{ $r['lectivos'] }}</b> · Asistencia del mes: <b>{{ $r['porcentaje'] === null ? '—' : str_replace('.', ',', $r['porcentaje']).' %' }}</b>
    · Asistencia media diaria: <b>{{ $r['promedio_diario'] === null ? '—' : str_replace('.', ',', $r['promedio_diario']) }}</b><br>
    Simbología: {!! $marca !!} presente · T presente con atraso · <span style="color:#bd1f2d; font-weight: bold">X</span> ausente · gris = sábado/domingo · en blanco = día sin clases o sin matrícula.
    Asistencia tomada por el curso; en los días sin lista, según las marcas de los lectores de acceso (primera entrada del día). La asistencia oficial la valida el establecimiento.
</div>

<table class="firmas">
    <tr>
        <td><div class="linea">Profesor(a) jefe</div></td>
        <td><div class="linea">Inspectoría General</div></td>
        <td><div class="linea">Dirección</div></td>
    </tr>
</table>
</body>
</html>

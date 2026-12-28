@php
    // Una hoja por persona (CertificadoController); el contenido lo arma App\Support\Certificados
    $negrita = fn (string $t) => preg_replace('/\*\*(.+?)\*\*/u', '<b>$1</b>', e($t));
@endphp
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<title>{{ $titulo }} · {{ $detalle }}</title>
<style>
    @page { margin: 50px 60px 60px }
    body { font-family: "DejaVu Sans", sans-serif; font-size: 11px; color: #173f60; margin: 0 }
    footer { position: fixed; bottom: -36px; left: 0; right: 0; font-size: 8px; color: #6d8090; border-top: 1px solid #d4e0e8; padding-top: 4px }
    footer td { padding: 0 }
    footer .der { text-align: right }
    .salto { page-break-before: always }
    .membrete { border-bottom: 3px solid #0f4f85; padding-bottom: 8px; margin-bottom: 40px }
    .membrete .nombre { font-size: 15px; font-weight: bold; color: #0b2440 }
    .membrete .datos { font-size: 9px; color: #3d6e96; margin-top: 2px }
    .membrete td { vertical-align: top; padding: 0 }
    .membrete .der { width: 130px; text-align: right; font-size: 9px; color: #3d6e96 }
    h1 { font-family: "DejaVu Serif", serif; text-align: center; font-size: 20px; color: #0f4f85; text-transform: uppercase; letter-spacing: 1px; margin: 0 0 34px }
    .cuerpo { font-family: "DejaVu Serif", serif; font-size: 12.5px; line-height: 1.9; text-align: justify }
    .cuerpo b { color: #0b2440 }
    table { width: 100%; border-collapse: collapse }
    .tabla { margin: 18px 0 }
    .tabla th, .tabla td { border: 1px solid #aac2d5; padding: 5px 7px; font-size: 10px }
    .tabla th { background: #e7f1f9; color: #275f90; font-size: 8.5px; text-transform: uppercase }
    .tabla th { text-align: left }
    .tabla th.c, .tabla td.c { text-align: center; white-space: nowrap }
    .tabla td.rojo { color: #bd1f2d; font-weight: bold }
    .tabla tr.total td { font-weight: bold; background: #f4f8fb }
    .tabla tr { page-break-inside: avoid }
    .tabla td.pre { white-space: pre-line }
    .subtitulo { font-size: 10px; font-weight: bold; color: #0b2440; margin: 18px 0 -12px }
    .nota { font-size: 8.5px; color: #6d8090; margin-top: 10px; line-height: 1.4 }
    .lugar { margin-top: 30px; font-family: "DejaVu Serif", serif; font-size: 12px; text-align: right }
    .firma { margin: 80px auto 0; width: 260px; page-break-inside: avoid; text-align: center; font-size: 10px }
    .firma .linea { border-bottom: 1px solid #173f60; margin-bottom: 5px }
    .firma span { color: #6d8090; font-size: 8.5px; text-transform: uppercase; letter-spacing: 1px }
</style>
</head>
<body>

{{-- Tablas y no float: en dompdf un float en el pie fijo angosta el texto de toda la hoja --}}
<footer><table><tr>
    <td>{{ $titulo }} · {{ $detalle }}</td>
    <td class="der">Emitido por Liber el {{ $fecha->format('d-m-Y H:i') }} · {{ $usuario }}</td>
</tr></table></footer>

@foreach ($hojas as $i => $h)
    @php $est = $h['establecimiento'] @endphp
    <div class="{{ $i ? 'salto' : '' }}">
        <div class="membrete">
            <table><tr>
                <td>
                    <div class="nombre">{{ $est['nombre'] }}</div>
                    <div class="datos">
                        RBD {{ $est['rbd'] }}
                        @if (! empty($est['direccion'])) · {{ $est['direccion'] }}@endif
                        @if (! empty($est['telefono'])) · {{ $est['telefono'] }}@endif
                    </div>
                </td>
                <td class="der">Folio {{ $h['folio'] }}<br>{{ $fecha->format('d-m-Y') }}</td>
            </tr></table>
        </div>

        <h1>{{ $titulo }}</h1>

        <div class="cuerpo">
            El(la) Director(a) de <b>{{ $est['nombre'] }}</b>, RBD {{ $est['rbd'] }}, certifica que
            <b>{{ $h['nombre'] }}</b>, RUN <b>{{ $run($h['run']) }}</b>, {!! $negrita($h['texto']) !!}
        </div>

        @foreach ($h['tablas'] ?? [] as [$subtitulo, $columnas, $filas])
            @if ($subtitulo)<div class="subtitulo">{{ $subtitulo }}</div>@endif
            @php
                // Se centran las columnas de datos cortos (notas, fechas, cantidades), completas
                $corta = array_map(fn ($i) => $i > 0 && collect($filas)->every(fn ($f) => mb_strlen(is_array($f[$i] ?? '') ? $f[$i]['t'] : ($f[$i] ?? '')) <= 10), array_keys($columnas));
            @endphp
            <table class="tabla">
                <thead><tr>@foreach ($columnas as $n => $c)<th class="{{ $corta[$n] ? 'c' : '' }}">{{ $c }}</th>@endforeach</tr></thead>
                <tbody>
                @foreach ($filas as $fila)
                    <tr class="{{ in_array($fila[0], ['Total', 'Promedio general'], true) ? 'total' : '' }}">
                        @foreach ($fila as $celda)
                            @php $texto = is_array($celda) ? $celda['t'] : $celda @endphp
                            <td class="{{ $corta[$loop->index] ? 'c' : 'pre' }} {{ is_array($celda) ? $celda['c'] : '' }}" @if ($loop->last && count($fila) < count($columnas)) colspan="{{ count($columnas) - count($fila) + 1 }}" @endif>{{ $texto }}</td>
                        @endforeach
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endforeach

        @if (! empty($h['nota']))<p class="nota">{{ $h['nota'] }}</p>@endif
        @if (! empty($h['cierre']))<div class="cuerpo" style="margin-top: 18px">{{ $h['cierre'] }}</div>@endif

        <div class="lugar">{{ ! empty($est['comuna']) ? $est['comuna'].', ' : '' }}{{ \App\Support\Certificados::larga($fecha) }}</div>

        <div class="firma">
            <div class="linea"></div>
            <b>{{ $h['director'] ?? '' }}</b><br>
            <span>Director(a) · Firma y timbre</span>
        </div>
    </div>
@endforeach

</body>
</html>

{{--
    Hoja de asistencia del libro físico (App\Support\LibroCurso::asistenciaMensual): a la izquierda la
    nómina para registro de asistencia diaria y a la derecha la asistencia mensual con los días 1–31.
    Un mes por hoja (36 estudiantes por hoja; un curso más grande sigue en la siguiente).
    $s: la sección; $saltoInicial: si ya hay contenido antes (salto de página).
--}}
@php
    $porHoja = 36;
    $tramos = collect($s['nomina'])->keys()->chunk($porHoja);
    if ($tramos->isEmpty()) $tramos = collect([collect()]);
    $marca = ['p' => '•', 'a' => '•', 'x' => 'X'];
    $clase = ['p' => 'pres', 'a' => 'atr', 'x' => 'aus'];
    $corto = fn ($t, $n) => mb_strlen((string) $t) > $n ? mb_substr($t, 0, $n - 1).'…' : $t;
@endphp
@foreach ($s['meses'] as $m => $mes)
    @foreach ($tramos as $t => $indices)
        @if ($saltoInicial || $m > 0 || $t > 0)<div style="page-break-before: always"></div>@endif
        <div class="encabezado">
            <b>Asistencia · {{ $mes['nombre'] }} {{ $curso->anio }}{{ $tramos->count() > 1 ? ' · '.($t + 1).'/'.$tramos->count() : '' }}</b>
            <span class="der">{{ $curso->nombre }} · {{ $curso->anio }} · {{ $mes['lectivos'] }} días lectivos</span>
        </div>
        <table class="cols"><tr>
            <td class="col" style="width: 39%">
                <div class="hojaTit">Nómina para registro de asistencia diaria</div>
                <div class="hojaSub">Curso <b>{{ $curso->nombre }}</b></div>
                <table class="tabla asis">
                    <thead>
                        <tr><th>N°</th><th>N° matr.</th><th>Ingreso</th><th>Retiro</th><th class="izq">Apellidos</th><th class="izq">Nombres</th><th>Sexo</th><th>R.U.N.</th><th>F. nac.</th></tr>
                    </thead>
                    <tbody>
                    @foreach ($indices as $i)
                        @php $e = $s['nomina'][$i] @endphp
                        <tr class="{{ $e['activa'] ? '' : 'inactivo' }}">
                            <td class="centro">{{ $e['n'] }}</td>
                            <td class="centro">{{ $e['matricula'] }}</td>
                            <td class="centro">{{ $e['ingreso'] }}</td>
                            <td class="centro">{{ $e['retiro'] }}</td>
                            <td class="nom">{{ $corto($e['apellidos'], 22) }}</td>
                            <td class="nom">{{ $corto($e['nombres'], 20) }}</td>
                            <td class="centro">{{ $e['sexo'] }}</td>
                            <td class="centro nowrap">{{ $e['run'] }}</td>
                            <td class="centro nowrap">{{ $e['nacimiento'] }}</td>
                        </tr>
                    @endforeach
                    @if ($indices->isEmpty())
                        <tr><td colspan="9" class="centro vacio">El curso no tiene estudiantes matriculados</td></tr>
                    @endif
                    </tbody>
                </table>
            </td>
            <td class="sep" style="width: 8px"></td>
            <td class="col" style="width: 61%">
                <div class="hojaTit">Asistencia mensual</div>
                <div class="hojaSub">(Control de subvenciones) · Mes <b>{{ $mes['nombre'] }}</b> de <b>{{ $curso->anio }}</b> · • presente · <span style="color: #c27a0c">•</span> atraso · <span style="color: #bd1f2d">X</span> ausente</div>
                <table class="tabla asis grilla">
                    <thead>
                        <tr>
                            <th rowspan="2">N°</th>
                            @for ($d = 0; $d < 31; $d++)
                                @php $dia = $mes['dias'][$d] ?? null @endphp
                                <th rowspan="2" class="d {{ $dia ? ($dia['tipo'] === 'lectivo' ? '' : $dia['tipo']) : 'finde' }}">{{ $dia['d'] ?? '' }}<br>{{ $dia['letra'] ?? '' }}</th>
                            @endfor
                            <th colspan="3">Total mensual</th>
                        </tr>
                        <tr><th>Asist</th><th>Inas.</th><th>Días</th></tr>
                    </thead>
                    <tbody>
                    @foreach ($indices as $i)
                        @php $f = $mes['filas'][$i] @endphp
                        <tr>
                            <td>{{ $f['n'] }}</td>
                            @for ($d = 0; $d < 31; $d++)
                                @php $dia = $mes['dias'][$d] ?? null; $x = $f['marcas'][$d] ?? '' @endphp
                                <td class="d {{ $x ? $clase[$x] : ($dia ? ($dia['tipo'] === 'lectivo' ? '' : $dia['tipo']) : 'finde') }}">{{ $x ? $marca[$x] : '' }}</td>
                            @endfor
                            <td class="tot">{{ $f['dias'] ? $f['asist'] : '' }}</td>
                            <td class="tot">{{ $f['dias'] ? ($f['inasist'] ?: '–') : '' }}</td>
                            <td class="tot">{{ $f['dias'] ?: '' }}</td>
                        </tr>
                    @endforeach
                    @if ($t === $tramos->count() - 1)
                        @foreach (['asist' => 'Asist.', 'inasist' => 'Inasist.', 'matric' => 'Matríc.'] as $k => $rotulo)
                            <tr class="pie">
                                <td class="k">{{ $rotulo }}</td>
                                @for ($d = 0; $d < 31; $d++)
                                    @php $dia = $mes['dias'][$d] ?? null; $v = $mes['totales'][$k][$d] ?? null @endphp
                                    <td class="d {{ $dia && $dia['tipo'] !== 'lectivo' ? $dia['tipo'] : ($dia ? '' : 'finde') }}">{{ $v ?? '' }}</td>
                                @endfor
                                <td colspan="3" class="tot">{{ $mes['totales']['suma_'.$k] }}</td>
                            </tr>
                        @endforeach
                    @endif
                    </tbody>
                </table>
            </td>
        </tr></table>
    @endforeach
@endforeach

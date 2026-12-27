{{-- Vista «que nadie espere»: corridas grabadas, repetidas a su velocidad real. --}}
@php
    $malos = ['outdated', 'uncited', 'incomplete'];
    $tiempo = fn (float $s): string => $s < 0.01 ? $t('espera.milisegundos', ['n' => number_format(max($s * 1000, 0.01), 2)]) : $t('espera.segundos', ['n' => $n($s)]);
    $carriles = ['cold_whole', 'split_parts', 'prepared_parts'];
    $repetir = $caso !== 'frecuente';

    // Una respuesta grabada: el texto sale por partes en el segundo en que llegó cada una; sin partes, todo al final.
    $tarjeta = function (array $r, ?string $titulo = null, bool $pregunta = false) use ($malos) {
        return ['r' => $r, 'titulo' => $titulo, 'pregunta' => $pregunta, 'partes' => $r['pieces'] ?: [[$r['total'], $r['text']]], 'mal' => in_array($r['status'], $malos, true)];
    };
    $tarjetas = match ($caso) {
        'carrera' => [$tarjeta($datos['carrera']['arms']['cold_whole']['run'], $t('espera.carril.cold_whole')), $tarjeta($datos['carrera']['arms']['prepared_parts']['run'], $t('espera.carril.prepared_parts'))],
        'frecuente' => [$tarjeta($datos['frecuente'])],
        'dos' => array_map(fn ($r) => $tarjeta($r, null, true), $datos['dos']['answers']),
        'cambio' => [$tarjeta($datos['cambio']['unchecked'], $t('espera.sin_comparar')), $tarjeta($datos['cambio']['checked'], $t('espera.comparando'))],
        'falta' => [$tarjeta($datos['falta'])],
    };
    $preguntaComun = match ($caso) { 'carrera' => $datos['carrera']['question'], 'dos' => null, 'cambio' => $datos['cambio']['checked']['q'], default => $datos[$caso]['q'] };
@endphp

@if ($preguntaComun)<p class="globo"><small class="suave">{{ $t('espera.pregunta') }}</small><br>{{ $preguntaComun }}</p>@endif

@if ($caso === 'carrera')
    @php
        $tope = max(array_map(fn ($c) => $datos['carrera']['arms'][$c]['total']['median'], $carriles));
        $menor = min(array_map(fn ($c) => $datos['carrera']['arms'][$c]['first']['median'], $carriles)); // el verde sigue al dato, no a la forma que se propone
    @endphp
    <section id="carrera">
        @foreach ($carriles as $c)
            @php
                $a = $datos['carrera']['arms'][$c];
                [$primera, $total] = [$a['first']['median'], max($a['total']['median'], $a['first']['median'])];
            @endphp
            <div @class(['carril', 'mejor' => $primera === $menor]) data-prueba="{{ $c }}">
                <div class="nombre">{{ $t('espera.carril.'.$c) }}</div>
                <div class="cifras"><span><b>{{ $t('espera.segundos', ['n' => $n($primera)]) }}</b> {{ $t('espera.primera') }}</span><span><b>{{ $t('espera.segundos', ['n' => $n($total)]) }}</b> {{ $t('espera.completa') }}</span></div>
                <div class="pista" aria-hidden="true"><i class="esperando" style="width: {{ round($primera / $tope * 100, 2) }}%; --dura: {{ $primera }}s"></i>@if ($total > $primera)<i class="escribiendo" style="width: {{ round(($total - $primera) / $tope * 100, 2) }}%; --dura: {{ round($total - $primera, 2) }}s; --desde: {{ $primera }}s"></i>@endif</div>
            </div>
        @endforeach
        <p class="leyenda"><span><i style="background: var(--espera)"></i>{{ $t('espera.leyenda_espera') }}</span><span><i style="background: var(--acento)"></i>{{ $t('espera.leyenda_escribe') }}</span><span>{{ $t('espera.mediana', ['n' => $datos['carrera']['arms']['cold_whole']['first']['n']]) }}</span></p>
    </section>
@else
    <p>{{ $t('espera.'.$caso) }}</p>
@endif
@if ($caso === 'dos')<p><strong>{{ $t('espera.juntas', ['juntas' => $n($datos['dos']['together']), 'fila' => $n($datos['dos']['one_by_one'])]) }}</strong></p>@endif
@if ($repetir)
    <form method="get" action="{{ $ruta() }}" style="margin: 0 0 14px"><input type="hidden" name="vista" value="espera"><input type="hidden" name="caso" value="{{ $caso }}"><button class="boton">{{ $t('espera.repetir') }}</button></form>
@endif

<div class="par">
    @foreach ($tarjetas as $x)
        <section>
            @if ($x['titulo'])<h2>{{ $x['titulo'] }}</h2>@endif
            @if ($x['pregunta'])<p class="globo">{{ $x['r']['q'] }}</p>@endif
            @if ($caso === 'frecuente')<p class="gigante">{{ $tiempo($x['r']['total']) }}</p><p class="suave">{{ $t('espera.sin_ia') }}</p>@else
                <p class="suave">{{ $tiempo($x['r']['first']) }} {{ $t('espera.primera') }} ・ {{ $tiempo($x['r']['total']) }} {{ $t('espera.completa') }}</p>@endif
            <p class="respuesta">@foreach ($x['partes'] as [$s, $parte])<span style="--a: {{ $s }}s">{{ $parte }}</span>@endforeach</p>
            <p><span @class(['sello', 'no' => $x['mal'], 'duda' => $x['r']['status'] === 'not_found']) data-prueba="{{ $x['r']['status'] }}">{{ $t('espera.estado.'.$x['r']['status']) }}</span></p>
            @if ($x['r']['citations'])
                <details @if ($caso !== 'carrera') open @endif><summary>{{ $t('espera.citas') }}</summary>
                    @foreach ($x['r']['citations'] as $c)<blockquote><small>{{ $c['source'] }} ・ {{ $datos['titulos'][strtok($c['source'], '@')] }}</small><span lang="ja">{{ $c['quote'] }}</span></blockquote>@endforeach
                </details>
            @endif
        </section>
    @endforeach
</div>

<section style="margin-top: 14px">
    <h2>{{ $t('espera.aciertos') }}</h2>
    <div class="leyenda">@foreach ($datos['aciertos'] as $k => $a)<span><strong @class(['bien' => $a['right'] === $a['of'], 'mal' => $a['right'] < $a['of']])>{{ $a['right'] }}/{{ $a['of'] }}</strong> {{ $t('espera.acierto.'.$k) }}</span>@endforeach</div>
    @if ($caso === 'carrera')
        <details><summary>{{ $t('espera.todas') }}</summary>
            <table class="tabla">
                <thead><tr><th>{{ $t('espera.forma') }}</th><th class="num">{{ $t('espera.primera') }}</th><th class="num">{{ $t('espera.completa') }}</th><th class="num">{{ $t('espera.costo') }}</th><th class="num">{{ $t('espera.correctas') }}</th></tr></thead>
                <tbody>
                    @foreach ($datos['carrera']['arms'] as $k => $a)
                        <tr><td class="ancha" data-t="{{ $t('espera.forma') }}">{{ $t('espera.brazo.'.$k) }}</td>
                            @foreach (['first' => 'primera', 'total' => 'completa'] as $m => $nombre)<td class="num" data-t="{{ $t('espera.'.$nombre) }}">{{ $t('espera.segundos', ['n' => $n($a[$m]['median'])]) }}<br><small class="suave">{{ $t('espera.rango', ['min' => $n($a[$m]['min']), 'max' => $n($a[$m]['max'])]) }}</small></td>@endforeach
                            <td class="num" data-t="{{ $t('espera.costo') }}">{{ $t('espera.dolares', ['n' => number_format($a['usd'], 4)]) }}</td><td class="num" data-t="{{ $t('espera.correctas') }}">{{ $a['right'] }}/{{ $a['first']['n'] }}</td></tr>
                    @endforeach
                </tbody>
            </table>
            <p>{{ $t('espera.hallazgo') }}</p>
            <p style="margin-top: 10px">{{ $t('espera.hallazgo_costo', ['sin' => $n($datos['costos']['sin']['first']['median']), 'con' => $n($datos['costos']['con']['first']['median']), 'costo_sin' => number_format($datos['costos']['sin']['usd'], 4), 'costo_con' => number_format($datos['costos']['con']['usd'], 4)]) }}</p>
        </details>
    @endif
    <p class="suave" style="margin-top: 10px">{{ $t('espera.limite') }}</p>
</section>

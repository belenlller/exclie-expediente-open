{{-- Pestaña «mudanza» (SolucionMudanza): cinco pasos de una corrida grabada; la carga, la comprobación y la capacidad se recalculan por GET. --}}
@extends('demo-japon.soluciones.marco')
@php
    $t = fn (string $k, array $d = []): string => (string) __('demo_solucion_mudanza.'.$k, $d, $idioma);
    $ruta = fn (array $cambia, string $ancla): string => route('demo-japon.solucion', ['solucion' => $clave, 'idioma' => $idioma, ...array_filter([...$entrada, ...$cambia], fn ($v) => $v !== null)], false).'#'.$ancla;
    $n = fn (float|int $v, int $d = 0): string => number_format($v, $d);
    $gb = fn (float $v): string => $v >= 1000 ? $n($v / 1000, 1).' TB' : $n($v, $v < 10 ? 1 : 0).' GB';
    $g = $datos['grabada'];
    $carga = $datos['carga'];
    $prueba = $datos['comprobacion'];
    $azar = $g['random_cuts'];
    $sup = $g['capacity']['assumptions'];
    $apartados = $g['rehearsal']['set_aside_by_reason'];
    $cifras = [
        'estudio' => $n(array_sum($g['survey']['rows']) + $g['survey']['quality']['images_not_in_database']), 'equivalencias' => $n(count($g['check']['set_aside'])), 'ensayo' => $g['rehearsal']['origin_untouched'] ? '0' : '!',
        'carga' => $idioma === 'ja' ? $azar['same'] : $azar['same'].'/'.$azar['times'], 'comprobacion' => $g['check']['ok'] ? '0' : '!',
    ];
    $accion = fn (array $x): string => match (true) {
        $x['after']['review'] !== null => 'ask_person',
        $x['after']['state'] !== $x['before']['state'] => 'cancel',
        $x['after']['ward'] !== $x['before']['ward'] => 'send_back',
        default => 'keep',
    };
@endphp
@push('estilos')
<style>
    :root { --antes: #0b6b57; --despues: #2f6bc4; --roto: #c8452b; --ambar: #8a5a00; --ambar-fondo: #fff4dc; }
    @media (prefers-color-scheme: dark) { :root { --antes: #4fc3a1; --despues: #7fb0f5; --roto: #ff8a70; --ambar: #f2c56b; --ambar-fondo: #35290f; } }
    h2 .num-paso { display: inline-grid; place-items: center; width: 1.7em; height: 1.7em; border-radius: 50%; background: var(--acento); color: var(--hoja); font-size: .9rem; margin-right: 8px; }
    section[id] { scroll-margin-top: 12px; }
    .camino { display: grid; grid-template-columns: repeat(5, 1fr); gap: 10px; margin: 18px 0; padding: 0; list-style: none; } .camino li { margin: 0; }
    .camino a { display: block; height: 100%; background: var(--hoja); border: 1px solid var(--linea); border-top: 4px solid var(--acento); border-radius: 12px; padding: 12px 14px; color: var(--texto); text-decoration: none; line-height: 1.4; }
    .camino b { display: block; font-size: 1.9rem; line-height: 1.2; color: var(--acento); font-variant-numeric: tabular-nums; } .camino small { color: var(--suave); }
    .lecturas { display: grid; grid-template-columns: auto 1fr; gap: 6px 18px; align-items: baseline; margin: 10px 0; } .lecturas dt { color: var(--suave); font-size: .85rem; } .lecturas dd { margin: 0; font-size: 1.5rem; overflow-wrap: anywhere; }
    .hex { font: 600 1rem/1.5 ui-monospace, Menlo, monospace; } .lecturas .roto { color: var(--roto); } .lecturas .sano { color: var(--antes); font-weight: 600; }
    .chips { display: flex; flex-wrap: wrap; gap: 8px; margin: 10px 0 0; padding: 0; list-style: none; } .chips li, .chip { margin: 0; border: 1px solid var(--linea); border-radius: 999px; padding: 3px 12px; font-size: .9rem; } .chips b { font-variant-numeric: tabular-nums; }
    .chips.ambar li { background: var(--ambar-fondo); border-color: transparent; color: var(--ambar); }
    .pares { display: grid; grid-template-columns: repeat(auto-fill, minmax(230px, 1fr)); gap: 8px; margin-top: 12px; } .par { border: 1px solid var(--linea); border-radius: 10px; padding: 8px 12px; line-height: 1.45; } .par small { display: block; color: var(--suave); } .par b { white-space: nowrap; }
    .par.fuera { background: var(--ambar-fondo); border: 1px dashed var(--ambar); } .par.fuera b { color: var(--ambar); }
    .cuadros { display: grid; grid-template-columns: max-content 1fr; gap: 8px 14px; margin: 16px 0; font-size: .85rem; line-height: 1.3; } .cuadros > div { display: flex; flex-wrap: wrap; gap: 3px; } .cuadros > span { color: var(--suave); text-align: right; }
    .cuadros i, .leyenda i { display: inline-block; width: 13px; height: 13px; border-radius: 3px; background: var(--c); } .antes { --c: var(--antes); } .despues { --c: var(--despues); } .deshecho { --c: var(--roto); }
    .cuadros i.hueco, .leyenda i.hueco { background: transparent; border: 2.5px solid var(--c, var(--suave)); }
    .leyenda { display: flex; flex-wrap: wrap; gap: 6px 20px; margin: 0; padding: 0; list-style: none; font-size: .92rem; } .leyenda li { margin: 0; } .leyenda i { vertical-align: -1px; margin-right: 6px; }
    .controles { display: flex; flex-wrap: wrap; gap: 10px 16px; align-items: center; margin: 12px 0; } .controles input[type=number] { font: inherit; width: 7.5em; margin-left: 8px; padding: 6px 8px; background: var(--fondo); color: var(--texto); border: 1px solid var(--linea); border-radius: 6px; }
    .controles input[type=checkbox] { width: 20px; height: 20px; vertical-align: -4px; accent-color: var(--acento); } .chip { text-decoration: none; padding: 6px 14px; } .chip[aria-current] { background: var(--acento); border-color: var(--acento); color: var(--hoja); font-weight: 600; }
    .fallo { font-size: 1.15rem; font-weight: 600; border-radius: 10px; padding: 10px 14px; margin: 12px 0; border: 2px solid; overflow-wrap: anywhere; } .fallo.si { color: var(--bien); } .fallo.no { color: var(--mal); background: var(--mal-fondo); }
    .azar { display: flex; flex-wrap: wrap; gap: 4px; margin: 10px 0; } .azar span { display: grid; place-items: center; width: 24px; height: 24px; border-radius: 50%; background: var(--antes); color: var(--hoja); font-size: .75rem; font-weight: 700; } .azar .no { background: var(--roto); }
    .tres { display: grid; grid-template-columns: repeat(3, 1fr); gap: 10px; } .tres > div { border: 1px solid var(--linea); border-radius: 10px; padding: 10px 14px; line-height: 1.5; } .tres > .con-mal { border: 2px solid var(--mal); background: var(--mal-fondo); } .tres strong { display: block; } .tres span { font-variant-numeric: tabular-nums; }
    .cinta { display: flex; flex-wrap: wrap; gap: 3px; margin: 14px 0; } .cinta i { width: 13px; height: 13px; border-radius: 3px; background: var(--antes); } .cinta .no { background: var(--roto); outline: 2px solid var(--roto); outline-offset: 2px; }
    .resultado { display: grid; grid-template-columns: repeat(4, 1fr); gap: 10px; margin: 12px 0; } .resultado div { line-height: 1.35; } .resultado b { display: block; font-size: 1.6rem; color: var(--acento); }
    .tarea td { vertical-align: middle; } .accion { display: inline-block; border-radius: 999px; padding: 2px 12px; font-weight: 600; border: 1px solid currentColor; } .accion.cancel { color: var(--roto); } .accion.send_back { color: var(--despues); } .accion.ask_person { color: var(--ambar); background: var(--ambar-fondo); } .accion.keep { color: var(--suave); }
    @media (max-width: 720px) {
        .camino { grid-template-columns: 1fr; gap: 6px; } .camino a { display: grid; grid-template-columns: 5.2em 1fr; column-gap: 12px; border-top-width: 1px; border-left: 4px solid var(--acento); padding: 8px 12px; } .camino b { grid-row: 1 / 3; font-size: 1.5rem; align-self: center; }
        .cuadros { grid-template-columns: 1fr; gap: 2px; } .cuadros > span { text-align: left; margin-top: 6px; } .cuadros i, .cinta i { width: 11px; height: 11px; } .tres { grid-template-columns: 1fr; } .resultado { grid-template-columns: 1fr 1fr; } .lecturas { grid-template-columns: 1fr; gap: 0; }
    }
</style>
@endpush
@section('titulo_solucion', $t('titulo'))
@section('solucion')
    <p>{{ $t('problema') }}</p>
    <ol class="camino">
        @foreach ($cifras as $paso => $cifra)
            <li><a href="#{{ $paso }}"><b>{{ $cifra }}</b><strong>{{ $loop->iteration }}. {{ $t('pasos.'.$paso) }}</strong> <small>{{ $t('cifra.'.$paso) }}</small></a></li>
        @endforeach
    </ol>

    <section id="estudio">
        <h2><span class="num-paso">1</span>{{ $t('estudio.titulo') }}</h2>
        <dl class="lecturas">
            <dt class="hex">HEX</dt><dd class="hex">{{ $g['survey']['encoding']['example']['hex'] }}</dd>
            <dt>{{ $t('estudio.mal') }}</dt><dd class="roto" lang="ja">✕ {{ $g['survey']['encoding']['example']['cp932'] }}</dd>
            <dt>{{ $t('estudio.bien') }}</dt><dd class="sano" lang="ja">✓ {{ $g['survey']['encoding']['example']['euc_jp'] }}</dd>
        </dl>
        <p class="suave">{{ $t('estudio.ayuda', ['cuantos' => $g['survey']['encoding']['read_as_both']]) }}</p>
        <p style="margin-top: 14px"><strong>{{ $t('estudio.danos') }}</strong></p>
        <ul class="chips ambar">@foreach ($g['survey']['quality'] as $k => $v)<li><b>{{ $v }}</b> {{ $t('calidad.'.$k) }}</li>@endforeach</ul>
    </section>

    <section id="equivalencias">
        <h2><span class="num-paso">2</span>{{ $t('equivalencias.titulo') }}</h2>
        <p class="suave">{{ $t('equivalencias.ayuda') }}</p>
        <div class="pares">
            @foreach ($g['equivalences'] as $e)
                <div @class(['par', 'fuera' => $e['new'] === null])><small>{{ $t('tipo.'.$e['kind']) }}@if ($e['new'] === null) ・ {{ $t('motivo.'.$e['reason']) }}@endif</small><span lang="ja">{{ $e['old'] }}</span> → <b>{{ $e['new'] ?? $t('equivalencias.apartado') }}</b></div>
            @endforeach
        </div>
    </section>

    <section id="ensayo">
        <h2><span class="num-paso">3</span>{{ $t('ensayo.titulo') }}</h2>
        <p>{{ $t('ensayo.ayuda', ['carga' => $n($g['rehearsal']['seconds']['load'], 1), 'comprobacion' => $n($g['rehearsal']['seconds']['check'], 1)]) }}</p>
        <p style="margin-top: 14px"><strong>{{ $t('ensayo.apartados') }}</strong></p>
        <ul class="chips ambar">@foreach ($apartados as $motivo => $v)<li><b>{{ $v }}</b> {{ $t('motivo.'.$motivo) }}</li>@endforeach</ul>
    </section>

    <section id="carga">
        <h2><span class="num-paso">4</span>{{ $t('carga.titulo') }}</h2>
        <p class="suave">{{ $t('carga.ayuda') }}</p>
        <form method="get" action="{{ route('demo-japon.solucion', ['solucion' => $clave, 'idioma' => $idioma], false) }}#carga" class="controles">
            @foreach (['dano', 'imagenes', 'kb'] as $otro)@isset($entrada[$otro])<input type="hidden" name="{{ $otro }}" value="{{ $entrada[$otro] }}">@endisset @endforeach
            <label>{{ $t('carga.corte') }}<input type="number" inputmode="numeric" name="corte" min="0" max="{{ $datos['total'] }}" step="1" value="{{ $datos['corte'] }}"></label>
            <label><input type="checkbox" name="sin_libreta" value="1" @checked(! $datos['con_libreta'])> {{ $t('carga.sin_libreta') }}</label>
            <button class="boton">{{ $t('carga.boton') }}</button>
        </form>
        <div class="controles">
            @foreach ([25, 50, 75] as $parte)
                @php $en = intdiv($datos['total'] * $parte, 100); @endphp
                <a class="chip" href="{{ $ruta(['corte' => $en], 'carga') }}" @if ($datos['corte'] === $en) aria-current="true" @endif>{{ $parte }} %</a>
            @endforeach
            <a class="chip" href="{{ $ruta(['corte' => $g['load']['cut']['saved']], 'carga') }}" @if ($datos['corte'] === $g['load']['cut']['saved']) aria-current="true" @endif>{{ $t('carga.grabado') }}</a>
        </div>
        <div class="cuadros" role="img" aria-label="{{ $t('carga.alt', ['guardados' => $carga['guardados'], 'deshechos' => $carga['deshechos'], 'al_seguir' => $carga['al_seguir']]) }}">
            @foreach ($datos['tablas'] as $tabla => $celdas)
                <span>{{ $t('tabla.'.$tabla) }}</span><div>@foreach ($celdas as [$estado, $renglon])<i @class([$estado, 'hueco' => $renglon !== 'loaded'])></i>@endforeach</div>
            @endforeach
        </div>
        <ul class="leyenda">
            <li><i class="antes"></i><b>{{ $carga['guardados'] }}</b> {{ $t('carga.guardados') }}</li>
            <li><i class="deshecho"></i><b>{{ $carga['deshechos'] }}</b> {{ $t('carga.deshechos') }}</li>
            <li><i class="despues"></i><b>{{ $carga['al_seguir'] }}</b> {{ $t('carga.al_seguir') }}</li>
            <li><i class="hueco"></i>{{ $t('carga.apartado') }}</li>
            <li><b>{{ $carga['final'] }}</b> / {{ $datos['total'] }} {{ $t('carga.final') }}</li>
        </ul>
        <p class="fallo {{ $datos['misma_huella'] ? 'si' : 'no' }}" data-prueba="huella">{{ $datos['misma_huella'] ? '✓ '.$t('carga.igual', ['huella' => substr($carga['huella'], 0, 12)]) : '✕ '.$t('carga.distinta', ['dobles' => $carga['dobles']]) }}</p>
        <p style="margin-top: 20px"><strong>{{ $t('carga.azar', ['iguales' => $azar['same'], 'veces' => $azar['times'], 'cortes' => $azar['cuts']]) }}</strong></p>
        <div class="azar" aria-hidden="true">@foreach ($azar['trials'] as $x)<span @class(['no' => ! $x['same']])>{{ count($x['cuts']) }}</span>@endforeach</div>
        <p class="suave">{{ $t('carga.azar_ayuda') }}</p>
    </section>

    <section id="comprobacion">
        <h2><span class="num-paso">5</span>{{ $t('comprobacion.titulo') }}</h2>
        <p class="suave">{{ $t('comprobacion.ayuda', ['cuantos' => $datos['estudios']]) }}</p>
        <div class="controles">
            @foreach ([null, ...\App\Domain\Demo\Soluciones\Mudanza\ComprobacionDeEstudios::DANOS] as $dano)
                <a class="chip" href="{{ $ruta(['dano' => $dano], 'comprobacion') }}" @if ($datos['dano'] === $dano) aria-current="true" @endif>{{ $t('comprobacion.dano.'.($dano ?? 'ninguno')) }}</a>
            @endforeach
        </div>
        <div class="tres">
            @foreach ($prueba['pruebas'] as $cual => $p)
                <div @class(['con-mal' => ! $p['bien']])><strong class="{{ $p['bien'] ? 'bien' : 'mal' }}">{{ $p['bien'] ? '✓' : '✕' }} {{ $t('comprobacion.'.$cual) }}</strong><span>{{ $t('comprobacion.origen') }} {{ $cual === 'suma' ? '¥' : '' }}{{ $n($p['origen']) }}<br>{{ $t('comprobacion.destino') }} {{ $cual === 'suma' ? '¥' : '' }}{{ $n($p['destino']) }}</span></div>
            @endforeach
        </div>
        <div class="cinta" aria-hidden="true">@for ($i = 0; $i < $datos['estudios']; $i++)<i @class(['no' => in_array($i, $prueba['malos'], true)])></i>@endfor</div>
        <p class="fallo {{ $prueba['cuadra'] ? 'si' : 'no' }}" data-prueba="cambio">{{ $prueba['cuadra'] ? '✓ '.$t('comprobacion.cuadra') : '✕ '.$t('comprobacion.no_cuadra') }}</p>
        @if (! $prueba['cuadra'] && $prueba['pruebas']['cuantos']['bien'] && $prueba['pruebas']['suma']['bien'])<p><strong>{{ $t('comprobacion.solo_huella') }}</strong></p>@endif
        <p class="suave">{{ $t('comprobacion.pixel') }}</p>
        <p style="margin-top: 14px"><strong>{{ $t('regreso.titulo') }}</strong></p>
        <p>{{ $t('regreso.ayuda', ['cuantos' => array_sum($g['switch']['saved_for_review'])]) }}</p>
    </section>

    <section id="traslado">
        <h2>{{ $t('traslado.titulo') }}</h2>
        <p class="suave">{{ $t('traslado.ayuda') }}</p>
        <table class="tabla tarea">
            <thead><tr><th>{{ $t('traslado.tarea') }}</th><th>{{ $t('traslado.antes') }}</th><th>{{ $t('traslado.despues') }}</th></tr></thead>
            <tbody>
                @foreach ($g['transfer'] as $x)
                    <tr>
                        <td class="ancha"><strong>{{ $t('traslado.clase.'.$x['before']['kind']) }}</strong> <span class="suave">{{ $t('traslado.por.'.$x['before']['born']) }}</span></td>
                        <td data-t="{{ $t('traslado.antes') }}">{{ $t('traslado.estado.'.$x['before']['state']) }} ・ {{ $x['before']['ward'] }}</td>
                        <td data-t="{{ $t('traslado.despues') }}"><span class="accion {{ $accion($x) }}">{{ $t('traslado.accion.'.$accion($x)) }}</span></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </section>

    <section id="formatos">
        <h2>{{ $t('formatos.titulo') }}</h2>
        <p class="suave">{{ $t('formatos.ayuda') }}</p>
        <div class="pares">
            @foreach ($g['formats'] as $f)
                <div class="par"><small>{{ $t('formatos.version', ['version' => $f['format']]) }} ・ {{ ['cp932' => 'Shift_JIS', 'euc_jp' => 'EUC-JP', 'utf-8' => 'UTF-8'][$f['encoding']] }}</small><span class="hex" style="font-size: .75rem">{{ substr($f['first_bytes'], 0, 35) }}…</span><br><span lang="ja">{{ $f['report']['finding'] }}<br>{{ $f['report']['impression'] }}</span><small class="{{ $f['same'] ? 'bien' : 'mal' }}">{{ $f['same'] ? '✓ '.$t('formatos.igual') : '✕' }}</small></div>
            @endforeach
        </div>
    </section>

    <section id="capacidad">
        <h2>{{ $t('capacidad.titulo') }}</h2>
        <form method="get" action="{{ route('demo-japon.solucion', ['solucion' => $clave, 'idioma' => $idioma], false) }}#capacidad" class="controles">
            @foreach (['corte', 'sin_libreta', 'dano'] as $otro)@isset($entrada[$otro])<input type="hidden" name="{{ $otro }}" value="{{ $entrada[$otro] }}">@endisset @endforeach
            <label>{{ $t('capacidad.imagenes') }}<input type="number" inputmode="numeric" name="imagenes" min="1" max="{{ \App\Domain\Demo\Soluciones\Mudanza\SolucionMudanza::IMAGENES_MAXIMO }}" step="1" value="{{ $datos['tamano']['imagenes'] }}"></label>
            <label>{{ $t('capacidad.kb') }}<input type="number" inputmode="numeric" name="kb" min="1" max="{{ \App\Domain\Demo\Soluciones\Mudanza\SolucionMudanza::KB_MAXIMO }}" step="1" value="{{ $datos['tamano']['kb'] }}"></label>
            <button class="boton">{{ $t('capacidad.boton') }}</button>
        </form>
        <div class="resultado">
            <div><b>{{ $gb($datos['capacidad']['hoy_gb']) }}</b>{{ $t('capacidad.hoy') }}</div>
            <div><b>{{ $gb($datos['capacidad']['despues_gb']) }}</b>{{ $t('capacidad.despues', ['anos' => $sup['years']]) }}</div>
            <div><b>{{ $gb($datos['capacidad']['comprar_gb']) }}</b>{{ $t('capacidad.comprar') }}</div>
            <div><b>{{ $n($datos['capacidad']['noches']) }}</b>{{ $t('capacidad.noches', ['horas' => $sup['hours_per_night']]) }}</div>
        </div>
        <p class="suave">{{ $t('capacidad.ayuda', ['imagen' => $n($g['capacity']['speed']['seconds_per_image'], 3), 'mb' => $n($g['capacity']['speed']['seconds_per_mb'], 3), 'historia' => $sup['years_of_history'], 'crecimiento' => round($sup['yearly_growth'] * 100), 'anos' => $sup['years'], 'copias' => $sup['copies'], 'libre' => round($sup['free_share'] * 100)]) }}</p>
    </section>

    <section>
        <h2>{{ $t('limites.titulo') }}</h2>
        <ul>@foreach (__('demo_solucion_mudanza.limites.lista', [], $idioma) as $limite)<li>{{ $limite }}</li>@endforeach</ul>
        <p class="suave" style="margin-top: 10px">{{ $t('grabada', ['fecha' => $g['recorded_on'], 'destino' => ['postgresql' => 'PostgreSQL', 'sqlite' => 'SQLite'][$g['destination']]]) }}</p>
    </section>
@endsection

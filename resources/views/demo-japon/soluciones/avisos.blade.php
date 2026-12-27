{{-- «Solo suena cuando importa» (SolucionAvisos): una guardia simulada ya corrida. Sin scripts: el control y los avisos son enlaces. --}}
@extends('demo-japon.soluciones.marco')
@php
    use App\Domain\Demo\Soluciones\Avisos\SolucionAvisos as A;
    $t = fn (string $k, array $d = []): string => (string) __('demo_solucion_avisos.'.$k, $d, $idioma);
    $sin = $datos['sin_filtro'];
    $e = $datos['elegido'];
    $ruta = fn (array $q = []): string => route('demo-japon.solucion', ['solucion' => $clave, 'idioma' => $idioma, ...$q], false);
    $x = fn (float|int $min): string => number_format($min / $datos['minutos'] * 100, 2, '.', '');
    $quienes = fn (array $roles): string => implode($idioma === 'ja' ? '、' : ', ', array_map(fn ($r) => $t('persona.'.$r), $roles));
    $cifras = ['recibidos', 'sonarian', 'enviados'];
    $tope = max(array_merge([1], $datos['porque']));
    $r = $datos['reglas'];
@endphp
@push('estilos')
<style>
    :root { --critical: #d03b3b; --warning: #b86a00; --technical: #257de0; --ruido: #8b939c; --banda: rgba(120, 130, 140, .16); } @media (prefers-color-scheme: dark) { :root { --critical: #ff7b72; --warning: #fbb315; --technical: #6aabf1; --ruido: #7f8993; --banda: rgba(200, 210, 220, .13); } }
    .control { display: inline-flex; border: 1px solid var(--acento); border-radius: 999px; overflow: hidden; } .control a { padding: 8px 20px; text-decoration: none; font-weight: 600; } .control [aria-current] { background: var(--acento); color: var(--hoja); }
    .cifras { display: grid; grid-template-columns: repeat(3, 1fr); gap: 12px; margin: 16px 0 0; } .cifras div { border-top: 4px solid var(--linea); padding-top: 8px; } .cifras b { display: block; font-size: clamp(1.7rem, 7vw, 3.2rem); line-height: 1.15; font-variant-numeric: tabular-nums; } .cifras span { color: var(--suave); font-size: .9rem; line-height: 1.4; display: block; } .cifras .activa { border-color: var(--acento); } .cifras .apagada b { color: var(--suave); font-weight: 400; } .cifras .activa.ruidosa { border-color: var(--critical); } .cifras .ruidosa.activa b { color: var(--critical); }
    #noche, #aviso { scroll-margin-top: 90px; } .guardia { position: relative; margin-top: 14px; } .fila { display: grid; grid-template-columns: 4.6em 1fr; align-items: center; height: 34px; font-size: .85rem; } .fila > span { color: var(--suave); white-space: nowrap; } .pista { position: relative; height: 100%; margin-right: 14px; } .pista::before { content: ""; position: absolute; left: 0; right: 0; top: 50%; border-top: 1px solid var(--linea); }
    .pista > * { position: absolute; top: 50%; } .punto { width: 7px; height: 7px; margin: -3.5px 0 0 -3.5px; border-radius: 50%; background: var(--ruido); }
    .marca { width: 30px; height: 30px; margin: -15px 0 0 -15px; display: grid; place-items: center; z-index: 1; border-radius: 8px; } .marca svg { width: 22px; height: 22px; display: block; } .marca[aria-current] { outline: 3px solid var(--acento); } .campana { width: 22px; height: 22px; margin: -11px 0 0 -11px; color: var(--critical); } .campana svg { width: 22px; height: 22px; display: block; }
    .critical { color: var(--critical); } .warning { color: var(--warning); } .technical { color: var(--technical); }
    .bandas { position: absolute; inset: 0 14px 0 4.6em; font-size: .85rem; } .bandas i { position: absolute; top: 0; bottom: 0; background: var(--banda); } .bandas em { position: absolute; bottom: 100%; font-size: .72rem; font-style: normal; color: var(--suave); white-space: nowrap; transform: translateX(-50%); left: 50%; } .camas { position: relative; padding-top: 4px; margin-top: 26px; }
    .horas .pista { height: 1.6em; } .horas .pista::before { display: none; } .horas .pista span { transform: translateX(-50%); top: 0; color: var(--suave); font-size: .78rem; font-variant-numeric: tabular-nums; } .leyenda { display: flex; flex-wrap: wrap; gap: 6px 18px; font-size: .85rem; margin-top: 8px; } .leyenda span { display: inline-flex; align-items: center; gap: 6px; } .leyenda svg { width: 18px; height: 18px; } .leyenda .punto { margin: 0; }
    .historia { display: grid; gap: 24px; grid-template-columns: 1.2fr 1fr; } .pasos { list-style: none; padding: 0; } .pasos li { display: grid; grid-template-columns: 3.4em 1fr; gap: 14px; padding: 0 0 14px; margin: 0; } .pasos time { font-weight: 600; font-variant-numeric: tabular-nums; } .pasos div { border-left: 3px solid var(--linea); padding-left: 14px; } .pasos .fallo div, .pasos .sube div { border-color: var(--warning); } .pasos .acude div { border-color: var(--bien); }
    .telefono { max-width: 300px; margin: 6px 0 14px; border: 2px solid var(--linea); border-radius: 22px; padding: 18px 16px; background: var(--fondo); } .globo { background: var(--hoja); border: 1px solid var(--linea); border-radius: 14px; padding: 12px 14px; } .globo b { font-size: 1.25rem; display: block; } .globo span { color: var(--acento); text-decoration: underline; }
    .barra { display: grid; grid-template-columns: minmax(8em, 17em) 1fr; gap: 12px; align-items: center; margin: 8px 0; font-size: .92rem; } .barra div { display: flex; align-items: center; gap: 8px; } .barra i { height: 16px; background: var(--ruido); border-radius: 0 4px 4px 0; min-width: 3px; } .fichas h3 { font-size: .98rem; margin: 0 0 4px; } .fichas p { font-size: .92rem; }
    @media (max-width: 720px) { .historia { grid-template-columns: 1fr; gap: 6px; } .fila { grid-template-columns: 1.9em 1fr; } .fila .cama-larga { display: none; } .bandas { left: 1.9em; } .barra { grid-template-columns: 1fr; gap: 2px; margin: 12px 0; } .bandas i:first-child em { left: auto; right: 0; transform: none; } #noche, #aviso { scroll-margin-top: 180px; } .camas { margin-top: 42px; } .bandas i:last-child em { left: auto; right: -40px; bottom: calc(100% + 1.5em); transform: none; } .control { display: flex; } .control a { flex: 1; text-align: center; padding: 8px 10px; } .marca svg { width: 19px; height: 19px; } }
    @media (min-width: 721px) { .fila .cama-corta { display: none; } }
</style>
@endpush
@php
    // Una figura distinta por nivel, para no depender del color.
    $figura = [
        'critical' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2 23 21H1z" fill="currentColor"/><path d="M12 9v6M12 17.4v1.2" stroke="var(--hoja)" stroke-width="2.4"/></svg>',
        'warning' => '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="10" fill="currentColor"/><path d="m6 9 4 5 3-2 5 5" fill="none" stroke="var(--hoja)" stroke-width="2.2"/></svg>',
        'technical' => '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="3" fill="currentColor"/><path d="m8 8 8 8M16 8l-8 8" stroke="var(--hoja)" stroke-width="2.2"/></svg>',
        'campana' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2a6.5 6.5 0 0 0-6.500 6.500V14L3 18h18l-2.500-4V8.500A6.500 6.500 0 0 0 12 2zM9.500 19.500a2.500 2.500 0 0 0 5 0z" fill="currentColor"/></svg>',
    ];
@endphp
@section('titulo_solucion', $t('titulo'))
@section('solucion')
    <p>{{ $t('problema') }}</p>

    <section style="margin-top: 18px" id="noche">
        <nav class="control" aria-label="{{ $t('control.etiqueta') }}">
            <a href="{{ $ruta() }}#noche" @if (! $sin) aria-current="true" @endif>{{ $t('control.con') }}</a>
            <a href="{{ $ruta(['sin_filtro' => 1]) }}#noche" @if ($sin) aria-current="true" @endif>{{ $t('control.sin') }}</a>
        </nav>
        <div class="cifras">
            @foreach ($cifras as $c)
                <div @class(['activa' => $c === ($sin ? 'sonarian' : 'enviados'), 'apagada' => $c === ($sin ? 'enviados' : 'sonarian'), 'ruidosa' => $c === 'sonarian']) data-prueba="{{ $c }}"><b>{{ number_format($datos[$c]) }}</b><span>{{ $t('cifra.'.$c) }}</span></div>
            @endforeach
        </div>
        <p class="{{ $datos['criticas_sin_aviso'] === 0 ? 'bien' : 'mal' }}" style="margin-top: 14px">{{ $datos['criticas_sin_aviso'] === 0 ? '✓' : '✕' }} {{ $t('critico_bien', ['sin' => $datos['criticas_sin_aviso'], 'total' => $datos['criticas']]) }}</p>

        <h2 style="margin-top: 20px">{{ $t('linea.titulo') }}</h2>
        <p class="suave">{{ $t($sin ? 'linea.sin' : 'linea.con') }}</p>
        <div class="guardia">
            <div class="camas">
                <div class="bandas" aria-hidden="true">
                    @foreach (['ia' => $datos['caidas']['ai'], 'mensajeria' => $datos['caidas']['messenger']] as $k => [$de, $a])
                        <i style="left: {{ $x($de) }}%; width: {{ $x($a - $de) }}%"><em>{{ $t('linea.'.$k) }}</em></i>
                    @endforeach
                </div>
                @foreach ($datos['camas'] as $cama)
                    <div class="fila">
                        <span><span class="cama-larga">{{ $t('linea.cama', ['cama' => $cama]) }}</span><span class="cama-corta">{{ $cama }}</span></span>
                        <div class="pista">
                            @foreach ($datos['cambios'] as $c)
                                @continue($c['bed'] !== $cama || (! $sin && $c['fate'] === 'alert'))
                                <span class="{{ $sin ? 'campana' : 'punto' }}" style="left: {{ $x($c['min']) }}%" title="{{ A::hora($c['min']) }} {{ $t('signo.'.$c['p']) }}{{ $c['fate'] === 'alert' ? '' : ': '.$t('porque.'.$c['fate']) }}">@if ($sin){!! $figura['campana'] !!}@endif</span>
                            @endforeach
                            @if (! $sin)
                                @foreach ($datos['avisos'] as $a)
                                    @continue($a['bed'] !== $cama)
                                    {{-- Dos avisos seguidos de la misma cama se dibujan uno al lado del otro: encimados, uno no se podría tocar. --}}
                                    <a class="marca {{ $a['level'] }}" href="{{ $ruta(['aviso' => $a['id']]) }}#aviso" style="left: {{ $x($a['min']) }}%; margin-left: {{ 28 * $datos['seguidos'][$a['id']] - 15 }}px" title="{{ A::hora($a['min']) }} {{ $t('nivel.'.$a['level']) }}" aria-label="{{ $t('linea.cama', ['cama' => $cama]) }}, {{ A::hora($a['min']) }}, {{ $t('nivel.'.$a['level']) }}" @if ($a['id'] === $e['id']) aria-current="true" @endif>{!! $figura[$a['level']] !!}</a>
                                @endforeach
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
            <div class="fila horas" aria-hidden="true"><span></span><div class="pista">@for ($m = 0; $m <= $datos['minutos']; $m += 120)<span style="left: {{ $x($m) }}%">{{ A::hora($m) }}</span>@endfor</div></div>
        </div>
        <div class="leyenda">
            @if ($sin)
                <span><span style="color: var(--critical)">{!! $figura['campana'] !!}</span>{{ $t('linea.suena') }}</span>
            @else
                @foreach (['critical', 'warning', 'technical'] as $n)<span><span class="{{ $n }}">{!! $figura[$n] !!}</span>{{ $t('nivel.'.$n) }}</span>@endforeach
                <span><span class="punto"></span>{{ $t('linea.callado') }}</span>
            @endif
        </div>
    </section>

    <section id="aviso">
        <h2>{{ $t('aviso.titulo') }}: <span class="{{ $e['level'] }}">{{ $t('linea.cama', ['cama' => $e['bed']]) }}, {{ $t('nivel.'.$e['level']) }}</span></h2>
        <div class="historia">
            <ol class="pasos">
                <li><time>{{ A::hora($e['min']) }}</time><div>{{ $t('aviso.detecta', ['motivo' => $t('motivo.'.$e['why'])]) }}</div></li>
                @foreach ($e['pasos'] as $p)
                    <li class="{{ $p['tipo'] }}" data-prueba="paso-{{ $p['tipo'] }}"><time>{{ A::hora($p['min']) }}</time><div>@if (($s = (int) round(($p['min'] - $e['min']) * 60)) > 0)<span class="suave">{{ $t('aviso.segundos', ['s' => $s]) }}</span> @endif{{ $t('aviso.'.$p['tipo'], ['a' => $quienes($p['a'])]) }}</div></li>
                @endforeach
            </ol>
            <div>
                <strong>{{ $t(in_array('sent', array_column($e['calls'], 'result'), true) ? 'aviso.telefono' : 'aviso.telefono_no') }}</strong>
                <div class="telefono"><div class="globo"><b>{{ $t('linea.cama', ['cama' => $e['bed']]) }}</b><span>{{ $t('aviso.abrir') }}</span></div></div>
                <p class="suave">{{ $t('aviso.solo') }}</p>
                <p style="margin-top: 12px"><strong>{{ $t('aviso.dentro') }}</strong></p>
                <p data-prueba="texto">{{ $e['texto'] }}</p>
                <p class="suave">{{ $t($e['by'] === 'ai' ? 'aviso.ia' : 'aviso.regla') }}</p>
            </div>
        </div>
    </section>

    <section>
        <h2>{{ $t('porque.titulo') }}</h2>
        <p class="suave">{{ $t('porque.ayuda') }}</p>
        @foreach ($datos['porque'] as $k => $n)
            <div class="barra"><span>{{ $t('porque.'.$k) }}</span><div><i style="width: {{ round($n / $tope * 85) }}%"></i><strong>{{ $n }}</strong></div></div>
        @endforeach
    </section>

    <section>
        <h2>{{ $t('fallas.titulo') }}</h2>
        <div class="fichas" style="margin-top: 8px">
            @foreach (['ia', 'mensajeria', 'reinicio'] as $f)
                <div><h3>{{ $t('fallas.'.$f) }}</h3><p>{{ $t('fallas.'.$f.'_texto', ['s' => $datos['reglas']['ai_timeout_seconds']]) }}</p></div>
            @endforeach
        </div>
    </section>

    <section>
        <h2>{{ $t('externo.titulo') }}</h2>
        <p class="suave">{{ $t('externo.ayuda') }}</p>
        <ol class="pasos" style="margin-top: 12px">
            @foreach ($datos['enlaces'] as $l)
                <li class="{{ $l['result'] === 'shown' ? 'acude' : ($l['result'] === 'shared' ? '' : 'fallo') }}"><time>{{ A::hora($l['min']) }}</time><div>{{ $t('externo.'.$l['result'], ['a' => $quienes([$l['by']])]) }}</div></li>
            @endforeach
        </ol>
    </section>

    <section>
        <h2>{{ $t('medido.titulo') }}</h2>
        <p class="suave">{{ $t('medido.ayuda', ['equipo' => __('demo_soluciones.equipo', [], $idioma)]) }}</p>
        <div class="cifras">
            @foreach (['critical_to_phone', 'critical_to_phone_ai_stuck', 'critical_to_board_messenger_down'] as $k)
                <div><b style="font-size: clamp(1.2rem, 4.5vw, 1.8rem)">{{ round($datos['latencia'][$k]['p50_ms']) }} / {{ round($datos['latencia'][$k]['p95_ms']) }} {{ $t('medido.ms') }}</b><span>{{ $t('medido.'.$k) }}<br>{{ $t('medido.veces', ['n' => $datos['latencia'][$k]['times']]) }}</span></div>
            @endforeach
        </div>
    </section>

    <section>
        <h2>{{ $t('reglas.titulo') }}</h2>
        <p class="aviso-mal" style="padding-left: 10px"><strong>{{ $t('reglas.ayuda') }}</strong></p>
        <table class="tabla">
            <thead><tr><th>{{ $t('reglas.signo') }}</th><th>{{ $t('reglas.aviso') }}</th><th>{{ $t('reglas.critico') }}</th></tr></thead>
            <tbody>
                @foreach ($datos['reglas']['limits'] as $signo => $l)
                    <tr><td class="ancha" data-t="{{ $t('reglas.signo') }}">{{ $t('signo.'.$signo) }}</td>
                        @foreach (['warn' => 'aviso', 'critical' => 'critico'] as $k => $columna)
                            <td data-t="{{ $t('reglas.'.$columna) }}">{{ $t('reglas.menor', ['n' => $l[$k][0]]) }}@if ($signo !== 'spo2'){{ $t('reglas.o') }}{{ $t('reglas.mayor', ['n' => $l[$k][1]]) }}@endif</td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
        <p style="margin-top: 12px" data-prueba="cuando">{{ $t('reglas.cuando', ['sostenido' => $r['sustained_seconds'] / 60, 'veces' => $r['repeats']['times'], 'ventana' => $r['repeats']['within_seconds'] / 60, 'sensor' => $r['sensor_off_seconds'] / 60]) }}</p>
    </section>

    <section>
        <h2>{{ $t('limites.titulo') }}</h2>
        <ul>@foreach (__('demo_solucion_avisos.limites.lista', [], $idioma) as $l)<li>{{ $l }}</li>@endforeach</ul>
    </section>
@endsection

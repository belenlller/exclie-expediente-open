{{-- Una sola captura y fin de mes (SolucionCobros). Lo grabado viene de corrida.json; la tabla de decisión se recalcula por GET. --}}
@extends('demo-japon.soluciones.marco')
@php
    $t = fn (string $k, array $d = []): string => (string) __('demo_solucion_cobros.'.$k, $d, $idioma);
    $yen = fn (int $n): string => '¥'.number_format($n);
    $seg = fn (float $ms, int $decimales = 1): string => number_format($ms / 1000, $decimales);
    $c = $datos['corrida'];
    $dia = $c['capture'];
    $meses = $c['months'];
    $mayor = $meses['ten_times'];
    $elegido = $datos['elegido'];
    $ruta = fn (array $q = []): string => route('demo-japon.solucion', ['solucion' => $clave, 'idioma' => $idioma, ...$q], false);
    $folio = fn (array $s): string => collect($s['steps'])->firstWhere('event', 'issued')['detail'];
    $paso = fn (array $e): string => $t('paso.'.$e['event'], ['detalle' => $e['event'] === 'refund' ? $yen((int) $e['detail']) : $e['detail']]);
    $tono = ['no_answer' => 'mal', 'rejected' => 'mal', 'cancelled' => 'mal', 'found' => 'bien', 'issued' => 'bien', 'void' => 'bien'];
    $dims = $datos['tabla']->tabla['dimensions'];
    $clases = ['patient_now' => 'hoy', 'client_now' => 'hoy', 'client_monthly' => 'mes', 'split' => 'hoy mes'];
@endphp
@push('estilos')
<style>
    :root { --hoy: #257de0; --mes: #f47230; } @media (prefers-color-scheme: dark) { :root { --hoy: #338ced; --mes: #e76624; } }
    h3 { font-size: 1rem; margin: 0 0 6px; line-height: 1.5; }
    .carril { margin-top: 16px; } .pasos { list-style: none; margin: 0; padding: 0; display: grid; grid-template-columns: repeat(4, 1fr); gap: 26px; }
    .pasos li { position: relative; margin: 0; padding: 12px; border: 1px solid var(--linea); border-top: 4px solid var(--c); border-radius: 10px; } .pasos strong { display: block; font-size: 1.3rem; line-height: 1.4; }
    .pasos li + li::before { content: '→'; position: absolute; left: -22px; top: 50%; transform: translateY(-50%); color: var(--suave); font-size: 1.1rem; } .unica { font-size: .8rem; font-weight: 600; color: var(--acento); }
    .tres { display: grid; gap: 14px; grid-template-columns: repeat(3, 1fr); } .caja { border: 1px solid var(--linea); border-radius: 10px; padding: 14px; display: flex; flex-direction: column; }
    .linea { list-style: none; padding: 0; margin: 10px 0 14px; } .linea li { position: relative; padding: 0 0 10px 22px; margin: 0; line-height: 1.45; } .linea li::before { content: ''; position: absolute; left: 3px; top: 6px; width: 10px; height: 10px; border-radius: 50%; background: var(--p, var(--suave)); }
    .linea li:not(:last-child)::after { content: ''; position: absolute; left: 7px; top: 18px; bottom: -4px; width: 2px; background: var(--linea); } .linea .mal { --p: var(--mal); } .linea .bien { --p: var(--bien); } .vigentes { margin-top: auto; font-weight: 700; }
    .tipos { display: grid; grid-template-columns: repeat(4, 1fr); gap: 12px; margin: 12px 0; } .casillas { display: grid; grid-template-columns: repeat(3, 1fr); gap: 4px; } .casillas .rotulo { grid-column: 1 / -1; font-size: .8rem; color: var(--suave); margin-top: 4px; }
    .casilla { display: block; min-height: 66px; padding: 6px 4px; border: 1px solid var(--linea); border-radius: 8px; font-size: .78rem; line-height: 1.35; text-decoration: none; color: var(--texto); } .casilla b { display: block; font-size: .76rem; }
    .casilla.hoy { border-bottom: 5px solid var(--hoy); } .casilla.mes { border-bottom: 5px solid var(--mes); } .casilla.hoy.mes { border-left: 5px solid var(--hoy); } .casilla.nada { color: var(--suave); border-style: dashed; } .casilla[aria-current] { outline: 3px solid var(--acento); outline-offset: 1px; }
    .elegida { display: flex; flex-wrap: wrap; gap: 10px 20px; align-items: center; border-top: 1px solid var(--linea); padding-top: 14px; } .elegida input { font: inherit; width: 8em; padding: 6px 8px; background: var(--fondo); color: var(--texto); border: 1px solid var(--linea); border-radius: 6px; }
    .barra { display: flex; gap: 2px; height: 20px; margin: 12px 0 6px; } .barra i { border-radius: 4px; min-width: 3px; } .de-hoy { background: var(--hoy); } .de-mes { background: var(--mes); } .resto { background: var(--linea); }
    .leyenda { display: flex; flex-wrap: wrap; gap: 4px 20px; } .leyenda span::before { content: ''; display: inline-block; width: 11px; height: 11px; border-radius: 3px; margin-right: 6px; background: var(--c); }
    .totales { display: grid; grid-template-columns: 1fr auto 1fr auto 1fr; gap: 10px; align-items: center; text-align: center; margin: 12px 0 20px; } .totales strong { display: block; font-size: 1.45rem; line-height: 1.4; } .totales > b { font-size: 1.5rem; color: var(--bien); }
    .dos { display: grid; grid-template-columns: 1fr 1fr; gap: 14px 24px; margin-bottom: 20px; } .medida { margin: 8px 0; } .medida p { margin: 0; display: flex; justify-content: space-between; gap: 10px; font-size: .92rem; } .medida i { display: block; height: 12px; background: var(--hoy); border-radius: 0 4px 4px 0; min-width: 3px; }
    @media (max-width: 860px) { .tipos { grid-template-columns: 1fr 1fr; } .tres { grid-template-columns: 1fr; } }
    @media (max-width: 640px) { .pasos { grid-template-columns: 1fr 1fr; gap: 10px 22px; } .pasos li:nth-child(3)::before { content: none; } .pasos strong { font-size: 1.1rem; } .tipos, .dos, .totales { grid-template-columns: 1fr; } .totales { gap: 0; } .totales > b { line-height: 1.2; } }
</style>
@endpush
@section('titulo_solucion', $t('titulo'))
@section('solucion')
    <p>{{ $t('intro') }}</p>
    <section style="margin-top: 16px" data-prueba="dia">
        <h2>{{ $t('dia.titulo') }}</h2>
        @foreach (['private' => ['privado', 'hoy'], 'tender' => ['licitacion', 'mes']] as $quien => [$rotulo, $color])
            <div class="carril" style="--c: var(--{{ $color }})">
                <h3>{{ $t('dia.'.$rotulo) }}</h3>
                <ol class="pasos">
                    <li>{{ $t('dia.estudio') }}<strong>✓</strong><span class="unica">{{ $t('dia.una_vez') }}</span></li>
                    <li>{{ $t('dia.cargo') }}<strong>{{ $yen($dia[$quien]['total']) }}</strong></li>
                    @if ($quien === 'private')
                        <li>{{ $t('dia.factura') }}<strong>{{ $folio($dia[$quien]) }}</strong></li>
                        <li>{{ $t('dia.expediente') }}<strong>✓</strong></li>
                    @else
                        <li>{{ $t('dia.lista') }}<strong>+1</strong></li>
                        <li>{{ $t('dia.fin_de_mes') }}<strong>{{ $mayor['month'] }}</strong></li>
                    @endif
                </ol>
            </div>
        @endforeach
    </section>

    <section data-prueba="fallas">
        <h2>{{ $t('fallas.titulo') }}</h2>
        <div class="tres">
            @foreach (['silent', 'rejected', 'cancelled'] as $falla)
                <div class="caja">
                    <h3>{{ $t('fallas.'.$falla) }}</h3>
                    <p class="suave">{{ $t('fallas.'.$falla.'_texto') }}</p>
                    <ol class="linea">@foreach ($dia[$falla]['steps'] as $e)<li class="{{ $tono[$e['event']] ?? '' }}">{{ $paso($e) }}</li>@endforeach</ol>
                    <p class="vigentes">{{ $t('fallas.vigentes', ['n' => $dia[$falla]['live']]) }}</p>
                </div>
            @endforeach
        </div>
    </section>

    <section id="tabla">
        <h2>{{ $t('tabla.titulo') }}</h2>
        <p>{{ $t('tabla.ayuda') }}</p>
        <div class="tipos">
            @foreach ($dims['client_type'] as $cliente)
                <div>
                    <h3>{{ $t('cliente.'.$cliente) }}</h3>
                    <div class="casillas">
                        @foreach ($dims['moment'] as $momento)
                            <span class="rotulo">{{ $t('momento.'.$momento) }}</span>
                            @foreach ($dims['payer'] as $paga)
                                @php
                                    $r = $datos['tabla']->regla($cliente, $momento, $paga);
                                    $caso = ['cliente' => $cliente, 'momento' => $momento, 'paga' => $paga];
                                @endphp
                                <a class="casilla {{ $r === null ? 'nada' : $clases[$r['action']] }}" href="{{ $ruta($caso + ['importe' => $datos['importe']]) }}#tabla" @if ($caso == $elegido) aria-current="true" @endif>{{ $t('paga.'.$paga) }}<b>{{ $r === null ? $t('tabla.sin_regla') : $t('accion.'.$r['action']) }}</b></a>
                            @endforeach
                        @endforeach
                    </div>
                </div>
            @endforeach
        </div>
        <form class="elegida" method="get" action="{{ $ruta() }}#tabla">
            <strong>{{ $t('cliente.'.$elegido['cliente']) }} ＋ {{ $t('momento.'.$elegido['momento']) }} ＋ {{ $t('paga.'.$elegido['paga']) }}</strong>
            @foreach ($elegido as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
            <label>{{ $t('tabla.importe') }} <input type="number" inputmode="numeric" name="importe" min="1" max="{{ \App\Domain\Demo\Soluciones\Cobros\SolucionCobros::IMPORTE_MAXIMO }}" step="1" value="{{ $datos['importe'] }}"></label>
            <button class="boton">{{ $t('tabla.ver') }}</button>
        </form>
        @if ($datos['reparto'] === null)
            <p class="mal" data-prueba="detenido">✕ {{ $t('tabla.detenido') }}</p>
        @else
            <div class="barra" aria-hidden="true">@foreach (['de-hoy', 'de-mes'] as $i => $parte)@if ($datos['reparto'][$i] > 0)<i class="{{ $parte }}" style="flex: {{ $datos['reparto'][$i] }}"></i>@endif @endforeach</div>
            <p class="leyenda" data-prueba="reparto"><span style="--c: var(--hoy)">{{ $t('tabla.hoy') }} <strong>{{ $yen($datos['reparto'][0]) }}</strong></span><span style="--c: var(--mes)">{{ $t('tabla.mes') }} <strong>{{ $yen($datos['reparto'][1]) }}</strong></span></p>
            <p class="suave">{{ $t('tabla.suma', ['pct' => $c['table']['example']['patient_pct']]) }}</p>
        @endif
        <p class="suave">{{ $t('tabla.pruebas') }}</p>
    </section>

    <section data-prueba="mes">
        <h2>{{ $t('mes.titulo') }}</h2>
        <p class="bien">✓ {{ $t('mes.cuadra', ['n' => number_format($mayor['studies'])]) }}</p>
        <div class="totales">
            <div>{{ $t('mes.hecho') }}<strong>{{ $yen($mayor['done']) }}</strong></div><b>＝</b>
            <div>{{ $t('mes.cargado') }}<strong>{{ $yen($mayor['charged']) }}</strong></div><b>＝</b>
            <div>{{ $t('mes.facturado') }}<strong>{{ $yen($mayor['invoiced']) }}</strong></div>
        </div>
        <div class="dos">
            @foreach (['tiempo' => 'ms', 'memoria' => 'peak_mb'] as $rotulo => $k)
                <div>
                    <h3>{{ $t('mes.'.$rotulo) }}</h3>
                    @foreach ([$meses['normal'], $mayor] as $m)
                        <div class="medida"><p><span>{{ $t('mes.estudios', ['n' => number_format($m['studies'])]) }}</span><strong>{{ $k === 'ms' ? $t('mes.segundos', ['s' => $seg($m['ms']), 'p' => $seg($m['ms_max'])]) : number_format($m[$k], 1).' MB' }}</strong></p><i style="width: {{ round(100 * $m[$k] / max($meses['normal'][$k], $mayor[$k]), 1) }}%"></i></div>
                    @endforeach
                </div>
            @endforeach
        </div>
        @php
            $corte = $meses['cut'];
            $caja = $meses['cash_desk'];
            $en = $c['measured_on'];
        @endphp
        <div class="dos">
            <div class="caja"><h3>{{ $t('mes.corte') }}</h3><div class="barra" aria-hidden="true"><i class="de-hoy" style="flex: {{ $corte['saved_before_cut'] }}"></i><i class="resto" style="flex: {{ $corte['studies'] - $corte['saved_before_cut'] }}"></i></div><p>{{ $t('mes.corte_texto', ['guardados' => number_format($corte['saved_before_cut'])]) }}</p></div>
            <div class="caja"><h3>{{ $t('mes.caja') }}</h3><p>{{ $t('mes.caja_texto', ['n' => $caja['charged_during']]) }}</p><p class="suave">{{ $t('mes.caja_espera', ['t' => $seg($caja['typical_ms'], 2), 'p' => $seg($caja['longest_ms'], 2), 's' => $seg($caja['alone_ms'], 2)]) }}</p></div>
            <div class="caja"><h3>{{ $t('mes.tarifa') }}</h3><p>{{ $t('mes.tarifa_texto', ['n' => number_format($meses['new_prices']['studies'])]) }}</p></div>
            <div class="caja"><h3>{{ $t('mes.detenido') }}</h3><p>{{ $t('mes.detenido_texto') }}</p></div>
        </div>
        <p class="suave">{{ $t('mes.medido', ['equipo' => __('demo_soluciones.equipo', [], $idioma), 'ram' => $en['memory_gb'], 'php' => $en['php'], 'sqlite' => $en['sqlite'], 'fecha' => $en['date'], 'corridas' => $mayor['runs'], 'mensuales' => $corte['monthly_invoices']]) }}</p>
    </section>
    <p><a class="boton" href="{{ route('demo-japon.solucion', ['solucion' => 'conciliacion', 'idioma' => $idioma], false) }}">{{ $t('conciliar') }}</a></p>
    <section class="aviso" style="margin-top: 14px"><p>{{ $t('simulado') }}</p></section>
@endsection

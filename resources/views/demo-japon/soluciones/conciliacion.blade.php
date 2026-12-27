{{-- Conciliación de cobros por dependencia (SolucionConciliacion). El formulario va por GET: cada envío recalcula todo. --}}
@extends('demo-japon.soluciones.marco')
@php
    $t = fn (string $k, array $d = []): string => (string) __('demo_solucion_conciliacion.'.$k, $d, $idioma);
    $yen = fn (float|int $n): string => ($n < 0 ? '-' : '').'¥'.number_format(abs($n));
    $clase = fn (float|int $n): string => $n == 0 ? '' : 'mal';
    $ruta = fn (array $q = []): string => route('demo-japon.solucion', ['solucion' => $clave, 'idioma' => $idioma, ...$q], false);
    $totales = $datos['corte']['totales'];
    $montos = ['precio', 'cobrado', 'por_cobrar', 'diferencia'];
    $campos = ['parcial' => 'pago_parcial', 'alterado' => 'importe_alterado'];
    $topes = ['pago_parcial' => \App\Domain\Demo\Soluciones\Conciliacion\SolucionConciliacion::PARCIAL_MAXIMO, 'importe_alterado' => \App\Domain\Demo\Soluciones\Conciliacion\SolucionConciliacion::ALTERADO_MAXIMO];
    $casos = \App\Domain\Demo\Soluciones\Conciliacion\CasosFicticios::ESCENARIOS;
@endphp
@push('estilos')
<style>
    .caso { border-top: 1px solid var(--linea); padding: 10px 0; } .caso label { display: flex; gap: 10px; align-items: flex-start; } .caso input[type=checkbox] { width: 20px; height: 20px; margin-top: 4px; flex: none; accent-color: var(--acento); }
    .dato { display: block !important; padding-left: 30px; font-size: .92rem; } .dato input { font: inherit; width: 8em; margin-left: 8px; padding: 4px 8px; background: var(--fondo); color: var(--texto); border: 1px solid var(--linea); border-radius: 6px; }
    .acciones { display: flex; flex-wrap: wrap; gap: 14px; align-items: center; margin-top: 12px; } .grande { font-size: 1.15rem; } .estudio td { background: transparent; }
    :root { --cobrado: #257de0; --pendiente: #f47230; } @media (prefers-color-scheme: dark) { :root { --cobrado: #338ced; --pendiente: #e76624; } }
    .dep { margin: 14px 0; } .dep p { margin: 0; display: flex; flex-wrap: wrap; justify-content: space-between; gap: 0 14px; } .barra { display: flex; gap: 2px; height: 20px; margin: 4px 0; } .barra i { border-radius: 4px; min-width: 3px; }
    .leyenda span { margin-right: 18px; } .leyenda span::before { content: ''; display: inline-block; width: 11px; height: 11px; border-radius: 3px; margin-right: 6px; background: var(--c); }
    details { background: var(--hoja); border: 1px solid var(--linea); border-radius: 12px; padding: 14px 20px; margin: 0 0 14px; } summary { cursor: pointer; font-weight: 600; } details section { border: 0; padding: 14px 0 0; margin: 0; }
</style>
@endpush
@section('titulo_solucion', $t('titulo'))
@section('solucion')
    <p>{{ $t('problema') }}</p>
    <p class="suave">{{ $t('no_oficial') }}</p>

    <section style="margin-top: 18px">
        <h2>{{ $t('casos.titulo') }}</h2>
        <p class="suave">{{ $t('casos.ayuda') }}</p>
        <form method="get" action="{{ $ruta() }}#resultado">
            @foreach ($casos as $caso)
                <div class="caso">
                    <label><input type="checkbox" name="{{ $caso }}" value="1" @checked(in_array($caso, $datos['escenarios'], true))><span>{{ $t('casos.'.$caso) }}</span></label>
                    @isset($campos[$caso])
                        <label class="dato">{{ $t('casos.'.$campos[$caso]) }}<input type="number" inputmode="numeric" name="{{ $campos[$caso] }}" min="0" max="{{ $topes[$campos[$caso]] }}" step="1" value="{{ $datos['valores'][$campos[$caso]] }}"></label>
                    @endisset
                </div>
            @endforeach
            <div class="caso"><label class="dato" style="padding-left: 0">{{ $t('casos.tasa') }}<input type="number" inputmode="numeric" name="tasa" min="0" max="{{ \App\Domain\Demo\Soluciones\Conciliacion\SolucionConciliacion::TASA_MAXIMA }}" step="1" value="{{ $datos['valores']['tasa'] }}"></label></div>
            <div class="acciones">
                <button class="boton">{{ $t('casos.calcular') }}</button>
                <a href="{{ $ruta(array_fill_keys($casos, 1)) }}#resultado">{{ $t('casos.todos') }}</a>
                <a href="{{ $ruta() }}">{{ $t('casos.limpiar') }}</a>
            </div>
        </form>
    </section>

    <section id="resultado">
        <h2>{{ $t('corte.titulo') }}</h2>
        <p class="grande {{ $totales['cuadra'] ? 'bien' : 'mal' }}" data-prueba="cuadra">{{ $totales['cuadra'] ? '✓' : '✕' }} {{ $t($totales['cuadra'] ? 'corte.cuadra' : 'corte.no_cuadra') }}</p>
        <p>{{ $t($totales['cuadra'] ? 'corte.formula' : 'corte.formula_no', ['pagado' => $yen($totales['pagado']), 'cobrado' => $yen($totales['cobrado']), 'no_cobrado' => $yen($totales['no_cobrado']), 'diferencia' => $yen($totales['diferencia'])]) }}</p>
        <table class="tabla">
            <thead><tr><th>{{ $t('corte.concepto') }}</th><th class="num">{{ $t('corte.al_cerrar') }}</th><th class="num">{{ $t('corte.ahora') }}</th></tr></thead>
            <tbody>
                @foreach ($datos['al_cerrar'] as $k => $antes)
                    @php $f = fn ($n) => $k === 'cobros' ? $n : $yen($n); @endphp
                    <tr @class(['con-mal' => $antes != $totales[$k]])><td class="ancha" data-t="{{ $t('corte.concepto') }}">{{ $t('corte.'.$k) }}</td><td class="num" data-t="{{ $t('corte.al_cerrar') }}">{{ $f($antes) }}</td><td class="num {{ $antes != $totales[$k] ? 'mal' : '' }}" data-t="{{ $t('corte.ahora') }}">{{ $f($totales[$k]) }}</td></tr>
                @endforeach
            </tbody>
        </table>
        <p>{{ $t('corte.pendientes', ['cuantos' => count($datos['corte']['pendientes']), 'total' => $yen($totales['pendientes'])]) }}</p>
        <p>{{ $t('corte.cancelados', ['cuantos' => $totales['cancelados'], 'total' => $yen($totales['cancelado'])]) }}</p>
    </section>

    <section @class(['aviso-mal' => $datos['revisar'] !== []])>
        <h2>{{ $t('revisar.titulo') }}</h2>
        @if ($datos['revisar'] === [])
            <p>{{ $t('revisar.nada') }}</p>
        @else
            <ul>
                @foreach ($datos['revisar'] as $r)
                    @php [$cajero, $fecha] = [...explode('|', $r['referencia']), '']; @endphp
                    <li data-prueba="{{ $r['tipo'] }}">{{ $t('revisar.'.$r['tipo'], ['referencia' => $r['referencia'], 'cajero' => $cajero, 'fecha' => $fecha, 'diferencia' => $yen($r['diferencia'] ?? 0), 'campos' => implode($idioma === 'ja' ? '、' : ', ', array_map(fn ($c) => $t('corte.'.$c), $r['campos']))]) }}</li>
                @endforeach
            </ul>
        @endif
    </section>

    <section data-prueba="grafica">
        <h2>{{ $t('grafica') }}</h2>
        <p class="leyenda"><span style="--c: var(--cobrado)">{{ $t('columna.cobrado') }}</span><span style="--c: var(--pendiente)">{{ $t('columna.por_cobrar') }}</span></p>
        @php $mayor = max(1, ...array_map(fn ($d) => $d['cobrado'] + $d['por_cobrar'], $datos['conciliacion']['dependencias'])); @endphp
        @foreach ($datos['conciliacion']['dependencias'] as $d)
            <div class="dep">
                <p><strong>{{ $t('dependencia.'.$d['dependencia']) }}</strong><span>{{ $t('columna.cobrado') }} {{ $yen($d['cobrado']) }} ／ {{ $t('columna.por_cobrar') }} {{ $yen($d['por_cobrar']) }}</span></p>
                <div class="barra" aria-hidden="true" style="width: {{ round(100 * ($d['cobrado'] + $d['por_cobrar']) / $mayor, 1) }}%">@foreach (['cobrado' => 'cobrado', 'por_cobrar' => 'pendiente'] as $k => $color)@if ($d[$k] > 0)<i style="flex: {{ $d[$k] }}; background: var(--{{ $color }})"></i>@endif @endforeach</div>
                @if ($d['dependencia'] === 'publico')<p class="suave">{{ $t('sin_tercero') }}</p>@endif
                @if ($d['diferencia'] != 0)<p class="mal">✕ {{ $t('columna.diferencia') }} {{ $yen($d['diferencia']) }}</p>@endif
            </div>
        @endforeach
    </section>

    <details>
        <summary>{{ $t('ver_tablas') }}</summary>
    <section>
        <h2>{{ $t('resumen_dep') }}</h2>
        <table class="tabla">
            <thead><tr><th>{{ $t('columna.dependencia') }}</th><th class="num">{{ $t('columna.estudios') }}</th>@foreach ($montos as $m)<th class="num">{{ $t('columna.'.$m) }}</th>@endforeach</tr></thead>
            <tbody>
                @foreach ($datos['conciliacion']['dependencias'] as $d)
                    <tr @class(['con-mal' => $d['diferencia'] != 0])><td class="ancha" data-t="{{ $t('columna.dependencia') }}">{{ $t('dependencia.'.$d['dependencia']) }}</td><td class="num" data-t="{{ $t('columna.estudios') }}">{{ $d['estudios'] }}</td>@foreach ($montos as $m)<td class="num {{ $m === 'diferencia' ? $clase($d[$m]) : '' }}" data-t="{{ $t('columna.'.$m) }}">{{ $yen($d[$m]) }}</td>@endforeach</tr>
                @endforeach
            </tbody>
            @php $s = $datos['conciliacion']['totales']; @endphp
            <tfoot><tr><td class="ancha" data-t="">{{ $t('columna.total') }}</td><td class="num" data-t="{{ $t('columna.estudios') }}">{{ $s['estudios'] }}</td>@foreach ($montos as $m)<td class="num {{ $m === 'diferencia' ? $clase($s[$m]) : '' }}" data-t="{{ $t('columna.'.$m) }}">{{ $yen($s[$m]) }}</td>@endforeach</tr></tfoot>
        </table>
    </section>

    <section>
        <h2>{{ $t('detalle') }}</h2>
        <table class="tabla">
            <thead><tr><th>{{ $t('columna.estudio') }}</th><th>{{ $t('columna.dependencia') }}</th><th>{{ $t('columna.servicio') }}</th><th class="num">{{ $t('columna.precio') }}</th><th class="num">{{ $t('columna.cobrado') }}</th><th class="num">{{ $t('columna.por_cobrar') }}</th><th>{{ $t('columna.regla') }}</th></tr></thead>
            <tbody>
                @foreach ($datos['conciliacion']['estudios'] as $e)
                    @foreach ($e['renglones'] as $r)
                        <tr @class(['con-mal' => $e['diferencia'] != 0])>
                            <td data-t="{{ $t('columna.estudio') }}">{{ $e['id'] }}</td><td data-t="{{ $t('columna.dependencia') }}">{{ $t('dependencia.'.$e['dependencia']) }}</td><td data-t="{{ $t('columna.servicio') }}">{{ $t('servicio.'.$r['servicio']) }}</td>
                            <td class="num" data-t="{{ $t('columna.precio') }}">{{ $yen($r['precio']) }}</td><td class="num" data-t="{{ $t('columna.cobrado') }}">{{ $yen($r['cobrado']) }}</td><td class="num" data-t="{{ $t('columna.por_cobrar') }}">{{ $yen($r['por_cobrar']) }}</td>
                            <td class="ancha" data-t="{{ $t('columna.regla') }}"><span>{{ $t('regla.'.$e['regla'], ['cobros' => implode(', ', $e['cobros'])]) }}@if ($e['parte'] !== null){{ $idioma === 'ja' ? '。' : '; ' }}{{ $t('regla.parte', ['parte' => number_format($e['parte'] * 100, 1)]) }}@endif</span></td>
                        </tr>
                    @endforeach
                @endforeach
            </tbody>
        </table>
    </section>

    <section>
        <h2>{{ $t('honorarios.titulo') }}</h2>
        <p class="suave">{{ $t('honorarios.ayuda') }}</p>
        <table class="tabla">
            <thead><tr><th>{{ $t('columna.estudio') }}</th><th>{{ $t('columna.servicio') }}</th><th>{{ $t('columna.dependencia') }}</th><th class="num">{{ $t('columna.precio_sin') }}</th><th>{{ $t('honorarios.medico') }}</th><th>{{ $t('honorarios.tecnico') }}</th></tr></thead>
            <tbody>
                @foreach ($datos['honorarios'] as $h)
                    <tr>
                        <td data-t="{{ $t('columna.estudio') }}">{{ $h['estudio'] }}</td><td data-t="{{ $t('columna.servicio') }}">{{ $t('servicio.'.$h['servicio']) }}</td><td data-t="{{ $t('columna.dependencia') }}">{{ $t('dependencia.'.$h['dependencia']) }}</td><td class="num" data-t="{{ $t('columna.precio_sin') }}">{{ $yen($h['precio']) }}</td>
                        @foreach (['medico', 'tecnico'] as $quien)
                            <td data-t="{{ $t('honorarios.'.$quien) }}"><span><strong>{{ $yen($h[$quien]['importe']) }}</strong><br><span class="suave">{{ $h[$quien]['regla']['id'] }}{{ $idioma === 'ja' ? '：' : ': ' }}{{ $t('honorarios.nivel.'.$h[$quien]['nivel']) }}{{ $idioma === 'ja' ? '、' : ', ' }}{{ $h[$quien]['regla']['tipo'] === 'fijo' ? $t('honorarios.fijo') : $h[$quien]['regla']['valor'].'%' }}</span></span></td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </section>
    </details>
@endsection

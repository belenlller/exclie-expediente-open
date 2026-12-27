{{--
  «IA sin esperas» (SolucionIaSinEsperas): dos vistas, cada una con sus casos. Sin scripts: las barras y el texto se repiten con
  animaciones CSS que duran lo que duró la corrida grabada; con «reducir movimiento» sale todo quieto. Los botones van por GET.
--}}
@extends('demo-japon.soluciones.marco')
@php
    $t = fn (string $k, array $d = []): string => (string) __('demo_solucion_ia_sin_esperas.'.$k, $d, $idioma);
    $ruta = fn (array $q = []): string => route('demo-japon.solucion', ['solucion' => $clave, 'idioma' => $idioma, ...array_filter($q, fn ($v) => $v !== null)], false);
    $n = fn (float $s): string => number_format($s, $s < 10 ? 2 : 1);
    $vista = $datos['vista'];
    $caso = $datos['caso'];
@endphp
@push('estilos')
<style>
    :root { --duda: #855300; --duda-fondo: #fdf3dc; --bien-fondo: #e4f3ee; --espera: #c9ced4; } @media (prefers-color-scheme: dark) { :root { --duda: #f2c46d; --duda-fondo: #372c14; --bien-fondo: #17332c; --espera: #47515b; } }
    .vistas { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin: 14px 0; } .vistas a { border: 2px solid var(--linea); border-radius: 12px; background: var(--hoja); padding: 12px 16px; text-decoration: none; font-weight: 600; line-height: 1.45; color: var(--texto); } .vistas [aria-current] { border-color: var(--acento); color: var(--acento); }
    .casos { gap: 6px 18px; margin: 0 0 16px; } .casos a { padding: 4px 0; text-decoration: none; border-bottom: 2px solid transparent; } .casos [aria-current] { color: var(--texto); font-weight: 600; border-color: var(--acento); }
    .globo { background: var(--fondo); border: 1px solid var(--linea); border-radius: 14px 14px 14px 4px; padding: 10px 16px; margin: 0 0 14px; }
    .carril { margin: 0 0 18px; } .carril .nombre { font-weight: 600; line-height: 1.45; } .carril .cifras { display: flex; flex-wrap: wrap; gap: 0 18px; font-size: .92rem; color: var(--suave); } .carril .cifras b { font-size: 1.5rem; line-height: 1.3; color: var(--texto); font-variant-numeric: tabular-nums; } .carril.mejor .cifras b:first-of-type { color: var(--bien); }
    .pista { display: flex; height: 20px; margin-top: 4px; } .pista i { display: block; height: 100%; transform-origin: left; } .pista .esperando { background: var(--espera); border-radius: 4px 0 0 4px; } .pista .escribiendo { background: var(--acento); border-radius: 0 4px 4px 0; margin-left: 2px; }
    .leyenda { display: flex; flex-wrap: wrap; gap: 6px 18px; font-size: .88rem; color: var(--suave); } .leyenda i { display: inline-block; width: 14px; height: 14px; border-radius: 3px; margin-right: 6px; vertical-align: -2px; }
    .par { display: grid; gap: 14px; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); align-items: start; } .par section { margin: 0; } .respuesta { white-space: pre-line; overflow-wrap: anywhere; min-height: 6em; }
    .sello { display: inline-block; border-radius: 999px; padding: 1px 12px; font-size: .85rem; font-weight: 600; background: var(--bien-fondo); color: var(--bien); } .sello.no { background: var(--mal-fondo); color: var(--mal); } .sello.duda { background: var(--duda-fondo); color: var(--duda); }
    details { margin-top: 10px; } summary { cursor: pointer; color: var(--acento); } blockquote { margin: 6px 0; padding: 4px 12px; border-left: 3px solid var(--linea); overflow-wrap: anywhere; } blockquote small { display: block; color: var(--suave); }
    .gigante { font-size: 2.6rem; font-weight: 700; line-height: 1.25; color: var(--bien); font-variant-numeric: tabular-nums; }
    .pasos { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 10px; margin: 14px 0; padding: 0; list-style: none; counter-reset: p; } .pasos li { margin: 0; background: var(--hoja); border: 1px solid var(--linea); border-radius: 12px; padding: 10px 14px; line-height: 1.45; counter-increment: p; } .pasos li::before { content: counter(p); display: block; font-weight: 700; color: var(--acento); } .pasos s { color: var(--suave); font-size: .85rem; margin-right: .5em; white-space: nowrap; }
    .elegir { display: flex; flex-wrap: wrap; gap: 10px 16px; align-items: end; } .elegir label { font-size: .88rem; color: var(--suave); } .elegir select, .elegir input { display: block; font: inherit; color: var(--texto); background: var(--fondo); border: 1px solid var(--linea); border-radius: 8px; padding: 6px 10px; max-width: 100%; } .elegir input { width: 7em; }
    .marca { display: inline-grid; place-items: center; width: 26px; height: 26px; border-radius: 50%; font-weight: 700; font-size: .95rem; line-height: 1; flex: none; } .marca.met { background: var(--bien); color: var(--hoja); } .marca.not_met { background: var(--mal); color: var(--hoja); } .marca.to_confirm { background: var(--duda-fondo); color: var(--duda); border: 2px dashed var(--duda); }
    .renglon { display: grid; grid-template-columns: minmax(0, 1fr) 90px 60px 230px; gap: 6px 18px; align-items: center; padding: 10px 0; border-top: 1px solid var(--linea); color: var(--texto); text-decoration: none; } .renglon:first-of-type { border-top: 0; } .renglon.elegido { background: var(--fondo); box-shadow: 0 0 0 8px var(--fondo); border-radius: 4px; } .renglon .marcas { display: flex; gap: 5px; } .renglon small, .encabezado { color: var(--suave); font-size: .8rem; } .encabezado { padding: 0 0 6px; } .renglon .sello { justify-self: end; }
    .requisito { display: grid; grid-template-columns: 26px minmax(0, 1fr); gap: 4px 12px; padding: 12px 0; border-top: 1px solid var(--linea); } .requisito h4 { margin: 0; font-size: 1rem; line-height: 1.5; } .requisito p { font-size: .92rem; } h3 { font-size: .95rem; margin: 14px 0 6px; color: var(--suave); }
    @media (max-width: 720px) { .vistas { grid-template-columns: 1fr; } .pasos { grid-template-columns: repeat(2, minmax(0, 1fr)); } .renglon { grid-template-columns: 90px 58px minmax(0, 1fr); } .renglon > :first-child { grid-column: 1 / -1; } .encabezado { display: none; } }
    @media (prefers-reduced-motion: no-preference) {
        .pista i { animation: crece var(--dura) linear var(--desde, 0s) both; } .respuesta span { animation: sale .01s linear var(--a) both; }
        @keyframes crece { from { transform: scaleX(0); } } @keyframes sale { from { opacity: 0; } to { opacity: 1; } }
    }
</style>
@endpush
@section('titulo_solucion', $t('titulo'))
@section('solucion')
    <nav class="vistas" aria-label="{{ $t('titulo') }}">
        @foreach (\App\Domain\Demo\Soluciones\IaSinEsperas\SolucionIaSinEsperas::VISTAS as $v)
            <a href="{{ $ruta(['vista' => $v]) }}" @if ($v === $vista) aria-current="page" @endif>{{ $t('vistas.'.$v) }}</a>
        @endforeach
    </nav>
    <p>{{ $t($vista.'.problema') }}</p>
    <nav class="casos" aria-label="{{ $t('vistas.'.$vista) }}">
        @foreach ($datos['casos'] as $c)
            <a href="{{ $ruta(['vista' => $vista, 'caso' => $c]) }}" @if ($c === $caso) aria-current="page" @endif>{{ $t('casos.'.$c) }}</a>
        @endforeach
    </nav>
    @include('demo-japon.soluciones.ia-sin-esperas-'.$vista)
    <p class="suave">{{ $t('grabado', ['fecha' => $datos['medido'], 'modelo' => __('demo_soluciones.modelo', [], $idioma)]) }}</p>
@endsection

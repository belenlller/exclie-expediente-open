{{--
  Marco de las soluciones de muestra: idiomas, pestañas (CatalogoDeSoluciones) y avisos. Cada solución extiende esta vista y llena
  `titulo_solucion` y `solucion`. Sin scripts ni recursos externos. Clases listas: .tabla (en el teléfono cada renglón es una
  ficha con su `data-t`; .ancha ocupa el renglón completo), .num, .mal, .bien, .aviso, .boton.
--}}
@extends('demo-japon.marco')
@push('estilos')
<style>
    main { max-width: 1080px; } main h2 { font-size: 1.2rem; } :root { --mal: #a3260f; --mal-fondo: #fdeee9; --bien: #0b6b57; } @media (prefers-color-scheme: dark) { :root { --mal: #ffb4a0; --mal-fondo: #3a211b; --bien: #7fd9c0; } }
    .pestanas { gap: 8px; margin: 18px 0 8px; } .pestanas a { border: 1px solid var(--linea); background: var(--hoja); border-radius: 999px; padding: 6px 14px; text-decoration: none; }
    .pestanas [aria-current] { background: var(--acento); border-color: var(--acento); color: var(--hoja); font-weight: 600; }
    .aviso { border-left: 4px solid var(--acento); } .aviso-mal { border-left: 4px solid var(--mal); } .suave { color: var(--suave); font-size: .92rem; }
    .fichas { display: grid; gap: 14px; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); } .fichas section { margin: 0; }
    .boton { display: inline-block; font: inherit; font-weight: 600; background: var(--acento); color: var(--hoja); border: 1px solid var(--acento); border-radius: 8px; padding: 8px 18px; text-decoration: none; cursor: pointer; }
    .tabla { width: 100%; border-collapse: collapse; font-size: .92rem; } .tabla th, .tabla td { text-align: left; vertical-align: top; padding: 8px 10px; border-bottom: 1px solid var(--linea); }
    .tabla th { color: var(--suave); font-weight: 600; font-size: .85rem; } .tabla .num { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; } .tabla tfoot td { font-weight: 600; border-bottom: 0; }
    .mal { color: var(--mal); font-weight: 600; } .bien { color: var(--bien); font-weight: 600; } tr.con-mal { background: var(--mal-fondo); } a:focus-visible, button:focus-visible, input:focus-visible { outline: 3px solid var(--acento); outline-offset: 2px; }
    @media (max-width: 720px) {
        .tabla, .tabla tbody, .tabla tfoot { display: block; } .tabla thead { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); }
        .tabla tr { display: grid; grid-template-columns: repeat(6, 1fr); gap: 4px 12px; border: 1px solid var(--linea); border-radius: 10px; padding: 8px 12px; margin: 0 0 10px; }
        .tabla td { display: block; grid-column: span 3; border: 0; padding: 0; line-height: 1.45; overflow-wrap: anywhere; } .tabla .num { grid-column: span 2; text-align: left; } .tabla .ancha { grid-column: 1 / -1; }
        .tabla td::before { content: attr(data-t); display: block; color: var(--suave); font-weight: 400; font-size: .75rem; }
    }
</style>
@endpush
@section('titulo')@yield('titulo_solucion')@endsection
@section('contenido')
    <nav>
        @foreach (['ja' => '日本語', 'en' => 'English', 'es' => 'Español'] as $codigo => $nombre)
            <a href="{{ $clave === null ? route('demo-japon.soluciones', ['idioma' => $codigo], false) : route('demo-japon.solucion', ['solucion' => $clave, 'idioma' => $codigo, ...$entrada], false) }}" lang="{{ $codigo }}" @if ($codigo === $idioma) aria-current="page" @endif>{{ $nombre }}</a>
        @endforeach
    </nav>
    <nav class="pestanas" aria-label="{{ __('demo_soluciones.titulo', [], $idioma) }}">
        <a href="{{ route('demo-japon.soluciones', ['idioma' => $idioma], false) }}" @if ($clave === null) aria-current="page" @endif>{{ __('demo_soluciones.inicio', [], $idioma) }}</a>
        @foreach ($pestanas as $p)
            <a href="{{ route('demo-japon.solucion', ['solucion' => $p['clave'], 'idioma' => $idioma], false) }}" @if ($p['clave'] === $activa) aria-current="{{ $clave === $activa ? 'page' : 'true' }}" @endif>{{ $p['pestana'] }}</a>
        @endforeach
    </nav>
    {{-- Página que es parte de otra (la conciliación, de cobros): regreso a la pestaña. --}}
    @if ($activa !== null && $activa !== $clave)<p><a href="{{ route('demo-japon.solucion', ['solucion' => $activa, 'idioma' => $idioma], false) }}">← {{ array_column($pestanas, 'pestana', 'clave')[$activa] }}</a></p>@endif
    <h1>@yield('titulo_solucion')</h1>
    @if ($rechazada ?? false)<section class="aviso-mal" role="alert"><p>{{ __('demo_soluciones.invalida', [], $idioma) }}</p></section>@endif
    @yield('solucion')
    <section class="aviso">
        <p>{{ __('demo_soluciones.ficticio', [], $idioma) }}</p>
        <p>{{ __('demo_soluciones.uso', [], $idioma) }}</p>
    </section>
@endsection

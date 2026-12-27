{{-- Índice público de soluciones de muestra: una tarjeta por pestaña (TarjetasDelIndice). --}}
@extends('demo-japon.soluciones.marco')
@push('estilos')
<style>
    .tarjetas { display: grid; gap: 14px; grid-template-columns: repeat(6, 1fr); margin: 18px 0; } .tarjetas section { display: flex; flex-direction: column; margin: 0; grid-column: span 2; border-top: 4px solid var(--acento); }
    /* De tres en tres; si sobran dos o una, van primero y más anchas. */ .tarjetas section:first-child:nth-last-child(3n+2), .tarjetas section:first-child:nth-last-child(3n+2) + section { grid-column: span 3; } .tarjetas section:first-child:nth-last-child(3n+1) { grid-column: span 6; } .tarjetas h2 { line-height: 1.45; } .tarjetas small { display: block; color: var(--suave); font-size: .8rem; font-weight: 400; }
    .tarjetas p { line-height: 1.6; margin: 4px 0 10px; } .tarjetas .logro { font-weight: 600; } .tarjetas .abrir { margin: auto 0 0; } .tarjetas .abrir a { display: inline-block; min-width: 44px; padding: 10px 0; }
    @media (max-width: 860px) { .tarjetas { grid-template-columns: 1fr; } .tarjetas section.tarjeta { grid-column: auto !important; } }
</style>
@endpush
@section('titulo_solucion', __('demo_soluciones.titulo', [], $idioma))
@section('solucion')
    <p>{{ __('demo_soluciones.intro', [], $idioma) }}</p>
    <div class="tarjetas">
        @foreach ($tarjetas as $p)
            <section class="tarjeta" data-tarjeta="{{ $p['clave'] }}">
                <h2>{{ $p['pestana'] }}</h2>
                <p><small>{{ __('demo_soluciones.problema', [], $idioma) }}</small>{{ $p['problema'] }}</p>
                <p class="logro"><small>{{ __('demo_soluciones.resultado', [], $idioma) }}</small>{{ $p['resultado'] }}</p>
                <p class="abrir"><a href="{{ route('demo-japon.solucion', ['solucion' => $p['clave'], 'idioma' => $idioma], false) }}" aria-label="{{ __('demo_soluciones.abrir', [], $idioma) }}: {{ $p['pestana'] }}">{{ __('demo_soluciones.abrir', [], $idioma) }}</a></p>
            </section>
        @endforeach
    </div>
@endsection

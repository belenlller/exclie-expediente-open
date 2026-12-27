{{--
  «Llenar bien» (SolucionLlenarBien). El cuerpo, los estilos y el script son los mismos archivos de la pieza `llenar-bien`: se cambian
  allá y se copian con su `export.sh`. Es la única solución con script: propio, en archivo, y solo pide esta misma página.
--}}
@extends('demo-japon.soluciones.marco')
@push('estilos')
<style>
@include('demo-japon.soluciones.llenar-bien-estilos')
</style>
<script type="module" src="{{ $datos['script'] }}"></script>
@endpush
@section('titulo_solucion', __('demo_solucion_llenar_bien.titulo', [], $idioma))
@section('solucion')
    @include('demo-japon.soluciones.llenar-bien-cuerpo', [
        'd' => $datos,
        'textos' => $datos['texts']['js'],
        't' => fn (string $k, array $v = []): string => (string) __('demo_solucion_llenar_bien.'.$k, $v, $idioma),
        'url' => fn (array $q): string => route('demo-japon.solucion', ['solucion' => $clave, 'idioma' => $idioma, ...$q], false),
    ])
@endsection

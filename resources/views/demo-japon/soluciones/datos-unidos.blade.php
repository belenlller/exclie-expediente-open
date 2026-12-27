{{--
  ¿Cuántos pacientes tengo de verdad? (SolucionDatosUnidos). El cuerpo y los estilos van en sus propios archivos.
--}}
@extends('demo-japon.soluciones.marco')
@push('estilos')
<style>
@include('demo-japon.soluciones.datos-unidos-estilos')
    /* Solo de este sitio: en el teléfono, un filtro por renglón; a dos columnas se cortaba el texto japonés. */
    @media (max-width: 480px) { .du form.filtros { grid-template-columns: 1fr; } }
</style>
@endpush
@section('titulo_solucion', __('demo_solucion_datos_unidos.titulo', [], $idioma))
@section('solucion')
    @include('demo-japon.soluciones.datos-unidos-cuerpo', [
        'd' => $datos,
        't' => fn (string $k, array $v = []): string => (string) __('demo_solucion_datos_unidos.'.$k, $v, $idioma),
        'url' => fn (array $q): string => route('demo-japon.solucion', ['solucion' => $clave, 'idioma' => $idioma, ...$q], false),
    ])
@endsection

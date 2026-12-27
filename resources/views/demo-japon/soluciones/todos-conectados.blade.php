{{--
  Todos conectados (SolucionTodosConectados). El cuerpo y los estilos son los mismos archivos del repositorio de la pieza
  `todos-conectados`: se cambian allá y se copian aquí.
--}}
@extends('demo-japon.soluciones.marco')
@push('estilos')
<style>
@include('demo-japon.soluciones.todos-conectados-estilos')
    h1 { word-break: auto-phrase; }
</style>
@endpush
@section('titulo_solucion', __('demo_solucion_todos_conectados.titulo', [], $idioma))
@section('solucion')
    @include('demo-japon.soluciones.todos-conectados-cuerpo', [
        'd' => $datos,
        't' => fn (string $k, array $v = []): string => (string) __('demo_solucion_todos_conectados.'.$k, $v, $idioma),
        'list' => fn (string $k): array => (array) __('demo_solucion_todos_conectados.'.$k, [], $idioma),
        'url' => fn (array $q): string => route('demo-japon.solucion', ['solucion' => $clave, 'idioma' => $idioma, ...$q], false),
    ])
@endsection

@extends('clinical.pdf.signed.layout')
@section('title', 'Informe radiológico')
@section('body')
    <div class="box">
        @isset($c['modalidad'])<strong>Modalidad:</strong> {{ $c['modalidad'] }} @endisset
        @isset($c['region']) · <strong>Región:</strong> {{ $c['region'] }} @endisset
        @isset($ctx['fecha_informe_utc']) · <strong>Fecha:</strong> {{ $utc($ctx['fecha_informe_utc']) }} @endisset
    </div>
    @isset($c['informacion_clinica'])<h2>Información clínica</h2><div class="text">{{ $c['informacion_clinica'] }}</div>@endisset
    @isset($c['tecnica'])<h2>Técnica</h2><div class="text">{{ $c['tecnica'] }}</div>@endisset
    @isset($c['comparacion'])<h2>Comparación</h2><div class="text">{{ $c['comparacion'] }}</div>@endisset
    @isset($c['hallazgos'])<h2>Hallazgos</h2><div class="text">{{ $c['hallazgos'] }}</div>@endisset
    @isset($c['impresion'])<h2>Impresión diagnóstica</h2><div class="text">{{ $c['impresion'] }}</div>@endisset
    @if (!empty($c['adendas']))
        <h2>Adendas</h2>
        <ul class="items">@foreach ($c['adendas'] as $a)<li>{{ $utc($a['fecha_utc'] ?? null) }} @isset($a['autor'])· {{ $a['autor'] }}@endisset — {{ $a['motivo'] ?? '' }}</li>@endforeach</ul>
    @endif
    @isset($c['elaboracion'])<div class="note">{{ $c['elaboracion'] }}</div>@endisset
@endsection
